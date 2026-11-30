<?php

namespace FluxImporter\Vendor\Jsonata;

use Closure;

/**
 * A function call in a lambda's tail position, with its function and arguments already
 * evaluated but not yet applied. The lambda returns it instead of calling, and the call that
 * applied the lambda makes it in a loop (jsonata-js's trampoline), so a tail-recursive loop runs
 * in constant PHP stack and memory however many times it repeats.
 *
 * It is what `EvaluationHooks::leave` sees as the result of a call in tail position, and of a
 * conditional, block or sequence that ends in one (jsonata-js's tail-call thunk, a function
 * value). It never reaches an evaluation's result.
 */
final class TailCall
{
    /**
     * @param  array<int, mixed>  $arguments
     */
    public function __construct(
        public readonly Closure $callee,
        public readonly array $arguments,
        public readonly mixed $context,
    ) {}
}
