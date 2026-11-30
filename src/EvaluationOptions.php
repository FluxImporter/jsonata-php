<?php

namespace FluxImporter\Vendor\Jsonata;

/**
 * Limits for one evaluation, as jsonata-js 2.2 takes them (0 turns a limit off), plus hooks.
 */
final class EvaluationOptions
{
    public function __construct(
        /** Wall-clock milliseconds before the evaluation fails with D1012. */
        public readonly int $timeoutMs = 0,
        /** Nesting of node evaluations before it fails with D1011. */
        public readonly int $stack = 0,
        /** Longest sequence (a range, an $append, a built result) before it fails with D2015. */
        public readonly int $sequence = 0,
        public readonly ?EvaluationHooks $hooks = null,
    ) {}
}
