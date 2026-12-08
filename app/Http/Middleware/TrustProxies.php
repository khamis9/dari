<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Trusts the proxies in config('app.trusted_proxies') (TRUSTED_PROXIES in .env): read at request time,
 * so it also works with a cached config.
 */
class TrustProxies extends Middleware
{
    /**
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        $proxies = config('app.trusted_proxies');

        if (! is_string($proxies) || trim($proxies) === '') {
            return parent::proxies();
        }

        return trim($proxies) === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxies))));
    }
}
