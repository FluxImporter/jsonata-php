<?php

/*
 * The fork's fixes, each checked against jsonata 2.2.2 (the version Flux Importer's EmDash plugin
 * runs). Expected values were read from jsonata-js on Node 22 with TZ=UTC.
 */

use FluxImporter\Vendor\Jsonata\EvaluationException;
use FluxImporter\Vendor\Jsonata\ExpressionService;
use FluxImporter\Vendor\Jsonata\JsNumber;

function fork_evaluate(string $expression, mixed $input = []): mixed
{
    return (new ExpressionService)->evaluate($expression, $input);
}

function fork_error_code(string $expression, mixed $input = []): ?string
{
    try {
        (new ExpressionService)->evaluate($expression, $input);
    } catch (EvaluationException $exception) {
        return $exception->jsonataCode;
    }

    return null;
}

describe('numbers as JavaScript reads and writes them', function () {
    it('writes a number as Number.prototype.toString does', function (int|float $value, string $expected) {
        expect(JsNumber::toString($value))->toBe($expected);
    })->with([
        'zero' => [0, '0'],
        'negative zero' => [-0.0, '0'],
        'integer' => [100, '100'],
        'integral float' => [4.0, '4'],
        'fraction' => [2.5, '2.5'],
        'shortest round trip' => [0.1 + 0.2, '0.30000000000000004'],
        'fixed below 1e21' => [123456789012345680000.0, '123456789012345680000'],
        'exponent from 1e21' => [1e21, '1e+21'],
        'large exponent' => [1.5e300, '1.5e+300'],
        'fixed from 1e-6' => [1e-6, '0.000001'],
        'exponent below 1e-6' => [1e-7, '1e-7'],
        'negative exponent with digits' => [-1.5e-10, '-1.5e-10'],
        'smallest subnormal' => [5e-324, '5e-324'],
        'largest double' => [1.7976931348623157e308, '1.7976931348623157e+308'],
        'infinity' => [INF, 'Infinity'],
        'negative infinity' => [-INF, '-Infinity'],
        'not a number' => [NAN, 'NaN'],
    ]);

    it('reads integer literals above 2^53 as doubles', function (string $expression, string $expected) {
        expect(fork_evaluate($expression))->toBe($expected);
    })->with([
        ['$string(123456789012345678)', '123456789012345680'],
        ['$string(100000000000000000000)', '100000000000000000000'],
        ['$string(1000000000000000000000)', '1e+21'],
        ['$string(9007199254740993)', '9007199254740992'],
        ['$string(123456789012345680000)', '123456789012345680000'],
    ]);

    it('keeps integers up to 2^53 exact', function () {
        expect(fork_evaluate('9007199254740991'))->toBe(9007199254740991);
        expect(fork_evaluate('$string(9007199254740991)'))->toBe('9007199254740991');
    });

    it('rounds arithmetic above 2^53 as a double would', function () {
        expect(fork_evaluate('9007199254740992 + 1'))->toBe(9007199254740992.0);
        expect(fork_evaluate("\$number('9007199254740993')"))->toBe(9007199254740992.0);
    });

    it('rounds only non-integers to 15 digits in $string', function (string $expression, string $expected) {
        expect(fork_evaluate($expression))->toBe($expected);
    })->with([
        ['$string(1/3)', '0.333333333333333'],
        ['$string(0.1 + 0.2)', '0.3'],
        ['$string(1e-7)', '1e-7'],
        ['$string(1.5e300)', '1.5e+300'],
        ['$string(123.456e5)', '12345600'],
        ["'n' & 1e21", 'n1e+21'],
        [
            "\$string({'a': 1/3, 'b': 1e21, 'c': 123456789012345678})",
            '{"a":0.333333333333333,"b":1e+21,"c":123456789012345680}',
        ],
    ]);

    it('keeps $floor and $ceil of a large number a double', function () {
        expect(fork_evaluate('$floor(1e21)'))->toBe(1e21);
        expect(fork_evaluate('$ceil(-1e21)'))->toBe(-1e21);
        expect(fork_evaluate('$floor(2.5)'))->toBe(2);
    });

    it('gives Infinity for division by zero, which $string refuses', function () {
        expect(fork_evaluate('1 / 0'))->toBe(INF);
        expect(fork_error_code('$string(1 / 0)'))->toBe('D3001');
    });

    it('casts only JSON-style number text in $number', function (string $text) {
        expect(fork_error_code("\$number('$text')"))->toBe('D3030');
    })->with(['-.5', '.5', '5.', '+5', ' 5', '1e400']);

    it('still casts valid number text in $number', function () {
        expect(fork_evaluate("\$number('1e3')"))->toEqual(1000);
        expect(fork_evaluate("\$number('-4.5')"))->toBe(-4.5);
        expect(fork_evaluate("\$number('0x1F')"))->toBe(31);
    });
});

