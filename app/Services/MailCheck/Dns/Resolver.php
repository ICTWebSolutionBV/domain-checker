<?php

namespace App\Services\MailCheck\Dns;

/**
 * A fresh instance per scan: implementations cache answers for the lifetime of the instance.
 */
interface Resolver
{
    public function resolve(string $name, string $type): DnsAnswer;

    /**
     * Resolves concurrently.
     *
     * @param  list<array{0: string, 1: string}>  $queries  [name, type] pairs
     * @return list<DnsAnswer> in the same order as $queries
     */
    public function resolveMany(array $queries): array;
}
