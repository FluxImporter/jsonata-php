<?php

namespace FluxImporter\Vendor\Jsonata\Builtins;

use Closure;
use FluxImporter\Vendor\Jsonata\Evaluator;

class BuiltinDefinition
{
    private ?Signature $parsedSignature;

    public function __construct(
        public readonly string $name,
        public readonly Closure $implementation,
        ?string $signature = null,
    ) {
        $this->parsedSignature = $signature === null ? null : Signature::parse($signature);
    }

    public function invoke(array $arguments, mixed $context, Evaluator $evaluator): mixed
    {
        $arguments = array_map(
            fn (mixed $argument): mixed => $evaluator->normalizePreservingMissingPublic($argument),
            $arguments
        );
        $context = $evaluator->normalizePreservingMissingPublic($context);
        $validatedArguments = $this->parsedSignature?->validate($arguments, $context, $evaluator) ?? $arguments;
        $hooks = $evaluator->hooks();

        if ($hooks !== null) {
            // The hooks see the arguments that are there; a missing one is left out (its key too).
            $present = array_filter(
                $validatedArguments,
                fn (mixed $argument): bool => ! $evaluator->isMissing($argument)
            );
            $present = array_map(fn (mixed $argument): mixed => $evaluator->normalizeValuePublic($argument), $present);

            foreach ($hooks->callBuiltin($this->name, $present, $evaluator->normalizeValuePublic($context)) as $index => $argument) {
                $validatedArguments[$index] = $argument;
            }
        }

        if (! $this->preservesMissingArguments()) {
            // As jsonata-js: a missing first argument gives no result; a missing argument after
            // it counts as left out (null when a later argument is there).
            if (array_key_exists(0, $validatedArguments) && $evaluator->isMissing($validatedArguments[0])) {
                return $evaluator->missingValuePublic();
            }

            while ($validatedArguments !== [] && $evaluator->isMissing(end($validatedArguments))) {
                array_pop($validatedArguments);
            }
        }

        $validatedArguments = array_map(
            fn (mixed $argument): mixed => $this->preservesMissingArguments()
                ? $evaluator->normalizePreservingMissingPublic($argument)
                : ($evaluator->isMissing($argument) ? null : $evaluator->normalizeValuePublic($argument)),
            $validatedArguments
        );
        $context = $evaluator->normalizeValuePublic($context);

        return ($this->implementation)($validatedArguments, $context);
    }

    public function arity(): ?int
    {
        return $this->parsedSignature?->parameterCount();
    }

    private function preservesMissingArguments(): bool
    {
        return in_array($this->name, ['append', 'boolean', 'count', 'error', 'exists', 'fromMillis', 'join', 'type', 'zip'], true);
    }
}
