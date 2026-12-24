<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Str;

/** The codes on printed paper: a prefix that says what it is, then eight random characters. */
class Barcode
{
    /** Letters and digits that are hard to mix up when typed by hand: no 0, O, 1, I or L. */
    private const CHARACTERS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /** About 850 billion are possible, so two pieces of paper never get the same one by chance. */
    public static function newCode(string $prefix = ''): string
    {
        return $prefix.collect(range(1, 8))
            ->map(fn () => self::CHARACTERS[random_int(0, strlen(self::CHARACTERS) - 1)])
            ->join('');
    }

    /** As printed under the barcode: APMTK7QM4XWP becomes APMT-K7QM-4XWP. */
    public static function readable(string $code): string
    {
        return collect([substr($code, 0, -8), substr($code, -8, 4), substr($code, -4)])->filter()->join('-');
    }

    /** As stored, whatever way it was typed. */
    public static function plain(string $typed): string
    {
        return preg_replace('/[^A-Z0-9]/', '', Str::upper($typed));
    }

    /** The barcode as an SVG image: a QR code, which phones and webcams read easily. */
    public static function svg(string $code): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::Q, // Still readable when about a quarter is damaged.
            'addQuietzone' => true,
            'svgUseFillAttributes' => true,
        ])))->render($code);
    }
}
