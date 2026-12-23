/**
 * Reads the barcode on the back of a US or Canadian driver's license or ID card.
 *
 * Everything happens in the browser: the photo is never uploaded, and only the
 * name and address are taken from the barcode. The rest is thrown away.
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

// The library only reads this kind of barcode when it is within a few degrees of
// level, and nobody holds a phone that straight. So the photo is tried at two
// sizes, turned a little further each time.
const SIZES = [1600, 2600]
const ANGLES = [0, 3, -3, 6, -6, 9, -9, 12, -12, 15, -15]

/** @returns {Promise<{firstName: string, lastName: string, address: string} | null>} null when no ID barcode was found */
export async function readId(photo) {
    const { readBarcodes } = await loadReader()
    const image = await createImageBitmap(photo)

    try {
        for (const size of SIZES) {
            for (const angle of ANGLES) {
                const barcodes = await readBarcodes(turn(image, size, angle), {
                    formats: ['PDF417'],
                    tryHarder: true,
                    textMode: 'Plain',
                })

                for (const barcode of barcodes) {
                    const details = parseId(barcode.text)

                    if (details) {
                        return details
                    }
                }
            }
        }
    } finally {
        image.close()
    }

    return null
}

/** Draw the photo with its longest side at the given size, turned by some degrees. */
function turn(image, size, degrees) {
    const scale = Math.min(1, size / Math.max(image.width, image.height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(image.width * scale)
    canvas.height = Math.round(image.height * scale)

    const context = canvas.getContext('2d', { willReadFrequently: true })
    context.translate(canvas.width / 2, canvas.height / 2)
    context.rotate((degrees * Math.PI) / 180)
    context.scale(scale, scale)
    context.imageSmoothingQuality = 'high'
    context.drawImage(image, -image.width / 2, -image.height / 2)

    return context.getImageData(0, 0, canvas.width, canvas.height)
}

/**
 * Pick the name and address out of the barcode's text.
 *
 * Every state follows the AAMVA card standard: after a header, each line is a
 * three-letter code followed by its value, such as "DAISPRINGFIELD" for the city.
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

    const postalCode = value('DAK').replace(/^(\d{5})\d{4}$/, '$1')
    const street = [value('DAG'), value('DAH')].filter(Boolean).join(' ')

    const details = {
        firstName: capitalize(firstName),
        lastName: capitalize(lastName),
        address: [
            capitalize(street),
            capitalize(value('DAI')),
            [value('DAJ'), postalCode].filter(Boolean).join(' '),
        ].filter(Boolean).join(', '),
    }

    return Object.values(details).some(Boolean) ? details : null
}

/** Cards are printed in capitals: MARY-ANN O'NEIL becomes Mary-Ann O'Neil. */
function capitalize(text) {
    return text.toLowerCase().replace(/(^|[\s'-])(\p{L})/gu, (match, before, letter) => before + letter.toUpperCase())
}
