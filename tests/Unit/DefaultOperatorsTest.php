<?php

/*
 * `?:` and `??` as jsonata-js parses them: conditions (`a ? a : b` and `$exists(a) ? a : b`), so the
 * right side is evaluated only when it's needed, sits in a lambda's tail position, and takes
 * everything after the operator. Expected values read from jsonata-js 2.2.2 through Flux
 * Importer's EmDash engine (shared cases c564-c588).
 */

use FluxImporter\Vendor\Jsonata\EvaluationException;
use FluxImporter\Vendor\Jsonata\EvaluationHooks;
use FluxImporter\Vendor\Jsonata\EvaluationOptions;
use FluxImporter\Vendor\Jsonata\ExpressionService;

function default_outcome(string $expression, ?EvaluationHooks $hooks = null): array
{
    $service = new ExpressionService;
    $undefined = new stdClass;
    $input = ['o' => ['b' => 1], 'items' => [['tag' => 'a'], ['tag' => ''], []]];

    try {
        $value = $service->evaluateParsed($service->parse($expression), $input, [], new EvaluationOptions(stack: 200, hooks: $hooks), $undefined);
    } catch (EvaluationException $exception) {
        return ['error' => $exception->jsonataCode];
    }

    return $value === $undefined ? ['undefined' => true] : ['value' => $value];
}

function builtin_recorder(): EvaluationHooks
{
    return new class implements EvaluationHooks
    {
        /** @var list<string> */
        public array $called = [];

        public function enter(array $node, mixed $input): void {}

        public function leave(array $node, mixed $input, mixed $result): void {}

        public function callBuiltin(string $name, array $arguments, mixed $context): array
        {
            $this->called[] = $name;

            return $arguments;
        }
    };
}

describe('?: and ??', function () {
    it('leave the right side alone when the left side is the result', function (string $expression) {
        $hooks = builtin_recorder();

        expect(default_outcome($expression, $hooks))->toBe(['value' => 1]);
        expect($hooks->called)->not->toContain('pad');
    })->with([
        "1 ?: \$pad('a', 100000000)",
        "1 ?? \$pad('a', 100000000)",
    ]);

    it('evaluate the right side when the left side is falsy or missing', function (string $expression) {
        $hooks = builtin_recorder();
        default_outcome($expression, $hooks);

        expect($hooks->called)->toContain('pad');
    })->with([
        "0 ?: \$pad('a', 3)",
        "nope ?? \$pad('a', 3)",
    ]);

    it('guard recursion, with the right side in tail position', function (string $expression, mixed $expected) {
        expect(default_outcome($expression, builtin_recorder()))->toBe(['value' => $expected]);
    })->with([
        ['($f := function($n) { $n ?: $f($n) }; $f(1))', 1],
        ['($f := function($n) { $n ?? $f($n) }; $f(1))', 1],
        ['($f := function($n) { $n > 1000 ?: $f($n + 1) }; $f(1))', true],
        ["(\$f := function(\$n) { \$lookup({'1000': \$n}, \$string(\$n)) ?? \$f(\$n + 1) }; \$f(1))", 1000],
    ]);

    it('give what jsonata-js gives', function (string $expression, array $expected) {
        expect(default_outcome($expression))->toBe($expected);
    })->with([
        ["nope ?? 'x'", ['value' => 'x']],
        ["null ?? 'x'", ['value' => null]],
        ["false ?? 'x'", ['value' => false]],
        ["o.b ?? 'x'", ['value' => 1]],
        ["'' ?: 'x'", ['value' => 'x']],
        ["0 ?: 'x'", ['value' => 'x']],
        ["[] ?: 'x'", ['value' => 'x']],
        ["nope ?? missing ?? 'z'", ['value' => 'z']],
        ["nope ?: '' ?: 'z'", ['value' => 'z']],
        ["(nope ?: 0) ?: 'z'", ['value' => 'z']],
        ["'a' ?: nope ?? 'b'", ['value' => 'a']],
        ["nope ?? '' ?: 'c'", ['value' => 'c']],
        ["1 ?: 0 ? 'yes' : 'no'", ['value' => 1]],
        ["\$string(nope ?? 'd')", ['value' => 'd']],
        ["items.(tag ?: 'none')", ['value' => ['a', 'none', 'none']]],
        ['nope ?: nope2', ['undefined' => true]],
    ]);

    // jsonata-js gives `?:` and `??` the binding power of `=` (40), above `and` (30) and `or` (25).
    it('bind more tightly than and and or', function (string $expression, array $expected) {
        expect(default_outcome($expression))->toBe($expected);
    })->with([
        ["true and 0 ?: 'x'", ['value' => true]],
        ["false or 0 ?: 'x'", ['value' => true]],
        ["true and nope ?? 'x'", ['value' => true]],
        ["true and 0 ?: false or 'w'", ['value' => true]],
        ["(true and 0) ?: 'x'", ['value' => 'x']],
        ["1 = 2 ?: 'x'", ['value' => 'x']],
        ["1 in [2] ?: 'r'", ['value' => 'r']],
        ["1 ~> \$string ?: 'q'", ['value' => '1']],
        ["'' & '' ?: 'c'", ['value' => 'c']],
        ['0 ?: $x := 5', ['value' => 5]],
    ]);
});
