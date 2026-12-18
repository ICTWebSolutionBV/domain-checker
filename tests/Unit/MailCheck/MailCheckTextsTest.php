<?php

namespace Tests\Unit\MailCheck;

use Illuminate\Support\Arr;
use Tests\TestCase;

class MailCheckTextsTest extends TestCase
{
    public function test_dutch_and_english_have_the_same_keys_and_every_finding_is_complete(): void
    {
        $nl = require lang_path('nl/mailcheck.php');
        $en = require lang_path('en/mailcheck.php');

        $this->assertSame(array_keys(Arr::dot($nl)), array_keys(Arr::dot($en)));

        foreach ($nl['findings'] as $code => $texts) {
            foreach (['title', 'explanation', 'explanation_customer'] as $field) {
                $this->assertArrayHasKey($field, $texts, "$code.$field");
            }
            // Advice comes in pairs: an ok finding has none, every other finding both.
            $this->assertSame(isset($texts['advice']), isset($texts['advice_customer']), $code);
        }
    }
}
