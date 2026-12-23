/**
 * Reads barcodes from a camera or a photo.
 *
 * Everything happens in the browser: no picture is ever uploaded.
 */

const folder = new URL('./zxing-wasm/', import.meta.url)

let reader

/** Load the barcode library the first time it is needed. */
function loadReader() {
    reader ??= new Promise((resolve, reject) => {
        const script = document.createElement('script')
        script.src = new URL('reader.js', folder)
        script.onload = () => {
            window.ZXingWASM.prepareZXingModule({
                overrides: { locateFile: (file) => new URL(file, folder).href },
            })
            resolve(window.ZXingWASM)
        }
        script.onerror = () => {
            reader = undefined
            reject(new Error('The barcode reader could not be loaded.'))
        }
        document.head.append(script)
    })

    return reader
}

/**
 * What can be read. Each kind has the barcode format to look for, the angles to
 * try, and a function that turns the barcode's text into a result, or null if
 * it is some other barcode.
 */
const KINDS = {
    // The back of a US or Canadian driver's license or ID card. The library only
    // reads this kind of barcode when it is within a few degrees of level, and
    // nobody holds a card or a phone that straight. So the picture is tried
    // several times, turned a little further each time.
    id: {
        format: 'PDF417',
        angles: [0, 3, -3, 6, -6, 9, -9, 12, -12, 15, -15],
        parse: parseId,
    },
    // The codes this software prints. These can be read at any angle.
    code: {
        format: 'QRCode',
        angles: [0],
        parse: (text) => text.trim() || null,
    },
}

/** Read a photo. Gives null when it has no barcode of this kind. */
export async function readPhoto(kind, photo) {
    const { readBarcodes } = await loadReader()
    const image = await createImageBitmap(photo)

    try {
        for (const size of [1600, 2600]) {
            const scale = Math.min(1, size / Math.max(image.width, image.height))

            for (const angle of KINDS[kind].angles) {
                const picture = draw(image, image.width, image.height, image.width * scale, image.height * scale, scale, angle)
                const result = await read(kind, readBarcodes, picture)

                if (result) {
                    return result
                }
            }
        }
    } finally {
        image.close()
    }

    return null
}

/**
 * Watch a camera until a barcode of this kind is held up to it. Gives null when
 * the signal is aborted first.
 *
 * @param {'id' | 'code'} kind
 * @param {HTMLVideoElement} video already playing
 * @param {AbortSignal} signal
 */
export async function watchCamera(kind, video, signal) {
    const { readBarcodes } = await loadReader()
    const { angles } = KINDS[kind]

    for (let turn = 0; ! signal.aborted; turn++) {
        const { videoWidth: width, videoHeight: height } = video
        const angle = angles[turn % angles.length]

        if (width) {
            // Look at the whole picture, then at the middle of it doubled in size:
            // webcams have few pixels to spare for a barcode's narrow bars.
            const result = await read(kind, readBarcodes, draw(video, width, height, width, height, 1, angle))
                ?? await read(kind, readBarcodes, draw(video, width, height, width * 1.3, height * 1.3, 2, angle))

            if (result && ! signal.aborted) {
                return result
            }
        }

        // Let the page draw the next frame of the preview.
        await new Promise((resolve) => setTimeout(resolve, 30))
    }

    return null
}

async function read(kind, readBarcodes, picture) {
    const { format, parse } = KINDS[kind]
    const barcodes = await readBarcodes(picture, { formats: [format], tryHarder: true, textMode: 'Plain' })

    return barcodes.map((barcode) => parse(barcode.text)).find(Boolean) ?? null
}

/** Draw the middle of a photo or video on a canvas of the given size, scaled and turned by some degrees. */
function draw(source, sourceWidth, sourceHeight, width, height, scale, degrees) {
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(width)
    canvas.height = Math.round(height)

    const context = canvas.getContext('2d', { willReadFrequently: true })
    context.translate(canvas.width / 2, canvas.height / 2)
    context.rotate((degrees * Math.PI) / 180)
    context.scale(scale, scale)
    context.imageSmoothingQuality = 'high'
    context.drawImage(source, -sourceWidth / 2, -sourceHeight / 2)

    return context.getImageData(0, 0, canvas.width, canvas.height)
}

/**
 * Pick the name and address out of an ID's barcode. The rest, such as the
 * license number, is thrown away.
 *
 * Every state follows the AAMVA card standard: after a header, each line is a
 * three-letter code followed by its value, such as "DAISPRINGFIELD" for the city.
 *
 * @returns {{firstName: string, lastName: string, address: string, address2: string, city: string, state: string, zip: string} | null}
 */
export function parseId(text) {
    if (!text.includes('ANSI ') && !text.includes('AAMVA')) {
        return null
    }

    const value = (code) => {
        // The first code has no line of its own: it follows "DL" or "ID" at the end of the header.
        const match = text.match(new RegExp(`[\\r\\n]${code}([^\\r\\n]*)`))
            ?? text.match(new RegExp(`(?:DL|ID)${code}([^\\r\\n]*)`))
        const found = match?.[1].trim() ?? ''

        return ['NONE', 'UNAVL'].includes(found.toUpperCase()) ? '' : found
    }

    // Newer cards have the first name in DAC. Older ones have all given names in
    // DCT, or the whole name in DAA as last,first,middle.
    const wholeName = value('DAA').split(',')
    const firstName = value('DAC') || value('DCT').split(/[ ,]/)[0] || (wholeName[1] ?? '').trim()
    const lastName = value('DCS') || value('DAB') || wholeName[0].trim()

    const details = {
        firstName: capitalize(firstName),
        lastName: capitalize(lastName),
        address: capitalize(value('DAG')),
        address2: capitalize(value('DAH')),
        city: capitalize(value('DAI')),
        state: value('DAJ'),
        zip: value('DAK').replace(/^(\d{5})(\d{4})?$/, '$1'),
    }

    return Object.values(details).some(Boolean) ? details : null
}

/** Cards are printed in capitals: MARY-ANN O'NEIL becomes Mary-Ann O'Neil. */
function capitalize(text) {
    return text.toLowerCase().replace(/(^|[\s'-])(\p{L})/gu, (match, before, letter) => before + letter.toUpperCase())
}
