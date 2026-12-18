<?php

namespace Tests\Unit\MailCheck;

use App\Services\MailCheck\CheckResult;
use Tests\Support\FakeResolver;
use Tests\TestCase;

abstract class MailCheckTestCase extends TestCase
{
    protected FakeResolver $dns;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('nl');
        $this->dns = new FakeResolver;
    }

    /** @return list<string> */
    protected function codes(CheckResult $result): array
    {
        return array_column($result->findings, 'code');
    }

    protected function finding(CheckResult $result, string $code): array
    {
        $found = collect($result->findings)->firstWhere('code', $code);
        $this->assertNotNull($found, "No finding $code in ".implode(', ', $this->codes($result)));

        return $found;
    }

    /** Base64 body of a fresh RSA public key, as it appears after p= in a DKIM record. */
    protected static function rsaKey(int $bits): string
    {
        static $keys = [];

        return $keys[$bits] ??= (function () use ($bits) {
            $details = openssl_pkey_get_details(openssl_pkey_new(['private_key_bits' => $bits, 'private_key_type' => OPENSSL_KEYTYPE_RSA]));

            return preg_replace('/-----[^-]+-----|\s/', '', $details['key']);
        })();
    }
}
