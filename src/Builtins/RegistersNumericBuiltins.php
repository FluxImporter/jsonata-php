<?php

namespace FluxImporter\Vendor\Jsonata\Builtins;

use FluxImporter\Vendor\Jsonata\EvaluationException;
use FluxImporter\Vendor\Jsonata\Evaluator;
use FluxImporter\Vendor\Jsonata\JsNumber;

trait RegistersNumericBuiltins
{
    /**
     * @return array<int, BuiltinDefinition>
     */
    protected function numericBuiltinDefinitions(Evaluator $evaluator, mixed $rootContext): array
    {
        return [
            $this->builtin('sum', function (array $arguments) use ($evaluator): int|float {
                $values = $evaluator->toSequence($arguments[0] ?? null);

                return array_reduce($values, function (int|float $carry, mixed $value): int|float {
                    return $carry + $this->toNumber($value);
                }, 0);
            }, '<a<n>:n>'),
            $this->builtin('number', fn (array $arguments): int|float => $this->toNumber($arguments[0] ?? null), '<(nsb)-:n>'),
            $this->builtin('abs', fn (array $arguments): int|float => abs($this->toNumber($arguments[0] ?? null)), '<n-:n>'),
            $this->builtin('floor', fn (array $arguments): int|float => $this->integral(floor($this->toNumber($arguments[0] ?? null))), '<n-:n>'),
            $this->builtin('ceil', fn (array $arguments): int|float => $this->integral(ceil($this->toNumber($arguments[0] ?? null))), '<n-:n>'),
            $this->builtin('round', function (array $arguments): float {
                $precision = (int) ($arguments[1] ?? 0);

                return round($this->toNumber($arguments[0] ?? null), $precision, PHP_ROUND_HALF_EVEN);
            }, '<n-n?:n>'),
            // An empty array has no minimum, maximum or average: no result, as in jsonata-js.
            $this->builtin('min', fn (array $arguments): mixed => $this->minOrMax($evaluator->toSequence($arguments[0] ?? null), 'min') ?? $evaluator->missingValuePublic(), '<a<n>:n>'),
            $this->builtin('max', fn (array $arguments): mixed => $this->minOrMax($evaluator->toSequence($arguments[0] ?? null), 'max') ?? $evaluator->missingValuePublic(), '<a<n>:n>'),
            $this->builtin('average', function (array $arguments) use ($evaluator): mixed {
                $values = $this->numericSequence($evaluator->toSequence($arguments[0] ?? null));

                return $values === [] ? $evaluator->missingValuePublic() : array_sum($values) / count($values);
            }, '<a<n>:n>'),
            $this->builtin('sqrt', function (array $arguments): float {
                $value = $this->toNumber($arguments[0] ?? null);
                if ($value < 0) {
                    throw new EvaluationException(
                        sprintf('Error D3060: The sqrt function cannot be applied to a negative number: %s.', $value),
                        'D3060'
                    );
                }

                return sqrt($value);
            }, '<n-:n>'),
            $this->builtin('power', function (array $arguments): int|float {
                $base = $this->toNumber($arguments[0] ?? null);

                // jsonata-js: Math.pow(base, undefined) is NaN, an invalid number.
                if (($arguments[1] ?? null) === null) {
                    throw new EvaluationException(
                        sprintf('Error D3061: The power function produced an invalid JSON number for base=%s exponent=undefined.', $base),
                        'D3061'
                    );
                }

                $exponent = $this->toNumber($arguments[1]);
                $result = $base ** $exponent;

                if (is_infinite($result) || is_nan($result)) {
                    throw new EvaluationException(
                        sprintf('Error D3061: The power function produced an invalid JSON number for base=%s exponent=%s.', $base, $exponent),
                        'D3061'
                    );
                }

                return $result;
            }, '<n-n:n>'),
            $this->builtin('random', fn (): float => lcg_value(), '<:n>'),
            $this->builtin('formatNumber', function (array $arguments): ?string {
                if (! array_key_exists(0, $arguments) || $arguments[0] === null) {
                    return null;
                }

                $value = $this->toNumber($arguments[0]);
                $picture = (string) ($arguments[1] ?? '');
                $options = is_array($arguments[2] ?? null) ? $arguments[2] : [];

                return $this->numberFormatter->format($value, $picture, $options);
            }, '<n-so?:s>'),
            $this->builtin('formatBase', function (array $arguments): string {
                // Both rounded as $round rounds (half to even), as in jsonata-js.
                $value = (int) round($this->toNumber($arguments[0] ?? null), 0, PHP_ROUND_HALF_EVEN);
                $radix = array_key_exists(1, $arguments) ? (int) round($this->toNumber($arguments[1]), 0, PHP_ROUND_HALF_EVEN) : 10;

                if ($radix < 2 || $radix > 36) {
                    throw new EvaluationException(
                        sprintf('Error D3100: The radix of the formatBase function must be between 2 and 36. It was given %d.', $radix),
                        'D3100'
                    );
                }

                $sign = $value < 0 ? '-' : '';

                return $sign.strtolower(base_convert((string) abs($value), 10, $radix));
            }, '<n-n?:s>'),
        ];
    }

    /**
     * A whole number as an integer while a double holds it exactly, else the double.
     */
    private function integral(float $value): int|float
    {
        return abs($value) <= JsNumber::MAX_SAFE_INTEGER ? (int) $value : $value;
    }
}
