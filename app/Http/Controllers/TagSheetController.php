<?php

namespace App\Http\Controllers;

use App\Enums\Gender;
use App\Filament\Resources\ForgottenAngels\ForgottenAngelResource;
use App\Filament\Resources\Tags\TagResource;
use App\Models\Child;
use App\Models\ForgottenAngelTag;
use App\Models\Household;
use App\Models\PrintRun;
use App\Models\TagLayout;
use App\Models\Wish;
use App\Support\Barcode;
use Illuminate\Contracts\View\View;

/** The pages that are sent to the printer. */
class TagSheetController extends Controller
{
    /** Opening these again, such as after a paper jam, does not add to the print log. */
    public function show(PrintRun $printRun): View
    {
        if ($printRun->isForBags()) {
            return $this->bagTags($printRun);
        }

        if ($printRun->forgottenAngel !== null) {
            return $this->forgottenAngelTags($printRun);
        }

        return $this->sheets(
            array_map(fn (array $sheet) => array_map($this->tag(...), $sheet), $printRun->sheets()),
            title: "Tags for {$printRun->location->name}",
        );
    }

    /** Made-up tags with their edges drawn, to line up the paper. */
    public function test(): View
    {
        $tag = [
            'person' => 'Girl, age 7',
            'shirt' => 'Youth M',
            'pants' => '8 slim',
            'shoes' => '2',
        ];

        return $this->sheets([[
            [...$tag, 'number' => '00000-0001', 'wish' => 'Art set', ...$this->barcode('TESTAAAA')],
            [...$tag, 'number' => '00000-0002', 'wish' => 'Remote control car', ...$this->barcode('TESTBBBB')],
            [...$tag, 'number' => '00000-0003', 'wish' => 'Stuffed animal', ...$this->barcode('TESTCCCC')],
        ]], title: 'Test sheet', isTest: true);
    }

    /** @param  list<list<array<string, string>>>  $sheets */
    private function sheets(array $sheets, string $title, bool $isTest = false, ?string $back = null): View
    {
        return view('print.tags', [
            'sheets' => $sheets,
            'title' => $title,
            'isTest' => $isTest,
            'back' => $back ?? TagResource::getUrl(),
            'layout' => TagLayout::current(),
        ]);
    }

    /** The same tag over and over, each with its own code. */
    private function forgottenAngelTags(PrintRun $printRun): View
    {
        $angel = $printRun->forgottenAngel;

        $tags = $angel->tags->map(fn (ForgottenAngelTag $tag) => [
            'heading' => 'Forgotten Angel',
            'person' => $angel->person(),
            'wish' => $angel->wish,
            ...$this->barcode($tag->tag_code),
        ]);

        return $this->sheets(
            $tags->chunk(PrintRun::TAGS_PER_SHEET)->map(fn ($sheet) => $sheet->values()->all())->values()->all(),
            title: "Forgotten Angel tags for {$printRun->location->name}",
            back: ForgottenAngelResource::getUrl(),
        );
    }

    /** One page for each household's bag. Donors never see these, so they can say whose it is. */
    private function bagTags(PrintRun $printRun): View
    {
        $households = $printRun->households()->with(['programYear', 'children.wishes', 'children.household.programYear'])->orderBy('number')->get();

        return view('print.bag-tags', [
            'title' => 'Bag tags',
            'sheets' => $households->map(fn (Household $household) => [
                'number' => $household->full_number,
                'guardian' => $household->guardian_name,
                'pickup' => $household->pickup_at->format('l, F j, g:i A'),
                'children' => $household->children->map(fn (Child $child) => [
                    ...$this->details($child),
                    'wishes' => $child->wishes->pluck('description')->all(),
                ])->all(),
                ...$this->barcode($household->pivot->tag_code),
            ])->all(),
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
        return [
            ...$this->details($wish->child),
            'wish' => $wish->description,
            ...$this->barcode($wish->pivot->tag_code),
        ];
    }

    /** @return array<string, string> */
    private function details(Child $child): array
    {
        $age = match ($child->age) {
            null => null, // Registered before birthdays were asked for.
            0 => 'under 1',
            default => "age {$child->age}",
        };
        $gender = $child->gender === Gender::NotSpecified ? null : $child->gender->getLabel();

        return [
            'number' => $child->full_number,
            'person' => ucfirst(collect([$gender, $age])->filter()->join(', ')),
            'shirt' => $child->shirt_size,
            'pants' => $child->pants_size,
            'shoes' => $child->shoe_size,
        ];
    }

    /** @return array{barcode: string, code: string} */
    private function barcode(string $code): array
    {
        return [
            'barcode' => Barcode::svg($code),
            'code' => Barcode::readable($code),
        ];
    }
}
