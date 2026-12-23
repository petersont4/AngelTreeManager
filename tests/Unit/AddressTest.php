<?php

namespace Tests\Unit;

use App\Support\Address;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AddressTest extends TestCase
{
    #[DataProvider('pairs')]
    public function test_it_recognizes_the_same_address(string $one, string $other, bool $isSame): void
    {
        $this->assertSame($isSame, Address::isSame($one, $other));
        $this->assertSame($isSame, Address::isSame($other, $one));
    }

    /** @return array<array{string, string, bool}> */
    public static function pairs(): array
    {
        return [
            ['12 Oak Street', '12  oak st.', true],
            ['12 North Oak Ave, Springfield', '12 N. Oak Avenue', true],
            ['12 Oak St Apt 4', '12 Oak St #4', true],
            ['12 Oak St Apt #4', '12 Oak St, Unit 4', true],
            ['12 Oak St', '12 Oak St Apt 4', true],
            ['12 Oak St Apt 4', '12 Oak St Apt 5', false],
            ['12 Oak St', '112 Oak St', false],
            ['12 Oak St', '12 Oak Ave', false],
            ['12', '12 Oak St', false],
            ['', '', false],
        ];
    }
}
