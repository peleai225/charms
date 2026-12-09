<?php

namespace Tests\Unit;

use App\Support\Isbn;
use PHPUnit\Framework\TestCase;

class IsbnTest extends TestCase
{
    public function test_hyphens_and_spaces_are_removed(): void
    {
        $this->assertSame('9782070368228', Isbn::normalize('978-2-07-036822-8'));
        $this->assertSame('9782070368228', Isbn::normalize(' 978 2 07 036822 8 '));
    }

    public function test_isbn10_is_converted_to_isbn13(): void
    {
        $this->assertSame('9782070368228', Isbn::normalize('2-07-036822-X'));
        $this->assertSame('9780306406157', Isbn::normalize('0-306-40615-2'));
    }

    public function test_non_isbn_codes_are_left_untouched(): void
    {
        $this->assertSame('BASKET-40', Isbn::normalize('BASKET-40'));
        $this->assertSame('3000000000040', Isbn::normalize('3000000000040'));
        $this->assertNull(Isbn::normalize('   '));
        $this->assertNull(Isbn::normalize(null));
    }

    public function test_isbn13_checksum(): void
    {
        $this->assertTrue(Isbn::isValidIsbn13('9782070368228'));
        $this->assertFalse(Isbn::isValidIsbn13('9782070368229'));
        $this->assertTrue(Isbn::looksLikeIsbn13('9791234567896'));
        $this->assertFalse(Isbn::looksLikeIsbn13('3000000000040'));
    }
}
