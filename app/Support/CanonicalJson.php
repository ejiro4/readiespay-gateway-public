<?php

declare(strict_types=1);

namespace App\Support;

final class CanonicalJson
{
    public static function encode(mixed $data): string
    {
        return json_encode(
            self::normalize($data),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }

    private static function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map([self::class, 'normalize'], $value);
        }

        ksort($value);
        $out = [];
        foreach ($value as $k => $v) {
            $out[$k] = self::normalize($v);
        }

        return $out;
    }
}
