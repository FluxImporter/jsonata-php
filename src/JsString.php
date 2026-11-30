<?php

namespace FluxImporter\Vendor\Jsonata;

/**
 * Strings by code point, as JSONata counts characters, without building an array of them (one
 * PHP array element per character costs tens of bytes each). A string holding a lone surrogate
 * (kept as its three WTF-8 bytes, see the lexer) is not valid UTF-8; its code points are read by
 * their lead bytes, so the surrogate counts as one, as in JavaScript.
 */
final class JsString
{
    public static function length(string $value): int
    {
        if (mb_check_encoding($value, 'UTF-8')) {
            return mb_strlen($value, 'UTF-8');
        }

        $count = 0;
        $length = strlen($value);
        for ($offset = 0; $offset < $length; $offset += self::width($value, $offset)) {
            $count++;
        }

        return $count;
    }

    /**
     * The code points from $from up to $to (both already within 0..length).
     */
    public static function slice(string $value, int $from, int $to): string
    {
        if ($from >= $to) {
            return '';
        }

        if (mb_check_encoding($value, 'UTF-8')) {
            return mb_substr($value, $from, $to - $from, 'UTF-8');
        }

        $offset = 0;
        $index = 0;
        while ($index < $from) {
            $offset += self::width($value, $offset);
            $index++;
        }
        $start = $offset;
        while ($index < $to) {
            $offset += self::width($value, $offset);
            $index++;
        }

        return substr($value, $start, $offset - $start);
    }

    /**
     * JSONata's $substring: code points, a negative start counts from the end, a missing start
     * (null) reads as NaN. A port of jsonata-js through Flux Importer's EmDash engine.
     */
    public static function substring(string $value, int|float|null $start, int|float|null $count = null): string
    {
        $total = self::length($value);
        $start ??= NAN;
        $begin = $total + $start < 0 ? 0 : $start;

        if ($count === null) {
            return self::slice($value, self::sliceIndex($begin, $total), $total);
        }

        if ($count <= 0) {
            return '';
        }

        $end = $begin >= 0 ? $begin + $count : $total + $begin + $count;

        return self::slice($value, self::sliceIndex($begin, $total), self::sliceIndex($end, $total));
    }

    /**
     * Array.prototype.slice's index: NaN is 0, a fraction is truncated, a negative index counts
     * from the end.
     */
    private static function sliceIndex(int|float $index, int $length): int
    {
        if (is_float($index)) {
            if (is_nan($index)) {
                return 0;
            }
            // Clamped before the cast, which a float beyond PHP's integers would overflow.
            $index = max(-$length - 1.0, min((float) $length, $index));
            $index = $index < 0 ? (int) ceil($index) : (int) floor($index);
        }

        return $index < 0 ? max($length + $index, 0) : min($index, $length);
    }

    /**
     * Bytes in the code point at $offset, from its lead byte; a stray byte is one.
     */
    private static function width(string $value, int $offset): int
    {
        $byte = ord($value[$offset]);

        return match (true) {
            $byte >= 0xF0 && $byte <= 0xF7 => 4,
            $byte >= 0xE0 => 3,
            $byte >= 0xC0 => 2,
            default => 1,
        };
    }
}
