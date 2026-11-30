<?php

/*
 * Runs one expression with hooks that stop it after 100,000 nodes, as a step limit does, and
 * prints how it ended and how much memory it took. For TailCallTest, which runs it in a separate
 * process under a low memory_limit: running out of memory there is a fatal error that no test
 * could catch.
 */

use FluxImporter\Vendor\Jsonata\EvaluationException;
use FluxImporter\Vendor\Jsonata\EvaluationHooks;
use FluxImporter\Vendor\Jsonata\EvaluationOptions;
use FluxImporter\Vendor\Jsonata\ExpressionService;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$hooks = new class implements EvaluationHooks
{
    private int $steps = 0;

    public function enter(array $node, mixed $input): void
    {
        if (++$this->steps > 100_000) {
            throw new EvaluationException('step limit', 'STEPS');
        }
    }

    public function leave(array $node, mixed $input, mixed $result): void {}

    public function callBuiltin(string $name, array $arguments, mixed $context): array
    {
        return $arguments;
    }
};

$service = new ExpressionService;
$ast = $service->parse($argv[1]);
$before = memory_get_usage();

try {
    $result = json_encode($service->evaluateParsed($ast, [], [], new EvaluationOptions(stack: 200, hooks: $hooks)));
} catch (EvaluationException $exception) {
    $result = $exception->jsonataCode;
}

printf("%s %d\n", $result, intdiv(memory_get_peak_usage() - $before, 1024 * 1024));
