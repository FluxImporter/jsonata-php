<?php

/*
 * jsonata-js filters a value that isn't an array as a one-item sequence, so `[0]`, `[-1]` and a
 * selector list such as `[[0..9]]` keep it, and `[1]` gives no result. Expected values read from
 * jsonata-js 2.2.2 on Node 22.
 */

use FluxImporter\Vendor\Jsonata\ExpressionService;

function single_value_outcome(string $expression, mixed $input = null): array
{
    $service = new ExpressionService;
    $undefined = new stdClass;
    $input ??= [
        's' => 'abc',
        'n' => 5,
        'o' => ['k' => 1],
        'x' => null,
        'one' => ['x'],
        'a' => ['b' => 'x'],
        'many' => ['b' => ['x', 'y', 'z']],
    ];

    $value = $service->evaluateParsed($service->parse($expression), $input, [], null, $undefined);

    return $value === $undefined ? ['undefined' => true] : ['value' => $value];
}

describe('subscripts on a single value', function () {
    it('keep the value for a range that starts at 0', function (string $expression, mixed $expected) {
        expect(single_value_outcome($expression))->toBe(['value' => $expected]);
    })->with([
        ['s[[0..9]]', 'abc'],
        ['s[[0..0]]', 'abc'],
        ['n[[0..9]]', 5],
        ['n[[0..0]]', 5],
        ['o[[0..9]]', ['k' => 1]],
        ['o[[0..0]]', ['k' => 1]],
        ['x[[0..9]]', null],
        ['"abc"[[0..9]]', 'abc'],
        ['"abc"[[0..0]]', 'abc'],
        ['5[[0..9]]', 5],
        ['{"k": 1}[[0..9]]', ['k' => 1]],
    ]);

    it('keep an empty object', function () {
        expect(single_value_outcome('{}[[0..9]]'))->toEqual(['value' => new stdClass]);
        expect(single_value_outcome('e[[0..0]]', ['e' => new stdClass]))->toEqual(['value' => new stdClass]);
    });

    it('keep the value for index 0 and -1', function (string $expression, mixed $expected) {
        expect(single_value_outcome($expression))->toBe(['value' => $expected]);
    })->with([
        ['s[0]', 'abc'],
        ['s[-1]', 'abc'],
        ['n[0]', 5],
        ['n[-1]', 5],
        ['o[0]', ['k' => 1]],
        ['o[-1]', ['k' => 1]],
        ['x[0]', null],
        ['"abc"[0]', 'abc'],
        ['"abc"[-1]', 'abc'],
    ]);

    it('give no result for an index or range past the value', function (string $expression) {
        expect(single_value_outcome($expression))->toBe(['undefined' => true]);
    })->with([
        's[1]',
        'n[1]',
        'o[1]',
        '"abc"[1]',
        's[[1..2]]',
        'n[[1..2]]',
        'o[[1..2]]',
    ]);

    it('filter the value by a predicate', function (string $expression, mixed $expected) {
        expect(single_value_outcome($expression))->toBe(['value' => $expected]);
    })->with([
        ['"abc"[true]', 'abc'],
        ['s[true]', 'abc'],
        ['n[$ > 3]', 5],
        ['o[k = 1]', ['k' => 1]],
        ['x[true]', null],
        ['"abc"["x"]', 'abc'],
    ]);

    it('give no result when the predicate is false', function (string $expression) {
        expect(single_value_outcome($expression))->toBe(['undefined' => true]);
    })->with(['"abc"[false]', 's[false]', 'n[$ > 9]', 'o[k = 2]', '"abc"[""]']);
});

describe('subscripts on a one-item array', function () {
    it('select its item as they would a single value', function (string $expression, mixed $expected) {
        expect(single_value_outcome($expression))->toBe(['value' => $expected]);
    })->with([
        ['one[[0..9]]', 'x'],
        ['one[[0..0]]', 'x'],
        ['one[0]', 'x'],
        ['one[-1]', 'x'],
        ['one[true]', 'x'],
        ['["x"][[0..9]]', 'x'],
        ['["x"][[0..0]]', 'x'],
        ['["x"][0]', 'x'],
        ['["x"][-1]', 'x'],
    ]);

    it('give no result past its item', function (string $expression) {
        expect(single_value_outcome($expression))->toBe(['undefined' => true]);
    })->with(['one[1]', '["x"][1]']);
});

describe('subscripts on a path', function () {
    it('treat a path that yields one value as a one-item sequence', function (string $expression, mixed $expected) {
        expect(single_value_outcome($expression))->toBe(['value' => $expected]);
    })->with([
        ['a.b[[0..1]]', 'x'],
        ['a.b[[0..9]]', 'x'],
        ['a.b[0]', 'x'],
        ['a.b[-1]', 'x'],
        ['a.b[true]', 'x'],
        ['[a.b[[0..9]]]', ['x']],
    ]);

    it('give no result past the one value', function (string $expression) {
        expect(single_value_outcome($expression))->toBe(['undefined' => true]);
    })->with(['a.b[1]', 'a.b[[1..2]]']);

    it('still select from a path that yields several values', function (string $expression, mixed $expected) {
        expect(single_value_outcome($expression))->toBe(['value' => $expected]);
    })->with([
        ['many.b[[0..1]]', ['x', 'y']],
        ['many.b[[0..9]]', ['x', 'y', 'z']],
        ['many.b[[1..2]]', ['y', 'z']],
        ['many.b[0]', 'x'],
        ['many.b[-1]', 'z'],
        ['many.b[1]', 'y'],
        ['many.b[true]', ['x', 'y', 'z']],
    ]);

    it('keep a lone additional image link as a gallery of one', function () {
        $expression = "[item.'g:additional_image_link'[[0..9]]]";

        expect(single_value_outcome($expression, ['item' => ['g:additional_image_link' => 'https://example.com/1.jpg']]))
            ->toBe(['value' => ['https://example.com/1.jpg']]);
        expect(single_value_outcome($expression, ['item' => ['g:additional_image_link' => [
            'https://example.com/1.jpg',
            'https://example.com/2.jpg',
        ]]]))->toBe(['value' => ['https://example.com/1.jpg', 'https://example.com/2.jpg']]);
    });
});
