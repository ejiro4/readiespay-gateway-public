<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\Uid\Ulid as SymfonyUlid;

final class Ulid
{
    public static function generate(string $prefix = ''): string
    {
        $ulid = (string) new SymfonyUlid();

        return $prefix === '' ? $ulid : $prefix.'_'.$ulid;
    }
}
