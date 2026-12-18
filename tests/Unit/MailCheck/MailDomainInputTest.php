<?php

namespace Tests\Unit\MailCheck;

use App\Support\DomainName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MailDomainInputTest extends TestCase
{
    /** @return array<string, array{0: string, 1: ?string}> */
    public static function cases(): array
    {
        return [
            'plain' => ['example.com', 'example.com'],
            'https www path' => ['https://www.Example.com/some/path?x=1#y', 'example.com'],
            'port' => ['example.com:8443', 'example.com'],
            'trailing dot and spaces' => ['  Example.NL.  ', 'example.nl'],
            'e-mail address' => ['info@example.nl', 'example.nl'],
            'userinfo url' => ['http://user:pw@example.nl/', 'example.nl'],
            'subdomain is kept' => ['mail.example.nl', 'mail.example.nl'],
            'idn' => ['https://www.München.de/', 'xn--mnchen-3ya.de'],
            'idn with accent' => ['café.nl', 'xn--caf-dma.nl'],
            'www.tld is not stripped to nothing' => ['www.nl', 'www.nl'],
            'no dot' => ['localhost', null],
            'ip address' => ['192.0.2.1', null],
            'underscore' => ['_dmarc.example.com', null],
            'spaces inside' => ['exa mple.com', null],
            'empty label' => ['example..com', null],
            'leading hyphen' => ['-example.com', null],
            'empty' => ['', null],
            'too long' => [str_repeat('a.', 130).'com', null],
        ];
    }

    #[DataProvider('cases')]
    public function test_for_mail_check(string $input, ?string $expected): void
    {
        $this->assertSame($expected, DomainName::forMailCheck($input));
    }
}
