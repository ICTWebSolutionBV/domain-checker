<?php

namespace Tests\Unit\MailCheck;

use App\Support\PublicSuffix;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PublicSuffixTest extends TestCase
{
    /** @return array<string, array{0: string, 1: ?string}> */
    public static function cases(): array
    {
        return [
            'simple' => ['www.example.com', 'example.com'],
            'multi-level suffix' => ['a.b.example.co.uk', 'example.co.uk'],
            'already registrable' => ['example.nl', 'example.nl'],
            'suffix itself' => ['co.uk', null],
            'tld itself' => ['nl', null],
            'wildcard rule' => ['shop.foo.ck', 'shop.foo.ck'],
            'wildcard suffix itself' => ['foo.ck', null],
            'exception rule' => ['a.www.ck', 'www.ck'],
            'private suffix' => ['alice.github.io', 'alice.github.io'],
            'unknown tld' => ['mail.example.invalidtld', 'example.invalidtld'],
            'case and dot' => ['Mail.Example.NL.', 'example.nl'],
            'idn' => ['www.münchen.de', 'xn--mnchen-3ya.de'],
            'empty' => ['', null],
        ];
    }

    #[DataProvider('cases')]
    public function test_registrable_domain(string $host, ?string $expected): void
    {
        $this->assertSame($expected, PublicSuffix::registrableDomain($host));
    }
}
