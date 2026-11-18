<?php

namespace Tests\Unit;

use App\Support\PublicSuffixList;
use Tests\TestCase;

class PublicSuffixListTest extends TestCase
{
    public function test_exact_rules_are_public_suffixes(): void
    {
        $this->assertTrue(PublicSuffixList::isSuffix('com'));
        $this->assertTrue(PublicSuffixList::isSuffix('co.uk'));
        $this->assertTrue(PublicSuffixList::isSuffix('CO.UK'));

        $this->assertFalse(PublicSuffixList::isSuffix('example.com'));
        $this->assertFalse(PublicSuffixList::isSuffix('shop.example.co.uk'));
    }

    public function test_wildcard_rules_and_exceptions_are_respected(): void
    {
        $this->assertTrue(PublicSuffixList::isSuffix('foo.ck'));
        $this->assertFalse(PublicSuffixList::isSuffix('www.ck'));
        $this->assertFalse(PublicSuffixList::isSuffix('ck'));
    }
}
