<?php

namespace FluxImporter\Vendor\Jsonata;

use Closure;
use stdClass;

/**
 * Numbers and JSON as JavaScript reads and writes them. JSONata runs on JavaScript doubles, so an
 * integer above 2^53 is a double there, and a number is written by Number.prototype.toString
 * (shortest round trip, exponent form from 1e21 and below 1e-6).
 */
final class JsNumber
{
    /** The largest integer a double holds exactly (Number.MAX_SAFE_INTEGER). */
    public const MAX_SAFE_INTEGER = 9007199254740991;

    /**
     * An integer as JavaScript holds it: a double once it is beyond 2^53.
     */
    public static function normalize(int|float $value): int|float
    {
        if (is_int($value) && ($value > self::MAX_SAFE_INTEGER || $value < -self::MAX_SAFE_INTEGER)) {
            return (float) $value;
        }

        return $value;
    }

    /**
     * Reads decimal integer digits as JavaScript does: exact up to 2^53, a double beyond.
     */
    public static function parseInteger(string $digits): int|float
    {
        $float = (float) $digits;

        if (abs($float) <= self::MAX_SAFE_INTEGER) {
            return (int) $digits;
        }

        return $float;
    }

    /**
     * Number.prototype.toString(): the shortest digits that read back as the same double.
     */
    public static function toString(int|float $value): string
    {
        if (is_int($value)) {
            if ($value <= self::MAX_SAFE_INTEGER && $value >= -self::MAX_SAFE_INTEGER) {
                return (string) $value;
            }

            $value = (float) $value;
        }

        if (is_nan($value)) {
            return 'NaN';
        }

        if (is_infinite($value)) {
            return $value > 0 ? 'Infinity' : '-Infinity';
        }

        if ($value == 0.0) {
            return '0';
        }

        $sign = $value < 0 ? '-' : '';
        [$digits, $exponent] = self::shortestDigits(abs($value));
        $k = strlen($digits);
        $n = $exponent + 1;

        if ($k <= $n && $n <= 21) {
            return $sign.$digits.str_repeat('0', $n - $k);
        }

        if ($n > 0 && $n <= 21) {
            return $sign.substr($digits, 0, $n).'.'.substr($digits, $n);
        }

        if ($n > -6 && $n <= 0) {
            return $sign.'0.'.str_repeat('0', -$n).$digits;
        }

        $e = $n - 1;
        $mantissa = $k === 1 ? $digits : $digits[0].'.'.substr($digits, 1);

        return $sign.$mantissa.'e'.($e >= 0 ? '+' : '-').abs($e);
    }

    /**
     * JSONata's number to text in $string and `&`: an integer as toString writes it, any other
     * number rounded to 15 significant digits first (`Number(n.toPrecision(15))`).
     */
    public static function toJsonataString(int|float $value): string
    {
        return self::toString(self::toPrecision15($value));
    }

    /**
     * `Number(n.toPrecision(15))` for a number that is not an integer; an integer unchanged.
     */
    public static function toPrecision15(int|float $value): int|float
    {
        if (is_float($value) && is_finite($value) && floor($value) !== $value) {
            return (float) sprintf('%.14e', $value);
        }

        return $value;
    }

    /**
     * JSON.stringify(): arrays that are lists as arrays, other arrays and objects as objects, an
     * empty stdClass as `{}`, numbers as toString writes them (non-finite ones as `null`),
     * functions as `$function` gives them (null when `$function` is null, as JSON.stringify leaves
     * a function out). `$number` rewrites each number first (JSONata's $string rounds them).
     *
     * @param  (Closure(int|float): (int|float))|null  $number
     */
    public static function stringify(mixed $value, ?Closure $number = null, ?Closure $function = null): string
    {
        if ($value === null || is_bool($value)) {
            return $value === null ? 'null' : ($value ? 'true' : 'false');
        }

        if (is_int($value) || is_float($value)) {
            $value = $number === null ? $value : $number($value);

            return is_float($value) && ! is_finite($value) ? 'null' : self::toString($value);
        }

        if (is_string($value)) {
            return self::stringifyString($value);
        }

        if ($value instanceof Closure) {
            return $function === null ? 'null' : self::stringify($function($value), $number, $function);
        }

        if ($value instanceof stdClass) {
            $value = get_object_vars($value);
            if ($value === []) {
                return '{}';
            }
        }

        if (is_array($value)) {
            $parts = [];

            if (array_is_list($value)) {
                foreach ($value as $item) {
                    $parts[] = self::stringify($item, $number, $function);
                }

                return '['.implode(',', $parts).']';
            }

            foreach ($value as $key => $item) {
                $parts[] = self::stringifyString((string) $key).':'.self::stringify($item, $number, $function);
            }

            return '{'.implode(',', $parts).'}';
        }

        return 'null';
    }

    private static function stringifyString(string $value): string
    {
        return (string) json_encode(
            $value,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS
            | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    /**
     * The fewest significant digits that read back as $value, and the decimal exponent of the
     * first. sprintf's %e rounds correctly, so the first precision that round-trips is the
     * closest such decimal.
     *
     * @return array{0: string, 1: int}
     */
    private static function shortestDigits(float $value): array
    {
        for ($precision = 1; $precision <= 17; $precision++) {
            $formatted = sprintf('%.'.($precision - 1).'e', $value);

            if ((float) $formatted === $value) {
                break;
            }
        }

        [$mantissa, $exponent] = explode('e', $formatted);
        $digits = rtrim(str_replace('.', '', $mantissa), '0');

        return [$digits === '' ? '0' : $digits, (int) $exponent];
    }
}
