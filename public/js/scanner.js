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
    // The back of a US or Canadian driver's license or ID card. Its bars are very
    // narrow, and the library only reads them when they are sharp and within a
    // degree or two of upright, so the picture is straightened and sharpened first.
    id: {
        format: 'PDF417',
        hasFineBars: true,
        parse: parseId,
    },
    // The codes this software prints. These can be read at any angle.
    code: {
        format: 'QRCode',
        hasFineBars: false,
        parse: (text) => text.trim() || null,
    },
}

/** Read a photo. Gives null when it has no barcode of this kind. */
export async function readPhoto(kind, photo) {
    const { readBarcodes } = await loadReader()
    const image = await createImageBitmap(photo)
    const source = { image, width: image.width, height: image.height }

    try {
        for (const size of [1600, 2600, 4000]) {
            for (const sharpened of [true, false]) {
                const result = await read(kind, readBarcodes, source, size, sharpened)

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
    const builtIn = await builtInReader(kind)

    for (let turn = 0; ! signal.aborted; turn++) {
        const source = { image: video, width: video.videoWidth, height: video.videoHeight }

        if (source.width) {
            // Take turns between the middle of the picture enlarged, for a small barcode, and all of it.
            const result = await builtIn?.(video)
                ?? await read(kind, readBarcodes, source, turn % 2 ? 1920 : 3840, turn % 4 < 2)

            if (result && ! signal.aborted) {
                return result
            }
        }

        // Let the page draw the next frame of the preview.
        await new Promise((resolve) => setTimeout(resolve, 30))
    }

    return null
}

/** Chrome on a Mac and on Android has its own barcode reader, which copes well with blur. Others give null. */
async function builtInReader(kind) {
    const { format, parse } = KINDS[kind]
    const name = { PDF417: 'pdf417', QRCode: 'qr_code' }[format]

    try {
        if (! (await window.BarcodeDetector?.getSupportedFormats())?.includes(name)) {
            return null
        }

        const detector = new BarcodeDetector({ formats: [name] })

        return async (video) => {
            const barcodes = await detector.detect(video).catch(() => [])

            return barcodes.map((barcode) => parse(barcode.rawValue)).find(Boolean) ?? null
        }
    } catch {
        return null
    }
}

/** Look for a barcode in the source, enlarged or reduced so that its longest side is the given size. */
async function read(kind, readBarcodes, source, size, sharpened) {
    const { format, parse, hasFineBars } = KINDS[kind]
    const scale = size / Math.max(source.width, source.height)
    let picture

    if (hasFineBars) {
        const level = draw(source, Math.min(1, 1600 / Math.max(source.width, source.height)), 1600, 900, 0)
        picture = draw(source, scale, 2400, 1400, -findTilt(level))

        if (sharpened) {
            sharpen(picture)
        }
    } else {
        picture = draw(source, scale, 2400, 2400, 0)
    }

    const barcodes = await readBarcodes(picture, { formats: [format], tryHarder: true, textMode: 'Plain' })

    return barcodes.map((barcode) => parse(barcode.text)).find(Boolean) ?? null
}

/** Draw the middle of a photo or video at some scale, turned by some degrees and cut off at the largest size. */
function draw({ image, width, height }, scale, maxWidth, maxHeight, degrees) {
    const canvas = document.createElement('canvas')
    canvas.width = Math.min(maxWidth, Math.round(width * scale))
    canvas.height = Math.min(maxHeight, Math.round(height * scale))

    const context = canvas.getContext('2d', { willReadFrequently: true })
    context.translate(canvas.width / 2, canvas.height / 2)
    context.rotate((degrees * Math.PI) / 180)
    context.scale(scale, scale)
    context.imageSmoothingQuality = 'high'
    context.drawImage(image, -width / 2, -height / 2)

    return context.getImageData(0, 0, canvas.width, canvas.height)
}

/**
 * How many degrees the barcode is tilted, up to 24 either way.
 *
 * Adds up the edges in the picture along slanted lines. When the lines run the
 * same way as the bars, the edges pile up instead of cancelling out.
 */
function findTilt({ data, width, height }) {
    let tilt = 0
    let highest = 0

    for (let degrees = -24; degrees <= 24; degrees += 0.5) {
        const slope = Math.tan((degrees * Math.PI) / 180)
        const sums = new Float32Array(width + height)

        // Every fourth row is enough, and quicker.
        for (let y = 0; y < height; y += 4) {
            const shift = Math.round((y - height / 2) * slope + height / 2)

            for (let x = 1; x < width - 1; x++) {
                const pixel = (y * width + x) * 4
                sums[x + shift] += data[pixel + 5] - data[pixel - 3] // The green of the next and the previous pixel.
            }
        }

        const total = sums.reduce((sum, value) => sum + value * value, 0)

        if (total > highest) {
            highest = total
            tilt = degrees
        }
    }

    return tilt
}

/** Turn a picture gray and make its edges stand out, by moving every pixel away from the average around it. */
function sharpen({ data, width, height }) {
    const gray = new Float32Array(width * height)

    for (let i = 0; i < gray.length; i++) {
        gray[i] = data[i * 4 + 1]
    }

    let average = gray

    for (let round = 0; round < 2; round++) {
        average = blur(average, width, height, 1, width)
        average = blur(average, height, width, width, 1)
    }

    for (let i = 0; i < gray.length; i++) {
        data[i * 4] = data[i * 4 + 1] = data[i * 4 + 2] = gray[i] + 2.5 * (gray[i] - average[i])
    }
}

/** Average each pixel with the two on either side, along rows (step 1) or columns (step is the width). */
function blur(pixels, length, lines, step, lineStep) {
    const result = new Float32Array(pixels.length)

    for (let line = 0; line < lines; line++) {
        const start = line * lineStep
        const at = (i) => pixels[start + Math.min(length - 1, Math.max(0, i)) * step]
        let sum = at(-2) + at(-1) + at(0) + at(1) + at(2)

        for (let i = 0; i < length; i++) {
            result[start + i * step] = sum / 5
            sum += at(i + 3) - at(i - 2)
        }
    }

    return result
}

/**
 * Pick the name, birthday and address out of an ID's barcode. The rest, such as the
 * license number, is thrown away.
 *
 * Every state follows the AAMVA card standard: after a header, each line is a
 * three-letter code followed by its value, such as "DAISPRINGFIELD" for the city.
 *
 * @returns {{firstName: string, lastName: string, birthday: string, address: string, address2: string, city: string, state: string, zip: string} | null}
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
        birthday: parseDate(value('DBB')),
        address: capitalize(value('DAG')),
        address2: capitalize(value('DAH')),
        city: capitalize(value('DAI')),
        state: value('DAJ'),
        zip: value('DAK').replace(/^(\d{5})(\d{4})?$/, '$1'),
    }

    return Object.values(details).some(Boolean) ? details : null
}

/** Cards from the US have 06061986, and Canadian ones 19860606. Both become 1986-06-06, as date fields need it. */
function parseDate(digits) {
    const parts = /^(19|20)\d{6}$/.test(digits)
        ? digits.match(/^(?<year>\d{4})(?<month>\d\d)(?<day>\d\d)$/)
        : digits.match(/^(?<month>\d\d)(?<day>\d\d)(?<year>\d{4})$/)

    return parts ? `${parts.groups.year}-${parts.groups.month}-${parts.groups.day}` : ''
}

/** Cards are printed in capitals: MARY-ANN O'NEIL becomes Mary-Ann O'Neil. */
function capitalize(text) {
    return text.toLowerCase().replace(/(^|[\s'-])(\p{L})/gu, (match, before, letter) => before + letter.toUpperCase())
}
