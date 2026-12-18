<?php

namespace App\Services\MailCheck;

use App\Services\MailCheck\Dns\Resolver;

/**
 * One protocol check. Checks know nothing of each other: MailPostureEvaluator links them.
 * Texts come from lang/{nl,en}/mailcheck.php in the current app locale.
 */
interface Check
{
    public function run(string $domain, Resolver $dns): CheckResult;
}