describe('empty objects', function () {
    it('keeps an empty object constructor an object', function (string $expression) {
        expect(fork_evaluate($expression))->toEqual(new stdClass);
    })->with(['{}', "{'a': nope}"]);

    it('keeps an empty object inside an array', function () {
        expect(fork_evaluate('[{}]'))->toEqual([new stdClass]);
    });

    it('treats an empty object as an object', function (string $expression, mixed $expected) {
        expect(fork_evaluate($expression, ['e' => new stdClass, 'l' => []]))->toBe($expected);
    })->with([
        ['$type({})', 'object'],
        ['$type(e)', 'object'],
        ['$type(l)', 'array'],
        ['$string({})', '{}'],
        ['$string(e)', '{}'],
        ['$string({"a": e})', '{"a":{}}'],
        ['$count({})', 1],
        ['$exists(e)', true],
        ['$boolean(e)', false],
        ['{} = {}', true],
        ['e = {}', true],
    ]);

    it('reads nothing from an empty object', function () {
        expect(fork_evaluate('e.a', ['e' => new stdClass]))->toBeNull();
        expect(fork_evaluate('$keys(e)', ['e' => new stdClass]))->toBeNull();
        expect(fork_evaluate("\$lookup(e, 'a')", ['e' => new stdClass]))->toBeNull();
    });

    it('returns an input empty object as it was', function () {
        expect(fork_evaluate('e', ['e' => new stdClass]))->toEqual(new stdClass);
        expect(fork_evaluate('x', ['x' => ['e' => new stdClass]]))->toEqual(['e' => new stdClass]);
    });
});

describe('comparisons with a missing side', function () {
    it('gives no result when a side is missing', function (string $expression) {
        $service = new ExpressionService;
        $missing = new stdClass;

        expect($service->evaluateParsed($service->parse($expression), [], [], null, $missing))->toBe($missing);
    })->with(['nope < 1', '1 < nope', "nope < 'a'", 'nope <= 1', 'nope > 1', 'nope >= 1']);

    it('still refuses a side that is neither number nor string', function () {
        expect(fork_error_code('true < nope'))->toBe('T2010');
        expect(fork_error_code('nope > {}'))->toBe('T2010');
    });
});

describe('$toMillis as V8 parses ISO 8601', function () {
    it('parses what jsonata-js parses', function (string $text, int $expected) {
        expect(fork_evaluate("\$toMillis('$text')"))->toBe($expected);
    })->with([
        ['2024', 1704067200000],
        ['2024-03', 1709251200000],
        ['2024-02-30', 1709251200000],
        ['2024-02-31', 1709337600000],
        ['2024-04-31', 1714521600000],
        ['2024-01-01T24:00:00Z', 1704153600000],
        ['2024-01-01T10:00:00', 1704103200000],
        ['2024-01-01T10:00:00.5', 1704103200500],
        ['2024-01-01T10:00:00.123456789Z', 1704103200123],
        ['2024-01-01T10:00:00+0530', 1704083400000],
        ['2024-01-01T10:00:00+05:30', 1704083400000],
        ['2024-02-29T10:00:00-0000', 1709200800000],
        ['2024-01-01Z', 1704067200000],
        ['2024Z', 1704067200000],
        ['2024T10:00:00Z', 1704103200000],
        ['1969-12-31T23:59:59.999Z', -1],
        ['0000-01-01', -62167219200000],
    ]);

    it('gives NaN for values that match the pattern but are not dates', function (string $text) {
        expect(fork_evaluate("\$toMillis('$text')"))->toBeNan();
    })->with([
        '2024-02-32', '2024-13-01', '2024-00-01', '2024-01-00', '2024-01-01T24:30:00Z',
        '2024-01-01T29:00:00Z', '2024-01-01T10:00:00+25:00', '2024-01-01+02:00', '2024-01-01.5',
    ]);

    it('refuses text that is not ISO 8601', function (string $text) {
        expect(fork_error_code("\$toMillis('$text')"))->toBe('D3110');
    })->with(['', 'soon', '2024-01-01T10:00', '2024-01-01 10:00:00', ' 2024-01-01 ', '20240229T123045Z']);
});

