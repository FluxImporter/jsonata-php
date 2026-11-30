<?php

/*
 * Evaluating with options (limits that never trigger, hooks that change nothing) gives exactly
 * what evaluating without them gives, on every vendored upstream fixture case.
 */

use FluxImporter\Vendor\Jsonata\EvaluationException;
use FluxImporter\Vendor\Jsonata\EvaluationHooks;
use FluxImporter\Vendor\Jsonata\EvaluationOptions;
use FluxImporter\Vendor\Jsonata\ExpressionService;

function options_parity_outcome(array $case, ?EvaluationOptions $options): array
{
    $service = new ExpressionService;

    try {
        $value = $service->evaluateParsed(
            $service->parse($case['expr']),
            jsonata_upstream_input($case),
            $case['bindings'] ?? [],
            $options
        );

        return ['ok' => true, 'value' => json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR)];
    } catch (EvaluationException $exception) {
        return ['ok' => false, 'code' => $exception->jsonataCode];
    }
}

it('gives the same outcome with permissive options and no-op hooks', function (array $case) {
    if (($case['_group'] ?? null) === 'tail-recursion' || ($case['timelimit'] ?? null) !== null) {
        $this->markTestSkipped('Long-running fixture; the time it takes is what it checks.');
    }

    $hooks = new class implements EvaluationHooks
    {
        public function enter(array $node, mixed $input): void {}

        public function leave(array $node, mixed $input, mixed $result): void {}

        public function callBuiltin(string $name, array $arguments, mixed $context): array
        {
            return $arguments;
        }
    };

    expect(options_parity_outcome($case, new EvaluationOptions(stack: 1000000, sequence: 100000000, hooks: $hooks)))
        ->toBe(options_parity_outcome($case, null), $case['_case_id']);
})->with(fn (): array => jsonata_upstream_all_cases());
