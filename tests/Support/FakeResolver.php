<?php

namespace Tests\Support;

use App\Services\MailCheck\Dns\DnsAnswer;
use App\Services\MailCheck\Dns\DnsStatus;
use App\Services\MailCheck\Dns\Resolver;

/**
 * In-memory DNS for the mail-check tests. A name that has no records of any type answers NXDOMAIN; a name that
 * exists with other types answers NODATA. CNAMEs are followed like a recursive resolver does.
 */
final class FakeResolver implements Resolver
{
    /** @var array<string, array<string, list<string>>> name => type => records */
    private array $zone = [];

    /** @var array<string, string> name => target */
    private array $cnames = [];

    /** @var array<string, DnsStatus> "name|TYPE" => forced failure */
    private array $failures = [];

    /** @var array<string, true> names whose answers come back DNSSEC-validated (AD flag) */
    private array $signed = [];

    /** @var list<string> "name|TYPE" of every query, in order */
    public array $queries = [];

    public function add(string $name, string $type, string ...$records): self
    {
        foreach ($records as $record) {
            $this->zone[strtolower($name)][strtoupper($type)][] = $record;
        }

        return $this;
    }

    public function txt(string $name, string ...$records): self
    {
        return $this->add($name, 'TXT', ...$records);
    }

    public function cname(string $name, string $target): self
    {
        $this->cnames[strtolower($name)] = strtolower($target);

        return $this;
    }

    public function sign(string ...$names): self
    {
        foreach ($names as $name) {
            $this->signed[strtolower($name)] = true;
        }

        return $this;
    }

    public function fail(string $name, string $type, DnsStatus $status = DnsStatus::Timeout): self
    {
        $this->failures[strtolower($name).'|'.strtoupper($type)] = $status;

        return $this;
    }

    public function resolve(string $name, string $type): DnsAnswer
    {
        $name = rtrim(strtolower($name), '.');
        $type = strtoupper($type);
        $this->queries[] = "$name|$type";

        if (isset($this->failures["$name|$type"])) {
            return new DnsAnswer($name, $type, $this->failures["$name|$type"]);
        }

        $chain = [];
        $current = $name;
        while (isset($this->cnames[$current]) && count($chain) < 10) {
            $chain[] = $current;
            $current = $this->cnames[$current];
        }
        if ($chain !== []) {
            $chain[] = $current;
        }

        if (! isset($this->zone[$current])) {
            return new DnsAnswer($name, $type, $chain === [] ? DnsStatus::NxDomain : DnsStatus::NoData, cnameChain: $chain);
        }

        $records = $this->zone[$current][$type] ?? [];

        return new DnsAnswer($name, $type, $records === [] ? DnsStatus::NoData : DnsStatus::Ok, $records, $chain, 300, isset($this->signed[$name]));
    }

    public function resolveMany(array $queries): array
    {
        return array_map(fn ($q) => $this->resolve($q[0], $q[1]), $queries);
    }
}