describe('URL functions as JavaScript encodes and decodes', function () {
    it('leaves the characters encodeURIComponent leaves', function () {
        expect(fork_evaluate("\$encodeUrlComponent(\"it's (a)*!~\")"))->toBe("it's%20(a)*!~");
    });

    it('encodes brackets in encodeUrl', function () {
        expect(fork_evaluate("\$encodeUrl('a[0]')"))->toBe('a%5B0%5D');
    });

    it('refuses a lone surrogate', function () {
        expect(fork_error_code("\$encodeUrlComponent('\\ud800')"))->toBe('D3140');
        expect(fork_error_code("\$encodeUrl('\\udc00')"))->toBe('D3140');
    });

    it('refuses malformed escapes', function (string $text) {
        expect(fork_error_code("\$decodeUrlComponent('$text')"))->toBe('D3140');
        expect(fork_error_code("\$decodeUrl('$text')"))->toBe('D3140');
    })->with(['%zz', '%', 'a%2', '%E2%82', '%C3%28']);

    it('keeps reserved escapes in decodeUrl', function () {
        expect(fork_evaluate("\$decodeUrl('%2F%20%3F%23')"))->toBe('%2F %3F%23');
        expect(fork_evaluate("\$decodeUrlComponent('%2F%20%3F%23')"))->toBe('/ ?#');
    });
});

describe('ranges', function () {
    it('allows a range only in an array constructor', function () {
        expect(fork_error_code('a..b'))->toBe('S0201');
        expect(fork_error_code('items[0..1].tag'))->toBe('S0202');
    });

    it('still builds ranges in array constructors', function () {
        expect(fork_evaluate('[1..3]'))->toBe([1, 2, 3]);
        expect(fork_evaluate('[0, 2..4]'))->toBe([0, 2, 3, 4]);
        expect(fork_evaluate('[1+1..3]'))->toBe([2, 3]);
        expect(fork_evaluate('$count([1..5])'))->toBe(5);
    });
});

describe('function calls in a path step', function () {
    it('passes the context only to a parameter that takes it', function () {
        expect(fork_error_code('[1,2,3].$count()'))->toBe('T0410');
        expect(fork_error_code('[[1,2],[3]].$sum()'))->toBe('T0410');
        expect(fork_evaluate('["a","b"].$uppercase()'))->toBe(['A', 'B']);
        expect(fork_evaluate('["a","b"].$pad(3)'))->toBe(['a  ', 'b  ']);
        expect(fork_evaluate('($f := function($x){ $x * 2 }; [1,2].$f())'))->toBeNull();
    });
});

describe('no result where jsonata-js gives none', function () {
    it('gives no result rather than null', function (string $expression) {
        $service = new ExpressionService;
        $missing = new stdClass;

        expect($service->evaluateParsed($service->parse($expression), ['s' => 'a'], [], null, $missing))->toBe($missing);
    })->with([
        '$type(nope)', "\$keys('a')", '$keys({})', '$reduce([], function($a, $v) { $a + $v })',
        '$max([])', '$min([])', '$average([])',
    ]);

    it('keeps a given initial value for $reduce of nothing', function () {
        expect(fork_evaluate('$reduce([], function($a, $v) { $a + $v }, 5)'))->toBe(5);
    });

    it('reports a path that ends early as the end of the expression', function () {
        expect(fork_error_code('a.'))->toBe('S0207');
    });
});
