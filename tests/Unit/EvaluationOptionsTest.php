<?php

/*
 * The fork's evaluation limits and hooks, modelled on jsonata-js 2.2's `timeout`, `stack` and
 * `sequence` options (codes D1012, D1011, D2015) and its __evaluate_entry/__evaluate_exit hooks.
 */

use FluxImporter\Vendor\Jsonata\EvaluationException;
use FluxImporter\Vendor\Jsonata\EvaluationHooks;
use FluxImporter\Vendor\Jsonata\EvaluationOptions;
use FluxImporter\Vendor\Jsonata\ExpressionService;

function options_error(string $expression, EvaluationOptions $options, mixed $input = []): ?EvaluationException
{
    $service = new ExpressionService;

    try {
        $service->evaluateParsed($service->parse($expression), $input, [], $options);
    } catch (EvaluationException $exception) {
        return $exception;
    }

    return null;
}

describe('parse and evaluateParsed', function () {
    it('parses once and evaluates many times', function () {
        $service = new ExpressionService;
        $ast = $service->parse('a + 1');

        expect($ast)->toBeArray()->and($ast['type'])->toBe('binary');
        expect($service->evaluateParsed($ast, ['a' => 1]))->toBe(2);
        expect($service->evaluateParsed($ast, ['a' => 5]))->toBe(6);
    });

    it('returns the given value for no result', function () {
        $service = new ExpressionService;
        $undefined = new stdClass;

        expect($service->evaluateParsed($service->parse('nope'), [], [], null, $undefined))->toBe($undefined);
        expect($service->evaluateParsed($service->parse('null'), [], [], null, $undefined))->toBeNull();
    });

    it('reports a syntax error from parse with its code and position', function () {
        try {
            (new ExpressionService)->parse('price >');
            $this->fail('No exception');
        } catch (EvaluationException $exception) {
            expect($exception->jsonataCode)->toBe('S0207');
            expect($exception->position)->toBeGreaterThan(0);
        }
    });
});

describe('sequence limit', function () {
    it('refuses a range longer than the limit before building it', function () {
        $error = options_error('$count([1..5000000])', new EvaluationOptions(sequence: 100000));

        expect($error?->jsonataCode)->toBe('D2015');
    });

    it('refuses a range in a chain longer than the limit', function () {
        expect(options_error('[1..5000] ~> $count()', new EvaluationOptions(sequence: 100))?->jsonataCode)
            ->toBe('D2015');
    });

    it('refuses a sequence longer than the limit', function () {
        $input = ['items' => array_map(fn (int $i): array => ['a' => $i], range(1, 200))];

        expect(options_error('items.a', new EvaluationOptions(sequence: 100), $input)?->jsonataCode)->toBe('D2015');
        expect(options_error('$append(items, items)', new EvaluationOptions(sequence: 300), $input)?->jsonataCode)
            ->toBe('D2015');
    });

    it('allows a sequence at the limit', function () {
        $service = new ExpressionService;

        expect($service->evaluateParsed($service->parse('$count([1..100])'), [], [], new EvaluationOptions(sequence: 100)))
            ->toBe(100);
    });
});

describe('depth limit', function () {
    it('stops deep recursion with D1011', function () {
        $error = options_error(
            '($f := function($n) { $n > 0 ? 1 + $f($n - 1) : 0 }; $f(1000))',
            new EvaluationOptions(stack: 200)
        );

        expect($error?->jsonataCode)->toBe('D1011');
    });

    it('allows shallow expressions', function () {
        $service = new ExpressionService;

        expect($service->evaluateParsed($service->parse('1 + 2 * 3'), [], [], new EvaluationOptions(stack: 200)))
            ->toBe(7);
    });
});

describe('time limit', function () {
    it('stops a long evaluation with D1012', function () {
        $started = hrtime(true);
        $error = options_error(
            '$count($map([1..3000], function($a) { $map([1..3000], function($b) { $a * $b }) }))',
            new EvaluationOptions(timeoutMs: 50)
        );

        expect($error?->jsonataCode)->toBe('D1012');
        expect((hrtime(true) - $started) / 1e6)->toBeLessThan(2000);
    });
});

describe('hooks', function () {
    it('calls enter and leave for each node', function () {
        $hooks = new class implements EvaluationHooks
        {
            public array $entered = [];

            public array $left = [];

            public function enter(array $node, mixed $input): void
            {
                $this->entered[] = $node['type'];
            }

            public function leave(array $node, mixed $input, mixed $result): void
            {
                $this->left[] = [$node['type'], $result];
            }

            public function callBuiltin(string $name, array $arguments, mixed $context): array
            {
                return $arguments;
            }
        };
        $service = new ExpressionService;

        expect($service->evaluateParsed($service->parse('1 + 2'), [], [], new EvaluationOptions(hooks: $hooks)))->toBe(3);
        expect($hooks->entered)->toBe(['binary', 'literal', 'literal']);
        expect($hooks->left)->toBe([['literal', 1], ['literal', 2], ['binary', 3]]);
    });

    it('lets callBuiltin change the arguments or refuse the call', function () {
        $hooks = new class implements EvaluationHooks
        {
            public array $calls = [];

            public function enter(array $node, mixed $input): void {}

            public function leave(array $node, mixed $input, mixed $result): void {}

            public function callBuiltin(string $name, array $arguments, mixed $context): array
            {
                $this->calls[] = $name;
                if ($name === 'pad' && abs($arguments[1]) > 10) {
                    throw new RuntimeException('$pad width is limited to 10 characters');
                }

                return $name === 'uppercase' ? ['changed'] : $arguments;
            }
        };
        $service = new ExpressionService;
        $options = new EvaluationOptions(hooks: $hooks);

        expect($service->evaluateParsed($service->parse("\$uppercase('a')"), [], [], $options))->toBe('CHANGED');
        expect($service->evaluateParsed($service->parse("'ab' ~> \$uppercase()"), [], [], $options))->toBe('CHANGED');
        expect(fn () => $service->evaluateParsed($service->parse("\$pad('a', 100)"), [], [], $options))
            ->toThrow(RuntimeException::class, '$pad width is limited to 10 characters');
        expect($hooks->calls)->toBe(['uppercase', 'uppercase', 'pad']);
    });

    it('passes validated arguments, with the context filled in', function () {
        $hooks = new class implements EvaluationHooks
        {
            public array $arguments = [];

            public function enter(array $node, mixed $input): void {}

            public function leave(array $node, mixed $input, mixed $result): void {}

            public function callBuiltin(string $name, array $arguments, mixed $context): array
            {
                $this->arguments[] = $arguments;

                return $arguments;
            }
        };
        $service = new ExpressionService;

        $service->evaluateParsed($service->parse('s.$length()'), ['s' => 'abc'], [], new EvaluationOptions(hooks: $hooks));

        expect($hooks->arguments)->toBe([['abc']]);
    });
});
