<?php

/*
 * Tail calls as jsonata-js makes them (a trampoline), and the depth jsonata-js counts. Expected
 * values read from jsonata-js 2.2.2 through Flux Importer's EmDash engine (depth limit 200).
 */

use FluxImporter\Vendor\Jsonata\EvaluationException;
use FluxImporter\Vendor\Jsonata\EvaluationHooks;
use FluxImporter\Vendor\Jsonata\EvaluationOptions;
use FluxImporter\Vendor\Jsonata\ExpressionService;
use FluxImporter\Vendor\Jsonata\TailCall;

function tail_outcome(string $expression, ?EvaluationHooks $hooks = null): array
{
    $service = new ExpressionService;

    try {
        return ['value' => $service->evaluateParsed($service->parse($expression), [], [], new EvaluationOptions(stack: 200, hooks: $hooks))];
    } catch (EvaluationException $exception) {
        return ['error' => $exception->jsonataCode];
    }
}

function recording_hooks(): EvaluationHooks
{
    return new class implements EvaluationHooks
    {
        /** @var list<string> */
        public array $entered = [];

        /** @var list<mixed> */
        public array $results = [];

        public function enter(array $node, mixed $input): void
        {
            $this->entered[] = $node['type'];
        }

        public function leave(array $node, mixed $input, mixed $result): void
        {
            $this->results[] = $result;
        }

        public function callBuiltin(string $name, array $arguments, mixed $context): array
        {
            return $arguments;
        }
    };
}

describe('a tail-recursive loop', function () {
    it('runs in constant memory until the hooks stop it, under a 64 MB memory limit', function (string $expression) {
        $output = [];
        exec(
            escapeshellarg(PHP_BINARY).' -d memory_limit=64M '.escapeshellarg(package_path('tests/fixtures/tail-loop.php')).' '.escapeshellarg($expression).' 2>&1',
            $output,
            $status
        );

        expect($status)->toBe(0, implode("\n", $output));
        [$ending, $megabytes] = explode(' ', implode("\n", $output));
        expect($ending)->toBe('STEPS');
        expect((int) $megabytes)->toBeLessThan(8);
    })->with([
        '($f := function($n) { $f($n) }; $f(1))',
        '($f := function($n) { ($f($n)) }; $f(1))',
        '($f := function($n) { $n ? $f($n) : 0 }; $f(1))',
        '($f := function() { $f() }; $f())',
        '($f := function($n) { $n > 0 ? $f($n - 1) : 0 }; $f(1000000))',
        '($f := function($n) { ($x := $n - 1; $f($x)) }; $f(1))',
    ]);

    it('finishes at any length, within the depth limit', function () {
        expect(tail_outcome('($f := function($n, $a) { $n > 0 ? $f($n - 1, $a + 1) : $a }; $f(30000, 0))', recording_hooks()))
            ->toBe(['value' => 30000]);
    });

    it('makes a tail call to a built-in or another lambda', function (string $expression, mixed $expected) {
        expect(tail_outcome($expression))->toBe(['value' => $expected]);
    })->with([
        ['(function($x) { $string($x) })(5)', '5'],
        ['$map([1, 2], function($v) { $string($v) })', ['1', '2']],
        ['($even := function($n) { $n = 0 ? true : $odd($n - 1) }; $odd := function($n) { $n = 0 ? false : $even($n - 1) }; $even(5001))', false],
    ]);

    it('shows the hooks a TailCall for the call in tail position, never as the result', function () {
        $hooks = recording_hooks();

        expect(tail_outcome('($f := function($n) { $n > 0 ? $f($n - 1) : "done" }; $f(2))', $hooks))->toBe(['value' => 'done']);
        expect(array_filter($hooks->results, fn ($result) => $result instanceof TailCall))->toHaveCount(4);
        expect(end($hooks->results))->toBe('done');
    });
});

describe('the depth limit, counted as jsonata-js counts it', function () {
    it('counts blocks nested in a lambda tail position', function (int $levels, array $expected) {
        expect(tail_outcome('(function(){ '.str_repeat('(', $levels).'1'.str_repeat(')', $levels).' })()'))->toBe($expected);
    })->with([
        [198, ['value' => 1]],
        [199, ['error' => 'D1011']],
        [1300, ['error' => 'D1011']],
    ]);

    it('counts recursion that is not in tail position', function (int $n, array $expected) {
        expect(tail_outcome("(\$f := function(\$n) { \$n > 0 ? 1 + \$f(\$n - 1) : 0 }; \$f($n))"))->toBe($expected);
    })->with([
        [65, ['value' => 65]],
        [66, ['error' => 'D1011']],
    ]);

    it('counts a block of several expressions as one node', function () {
        $hooks = recording_hooks();
        tail_outcome('(1; 2)', $hooks);

        expect($hooks->entered)->toBe(['grouping', 'literal', 'literal']);
    });
});

describe('$formatBase', function () {
    it('rounds the value and the radix as jsonata-js does (half to even)', function (string $expression, string $expected) {
        expect(tail_outcome($expression))->toBe(['value' => $expected]);
    })->with([
        ['$formatBase(255, 16.9)', 'f0'],
        ['$formatBase(255, 16.5)', 'ff'],
        ['$formatBase(255, 15.5)', 'ff'],
        ['$formatBase(2.5)', '2'],
        ['$formatBase(3.5)', '4'],
        ['$formatBase(-2.5, 2)', '-10'],
    ]);
});
