<?php

namespace App\Services\MailCheck\Dns;

enum DnsStatus: string
{
    case Ok = 'ok';
    case NxDomain = 'nxdomain';
    case NoData = 'nodata';
    case ServFail = 'servfail';
    case Timeout = 'timeout';
    case Error = 'error';

    /** The lookup itself failed: the UI shows "could not check", never "missing". */
    public function isFailure(): bool
    {
        return in_array($this, [self::ServFail, self::Timeout, self::Error], true);
    }
}
