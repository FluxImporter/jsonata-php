<?php

/*
 * Missing arguments, $length/$substring memory, and the tail-call cap, as jsonata 2.2.2 behaves
 * (expected values read from jsonata-js through Flux Importer's EmDash engine; `nope` is a missing
 * field).
 */

use FluxImporter\Vendor\Jsonata\EvaluationException;
use FluxImporter\Vendor\Jsonata\EvaluationHooks;
use FluxImporter\Vendor\Jsonata\EvaluationOptions;
use FluxImporter\Vendor\Jsonata\ExpressionService;

function missing_outcome(string $expression, mixed $input = [], ?EvaluationOptions $options = null): array
{
    $service = new ExpressionService;
    $undefined = new stdClass;

    try {
        $value = $service->evaluateParsed($service->parse($expression), $input, [], $options, $undefined);
    } catch (EvaluationException $exception) {
        return ['error' => $exception->jsonataCode];
    }

    return $value === $undefined ? ['undefined' => true] : ['value' => $value];
}

describe('a missing optional argument counts as left out', function () {
    it('gives what jsonata-js gives', function (string $expression, array $expected) {
        expect(missing_outcome($expression, ['o' => ['b' => 1]]))->toEqual($expected);
    })->with([
        ['$string(5, nope)', ['value' => '5']],
        ['$substring("abcdef", 1, nope)', ['value' => 'bcdef']],
        ['$substring("abcdef", nope, 2)', ['value' => '']],
        ['$substring("abc", nope)', ['value' => 'abc']],
        ['$substringBefore("abc", nope)', ['value' => 'abc']],
        ['$substringAfter("abc", nope)', ['value' => 'abc']],
        ['$pad("a", 5, nope)', ['value' => 'a    ']],
        ['$replace("abc", "b", "x", nope)', ['value' => 'axc']],
        ['$split("a,b", ",", nope)', ['value' => ['a', 'b']]],
        ['$round(1.55, nope)', ['value' => 2]],
        ['$formatBase(255, nope)', ['value' => '255']],
        ['$reduce([1,2], function($a, $b) { $a + $b }, nope)', ['value' => 3]],
        ['$toMillis("2024-01-01", nope)', ['value' => 1704067200000]],
        ['$fromMillis(0, nope, "+0100")', ['value' => '1970-01-01T01:00:00.000+01:00']],
        ['$fromMillis(0, "[Y]", nope)', ['value' => '1970']],
    ]);

    it('gives no result for a missing first argument', function (string $expression) {
        expect(missing_outcome($expression))->toBe(['undefined' => true]);
    })->with([
        '$substring(nope, 1)', '$pad(nope, 3)', '$round(nope)', '$map(nope, function($v) { $v })',
        '$join(nope, ",")', '$join(nope)', '$boolean(nope)', '$lookup(nope, "a")',
    ]);

    it('gives no result where jsonata-js does', function (string $expression) {
        expect(missing_outcome($expression, ['o' => ['b' => 1]]))->toBe(['undefined' => true]);
    })->with(['$lookup({"b": 1}, "a")', '$lookup(o, "a")', '$lookup({"a": 1}, nope)']);

    it('keeps a null that is there', function () {
        expect(missing_outcome('$lookup({"a": null}, "a")'))->toBe(['value' => null]);
    });

    it('fails where jsonata-js fails', function (string $expression, string $code) {
        expect(missing_outcome($expression))->toBe(['error' => $code]);
    })->with([
        ['$power(2, nope)', 'D3061'],
        ['$contains()', 'T0410'],
        ['$contains("abc")', 'T0411'],
    ]);

    it('gives no result for a missing pattern, replacement or separator', function (string $expression) {
        expect(missing_outcome($expression))->toBe(['undefined' => true]);
    })->with(['$replace("abc", nope, "x")', '$replace("abc", "b", nope)', '$split("a,b", nope)', '$contains("abc", nope)']);

    it('leaves missing arguments out of what callBuiltin sees', function () {
        $hooks = new class implements EvaluationHooks
        {
            public array $seen = [];

            public function enter(array $node, mixed $input): void {}

            public function leave(array $node, mixed $input, mixed $result): void {}

            public function callBuiltin(string $name, array $arguments, mixed $context): array
            {
                $this->seen[] = $arguments;

                return $arguments;
            }
        };

        missing_outcome('$string(nope, true)', [], new EvaluationOptions(hooks: $hooks));
        missing_outcome('$pad("a", nope, "-")', [], new EvaluationOptions(hooks: $hooks));

        expect($hooks->seen)->toBe([[1 => true], [0 => 'a', 2 => '-']]);
    });
});

describe('$length and $substring by code point', function () {
    it('counts and slices as JSONata does', function (string $expression, mixed $expected) {
        expect(missing_outcome($expression))->toBe(['value' => $expected]);
    })->with([
        ['$length("a😀é")', 3],
        ['$length("a\ud800b")', 3],
        ['$substring("abcdef", -2)', 'ef'],
        ['$substring("abcdef", -10, 3)', 'abc'],
        ['$substring("abcdef", 1, -1)', ''],
        ['$substring("abcdef", -3, 2)', 'de'],
        ['$substring("abcdef", 2)', 'cdef'],
        ['$substring("abcdef", 10)', ''],
        ['$substring("abcdef", 1.7, 2.9)', 'bcd'],
        ['$substring("abcdef", -2.5, 2)', 'e'],
        ['$substring("a😀é", 1, 1)', '😀'],
        ['$length($substring("a\ud800b", 1, 1))', 1],
    ]);

    it('runs on a multi-megabyte string under a 64 MB memory limit', function (string $expression, string $expected) {
        $script = sprintf(
            'require %s; echo json_encode((new %s)->evaluate(%s, []));',
            var_export(package_path('vendor/autoload.php'), true),
            ExpressionService::class,
            var_export($expression, true)
        );
        $output = [];
        exec(escapeshellarg(PHP_BINARY).' -d memory_limit=64M -r '.escapeshellarg($script).' 2>&1', $output, $status);

        expect($status)->toBe(0, implode("\n", $output));
        expect(implode("\n", $output))->toBe($expected);
    })->with([
        ["\$length(\$join(\$map([1..450], function(\$i) { 'x' }), \$pad('', 10000, 'é')))", '4490450'],
        ["\$length(\$substring(\$join(\$map([1..450], function(\$i) { 'x' }), \$pad('', 10000, 'é')), 5, 4000000))", '4000000'],
    ]);
});

describe('tail calls', function () {
    it('lets the hooks decide how long a tail-recursive loop runs', function () {
        $hooks = new class implements EvaluationHooks
        {
            public function enter(array $node, mixed $input): void {}

            public function leave(array $node, mixed $input, mixed $result): void {}

            public function callBuiltin(string $name, array $arguments, mixed $context): array
            {
                return $arguments;
            }
        };

        expect(missing_outcome(
            '($f := function($n, $a) { $n > 0 ? $f($n - 1, $a + 1) : $a }; $f(15000, 0))',
            [],
            new EvaluationOptions(stack: 200, hooks: $hooks)
        ))->toBe(['value' => 15000]);
    });
});
