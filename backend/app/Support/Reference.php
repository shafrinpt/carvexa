<?php

namespace App\Support;

use Illuminate\Support\Str;

final class Reference
{
    /** Human-friendly, collision-resistant reference, e.g. CVX-7KQ2M9XA. */
    public static function make(string $prefix): string
    {
        return $prefix.'-'.strtoupper(Str::random(8));
    }

    public static function unique(string $prefix, string $modelClass, string $column = 'reference'): string
    {
        do {
            $ref = self::make($prefix);
        } while ($modelClass::where($column, $ref)->exists());

        return $ref;
    }
}
