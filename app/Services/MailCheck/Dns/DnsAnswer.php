<?php

namespace App\Services\MailCheck\Dns;

/**
 * One DNS answer, after following CNAMEs.
 *
 * Records per type: TXT = the full text with multi-string parts joined and quotes removed;
 * MX = "10 mx.example.com" (preference, space, lowercase host without trailing dot);
 * A/AAAA = the address; CNAME/NS = the lowercase host without trailing dot.
 * $cnameChain lists every name from the queried one to the final target, only when a CNAME was followed.
 */
final readonly class DnsAnswer
{
    /**
     * @param  list<string>  $records
     * @param  list<string>  $cnameChain
     */
    public function __construct(
        public string $name,
        public string $type,
        public DnsStatus $status,
        public array $records = [],
        public array $cnameChain = [],
        public ?int $ttl = null,
        public bool $authenticated = false,
    ) {}

    public function exists(): bool
    {
        return $this->status === DnsStatus::Ok && $this->records !== [];
    }
}
