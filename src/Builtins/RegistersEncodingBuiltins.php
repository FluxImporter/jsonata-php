<?php

namespace FluxImporter\Vendor\Jsonata\Builtins;

use FluxImporter\Vendor\Jsonata\EvaluationException;
use FluxImporter\Vendor\Jsonata\Evaluator;

trait RegistersEncodingBuiltins
{
    /**
     * @return array<int, BuiltinDefinition>
     */
    protected function encodingBuiltinDefinitions(Evaluator $evaluator, mixed $rootContext): array
    {
        return [
            $this->builtin('base64encode', fn (array $arguments): string => base64_encode($evaluator->stringifyPublic($arguments[0] ?? '')), '<s-:s>'),
            $this->builtin('base64decode', function (array $arguments) use ($evaluator): string {
                return base64_decode($evaluator->stringifyPublic($arguments[0] ?? ''), true) ?: '';
            }, '<s-:s>'),
            $this->builtin('encodeUrlComponent', function (array $arguments) use ($evaluator): string {
                return $this->encodeUrlString($evaluator->stringifyPublic($arguments[0] ?? ''), 'encodeUrlComponent', true);
            }, '<s-:s>'),
            $this->builtin('decodeUrlComponent', function (array $arguments) use ($evaluator): string {
                return $this->decodeUrlString($evaluator->stringifyPublic($arguments[0] ?? ''), 'decodeUrlComponent');
            }, '<s-:s>'),
            $this->builtin('encodeUrl', function (array $arguments) use ($evaluator): string {
                return $this->encodeUrlString($evaluator->stringifyPublic($arguments[0] ?? ''), 'encodeUrl', false);
            }, '<s-:s>'),
            $this->builtin('decodeUrl', function (array $arguments) use ($evaluator): string {
                return $this->decodeUrlString($evaluator->stringifyPublic($arguments[0] ?? ''), 'decodeUrl');
            }, '<s-:s>'),
        ];
    }

    private function encodeUrlString(string $value, string $functionName, bool $component): string
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            throw new EvaluationException(
                sprintf('Error D3140: Malformed URL passed to $%s(): "%s"', $functionName, $value),
                'D3140'
            );
        }

        // rawurlencode leaves A-Z a-z 0-9 - _ . ~; encodeURIComponent also leaves ! * ' ( ),
        // and encodeURI also leaves ; , / ? : @ & = + $ # (but not [ and ]).
        $unescaped = ['%21' => '!', '%2A' => '*', '%27' => '\'', '%28' => '(', '%29' => ')'];

        if (! $component) {
            $unescaped += [
                '%3B' => ';', '%2C' => ',', '%2F' => '/', '%3F' => '?', '%3A' => ':', '%40' => '@',
                '%26' => '&', '%3D' => '=', '%2B' => '+', '%24' => '$', '%23' => '#',
            ];
        }

        return strtr(rawurlencode($value), $unescaped);
    }

    /**
     * decodeURIComponent, or decodeURI for $decodeUrl, which keeps the escapes of the characters
     * encodeURI leaves (`%2F` stays `%2F`). A `%` without two hex digits after it, or escapes
     * that are not UTF-8, fail with D3140 as JavaScript's URIError does.
     */
    private function decodeUrlString(string $value, string $functionName): string
    {
        $malformed = new EvaluationException(
            sprintf('Error D3140: Malformed URL passed to $%s(): "%s"', $functionName, $value),
            'D3140'
        );

        if (preg_match('/%(?![0-9A-Fa-f]{2})/', $value) === 1) {
            throw $malformed;
        }

        $keep = $functionName === 'decodeUrl' ? ';/?:@&=+$,#' : '';

        return (string) preg_replace_callback(
            '/(?:%[0-9A-Fa-f]{2})+/',
            static function (array $run) use ($malformed, $keep): string {
                if (! mb_check_encoding(rawurldecode($run[0]), 'UTF-8')) {
                    throw $malformed;
                }

                return (string) preg_replace_callback(
                    '/%[0-9A-Fa-f]{2}/',
                    static function (array $escape) use ($keep): string {
                        $character = chr((int) hexdec(substr($escape[0], 1)));

                        return $keep !== '' && str_contains($keep, $character) ? $escape[0] : $character;
                    },
                    $run[0]
                );
            },
            $value
        );
    }
}
