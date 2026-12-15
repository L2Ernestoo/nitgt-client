<?php

namespace Lc\Nit\Facades;

use Illuminate\Support\Facades\Facade;
use Lc\Nit\NitClient;

/**
 * @method static \Lc\Nit\NitClient withToken(string $token)
 * @method static \Lc\Nit\NitResult lookup(string $nit)
 * @method static string normalize(string $nit)
 * @method static bool isValid(string $nit)
 */
final class Nit extends Facade
{
    protected static $cached = false;

    protected static function getFacadeAccessor(): string
    {
        return NitClient::class;
    }
}
