<?php

namespace FluxImporter\Vendor\Jsonata;

/**
 * Called during an evaluation given EvaluationOptions with hooks, like jsonata-js's
 * __evaluate_entry and __evaluate_exit callbacks. Any of them may throw to stop the evaluation;
 * the exception reaches the caller of evaluateParsed unchanged.
 *
 * Values passed in are the evaluator's own: a value may be an internal marker (for a missing
 * value or a tuple), so hooks should only measure them, not interpret them.
 */
interface EvaluationHooks
{
    /**
     * Before a node of the parsed expression is evaluated against $input.
     *
     * @param  array<string, mixed>  $node
     */
    public function enter(array $node, mixed $input): void;

    /**
     * After a node gave $result.
     *
     * @param  array<string, mixed>  $node
     */
    public function leave(array $node, mixed $input, mixed $result): void;

    /**
     * Before a built-in function runs, with its arguments after signature validation (a
     * context argument already filled in). Returns the arguments to call it with.
     *
     * @param  array<int, mixed>  $arguments
     * @return array<int, mixed>
     */
    public function callBuiltin(string $name, array $arguments, mixed $context): array;
}
