<?php

namespace App\Support\Http;

/**
 * The address that stands for one visitor when counting visits. An IPv4 address is one
 * visitor. An IPv6 address is reduced to its /64 network, because one connection is usually
 * given a whole /64 and can pick a new address in it for every request.
 */
class VisitorAddress
{
    public static function of(string $ip): string
    {
        $packed = @inet_pton($ip);

        if ($packed === false || strlen($packed) !== 16) {
            return $ip;
        }

        $network = inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8));

        return $network.'/64';
    }
}
