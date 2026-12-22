<?php

namespace App\Http\Controllers;

use App\Enums\Gender;
use App\Models\PrintRun;
use App\Models\TagLayout;
use App\Models\Wish;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Contracts\View\View;

/** The pages that are sent to the printer. */
class TagSheetController extends Controller
{
    /** Opening these again, such as after a paper jam, does not add to the print log. */
    public function show(PrintRun $printRun): View
    {
        return $this->sheets(
            array_map(fn (array $sheet) => array_map($this->tag(...), $sheet), $printRun->sheets()),
            title: "Tags for {$printRun->location->name}",
        );
    }

    /** Made-up tags with their edges drawn, to line up the paper. */
    public function test(): View
    {
        $tag = [
            'gender' => 'Girl',
            'age' => 'age 7',
            'shirt' => 'Youth M',
            'pants' => '8 slim',
            'shoes' => '2',
        ];

        return $this->sheets([[
            [...$tag, 'number' => '00000-0001', 'wish' => 'Art set', ...$this->barcode('TESTAAAA')],
            [...$tag, 'number' => '00000-0002', 'wish' => 'Remote control car, any color, with batteries', ...$this->barcode('TESTBBBB')],
            [...$tag, 'number' => '00000-0003', 'wish' => 'A long wish: '.str_repeat('books about animals, ', 8).'and a bookmark', ...$this->barcode('TESTCCCC')],
        ]], title: 'Test sheet', isTest: true);
    }

    /** @param  list<list<array<string, string>>>  $sheets */
    private function sheets(array $sheets, string $title, bool $isTest = false): View
    {
        return view('tags.sheets', [
            'sheets' => $sheets,
            'title' => $title,
            'isTest' => $isTest,
            'layout' => TagLayout::current(),
        ]);
    }

    /**
     * What is printed on a tag. Never add a name, or anything that differs
     * between a child's two tags apart from the wish and the code.
     *
     * @return array<string, string>
     */
    private function tag(Wish $wish): array
    {
        $child = $wish->child;

        return [
            'number' => $child->full_number,
            'gender' => $child->gender === Gender::NotSpecified ? '' : $child->gender->getLabel(),
            'age' => $child->age === 0 ? 'under 1' : "age {$child->age}",
            'shirt' => $child->shirt_size,
            'pants' => $child->pants_size,
            'shoes' => $child->shoe_size,
            'wish' => $wish->description,
            ...$this->barcode($wish->tag_code),
        ];
    }

    /** @return array{barcode: string, code: string} */
    private function barcode(string $code): array
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::Q, // Still readable when about a quarter is damaged.
            'addQuietzone' => true,
            'svgUseFillAttributes' => true,
        ]);

        return [
            'barcode' => (new QRCode($options))->render($code),
            'code' => implode('-', str_split($code, 4)),
        ];
    }
}
