/**
 * Keeps the waiting room videos on the TV's own drive, so each one is downloaded only once.
 *
 * Browsers don't keep files this large in their cache, and would download them again on every
 * loop. This uses the browser's private folder for this site (the "origin private file system"),
 * which is still there after a restart. It only exists over HTTPS. Without it, or without enough
 * room, a video plays straight from the server instead.
 */

const secondsBeforeRetry = 60

/** What to leave free, so the browser has room for everything else. */
const bytesToSpare = 100 * 1024 * 1024

const nameOf = (url) => url.split('/').pop()

export class SavedVideos {
    /** The videos that should be here, by their address on the server. */
    urls = []

    /** Where to play each video from: the saved copy, or the server. Only has the ones that are ready. */
    sources = new Map()

    /** How much of the video that is being downloaded is here, from 0 to 1. Null when there is none. */
    progress = null

    isWorking = false

    retryAt = 0

    /** @param {() => void} onReady Called when another video can be played. */
    constructor(onReady) {
        this.onReady = onReady
    }

    /** Get the videos that are new, and delete the ones that are gone. Can be called as often as you like. */
    async update(urls) {
        this.urls = urls

        const isUpToDate = urls.length === this.sources.size && urls.every((url) => this.sources.has(url))

        if (this.isWorking || Date.now() < this.retryAt || (isUpToDate && this.hasCleanedUp)) {
            return
        }

        this.isWorking = true

        try {
            const folder = await this.openFolder()

            await this.deleteOthers(folder)

            // The list can change during a long download, so look at it again each time.
            for (let url; (url = this.urls.find((url) => ! this.sources.has(url))); ) {
                const source = await this.save(folder, url)

                if (source) {
                    this.sources.set(url, source)
                    this.onReady()
                }
            }
        } catch (error) {
            // Most likely the connection. What is already saved keeps playing.
            console.warn('A video could not be downloaded yet.', error)
            this.retryAt = Date.now() + secondsBeforeRetry * 1000
        } finally {
            this.isWorking = false
            this.progress = null
        }
    }

    /** Look for a saved copy that didn't play again, in case the browser deleted it. */
    checkAgain(url) {
        const source = this.sources.get(url)

        if (source?.startsWith('blob:')) {
            URL.revokeObjectURL(source)
            this.sources.delete(url)
        }
    }

    /** @returns {Promise<FileSystemDirectoryHandle|null>} Null when this browser can't save videos. */
    async openFolder() {
        try {
            const root = await navigator.storage.getDirectory()

            return await root.getDirectoryHandle('waiting-room-videos', { create: true })
        } catch {
            return null
        }
    }

    async deleteOthers(folder) {
        for (const [url, source] of this.sources) {
            if (! this.urls.includes(url)) {
                URL.revokeObjectURL(source)
                this.sources.delete(url)
            }
        }

        if (folder) {
            const names = this.urls.map(nameOf)

            const old = []

            for await (const name of folder.keys()) {
                if (! names.includes(name)) {
                    old.push(name)
                }
            }

            for (const name of old) {
                await folder.removeEntry(name).catch(() => {})
            }
        }

        this.hasCleanedUp = true
    }

    /** @returns {Promise<string|null>} The address to play the video from. Null when it was deleted in the meantime. */
    async save(folder, url) {
        if (! folder) {
            return url
        }

        const saved = await this.find(folder, url)

        if (saved) {
            return saved
        }

        const response = await fetch(url, { cache: 'no-store' })

        if (! response.ok) {
            throw new Error(`The server answered ${response.status}`)
        }

        const size = Number(response.headers.get('Content-Length'))
        const reader = response.body.getReader()
        let file

        try {
            const { quota, usage } = await navigator.storage.estimate()

            if (size + bytesToSpare > quota - usage) {
                throw new DOMException('Not enough room', 'QuotaExceededError')
            }

            // The file stays empty until close(), so a download that was cut off is never taken for a whole video.
            file = await (await folder.getFileHandle(nameOf(url), { create: true })).createWritable()
        } catch {
            return this.giveUpSaving(folder, url, reader, file)
        }

        for (let received = 0; ; ) {
            let chunk

            try {
                chunk = await reader.read()
            } catch (error) {
                reader.cancel().catch(() => {})
                await file.abort().catch(() => {})

                throw error
            }

            if (! this.urls.includes(url)) {
                await this.giveUpSaving(folder, url, reader, file)

                return null
            }

            try {
                if (chunk.done) {
                    await file.close()

                    return (await this.find(folder, url)) ?? url
                }

                await file.write(chunk.value)
            } catch {
                return this.giveUpSaving(folder, url, reader, file)
            }

            received += chunk.value.length
            this.progress = size ? received / size : 0
        }
    }

    /** Remove what was saved so far, and play this video from the server until the page is loaded again. */
    async giveUpSaving(folder, url, reader, file) {
        reader.cancel().catch(() => {})
        await file?.abort().catch(() => {})
        await folder.removeEntry(nameOf(url)).catch(() => {})

        return url
    }

    async find(folder, url) {
        try {
            const file = await (await folder.getFileHandle(nameOf(url))).getFile()

            return file.size > 0 ? URL.createObjectURL(file) : null
        } catch {
            return null
        }
    }
}
