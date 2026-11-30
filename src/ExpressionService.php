<?php

namespace FluxImporter\Vendor\Jsonata;

use FluxImporter\Vendor\Jsonata\Formatters\IntegerFormatter;
use FluxImporter\Vendor\Jsonata\Formatters\NumberFormatter;

class ExpressionService
{
    public function __construct(
        ?Lexer $lexer = null,
        ?Parser $parser = null,
        ?Evaluator $evaluator = null,
    ) {
        $lexer ??= new Lexer;
        $parser ??= new Parser;
        $evaluator ??= new Evaluator(
            new Functions($lexer, $parser, new IntegerFormatter, new NumberFormatter)
        );

        $this->lexer = $lexer;
        $this->parser = $parser;
        $this->evaluator = $evaluator;
    }

    private readonly Lexer $lexer;

    private readonly Parser $parser;

    private readonly Evaluator $evaluator;

    /**
     * @param  array<string, mixed>  $bindings
     */
    public function evaluate(string $expression, mixed $context, array $bindings = []): mixed
    {
        return $this->evaluateParsed($this->parse($expression), $context, $bindings);
    }

    /**
     * Parses an expression into its syntax tree: nested arrays, each node with a `type`. Fails
     * with an EvaluationException carrying the S-code and position of a syntax error.
     *
     * @return array<string, mixed>
     */
    public function parse(string $expression): array
    {
        return $this->parser->parse($this->lexer->tokenize($expression));
    }

    /**
     * Evaluates a tree from parse(). Returns $undefined when the expression gives no result
     * (JSONata's undefined), which evaluate() returns as null.
     *
     * @param  array<string, mixed>  $ast
     * @param  array<string, mixed>  $bindings
     */
    public function evaluateParsed(
        array $ast,
        mixed $context,
        array $bindings = [],
        ?EvaluationOptions $options = null,
        mixed $undefined = null,
    ): mixed {
        return $this->evaluator->evaluateWithContext($ast, $context, $context, $bindings, $options, $undefined);
    }
}
