<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    #[DataProvider('numbers')]
    public function test_it_formats_a_phone_number(?string $typed, ?string $formatted): void
    {
        $this->assertSame($formatted, Phone::format($typed));
    }

    /** @return array<array{?string, ?string}> */
    public static function numbers(): array
    {
        return [
            ['5555550100', '(555)555-0100'],
            ['555-555-0100', '(555)555-0100'],
            ['(555) 555-0100', '(555)555-0100'],
            ['+1 555.555.0100', '(555)555-0100'],
            ['(555)555-0100', '(555)555-0100'],
            // Not a full number, so it is left alone.
            ['555-0100', '555-0100'],
            ['555-555-0100 ext. 12', '555-555-0100 ext. 12'],
            [null, null],
        ];
    }
}
