# Changelog

This fork of [jhumanj/jsonata-php](https://github.com/JhumanJ/jsonata-php) follows upstream v0.0.9. Each change is
checked against `jsonata` 2.2.2, which the upstream fixture suite now runs against (it ran against 2.1.0).

## Unreleased

- **A single value is a one-item sequence for a selector list**, as in jsonata-js. `s[[0..9]]` and `s[[0..0]]` give
  `s` when it's a string, number or object, so `a.b[[0..1]]` gives the one value when `a.b` isn't an array; they used
  to give no result. When `x` is `null`, `x[0]` and `x[[0..9]]` give `null` (they gave no result), as `x[true]`
  already did.

## 0.2.2

- **`?:` and `??` are conditions, as jsonata-js parses them** (`a ? a : b` and `$exists(a) ? a : b`). Their right side
  is evaluated only when it's needed (`1 ?: $pad('a', 100000000)` is 1; it used to evaluate the `$pad`), is in a
  lambda's tail position (`$n ?: $f($n)` ends where it used to recurse until D1011), and takes everything after the
  operator, so `a ?: b ?: c` is `a ?: (b ?: c)` and `1 ?: 0 ? 'yes' : 'no'` is 1. They bind as tightly as `=`
  (jsonata-js's binding power 40), so `true and 0 ?: 'x'` is `true and (0 ?: 'x')`, which is true; it used to be
  `(true and 0) ?: 'x'`. The parser no longer produces a `binary` node for either operator.

## 0.2.1

- **Tail calls run in a loop (jsonata-js's trampoline).** A lambda returns a call in its tail position as a `TailCall`
  instead of making it, and the call that applied the lambda makes it in a loop. A tail-recursive loop now takes the
  same PHP stack and memory however long it runs (about 2 MB under hooks that stop it after 100,000 nodes, where 0.2.0
  took up to about 480 MB and ran out of memory at 256M), and only the hooks or the time limit end it. Without hooks,
  the 10,000 tail-call cap still applies.
- **`EvaluationHooks::leave`** sees a `TailCall` as the result of a call in tail position, and of a conditional or block
  that ends in one (jsonata-js's tail-call thunk). It never reaches an evaluation's result.
- **Depth as jsonata-js counts it.** Nodes in tail position count toward the depth limit again (blocks nested in a
  lambda's tail position stop with D1011 where jsonata-js stops), and a block of several expressions, `(a; b)`, is one
  node, for the depth and for the hooks, as in jsonata-js.
- **`$formatBase`** rounds its value and radix half to even, as `$round` does (`$formatBase(255, 16.9)` is `"f0"`).

## 0.2.0

Breaking: built-ins give different results for missing arguments, and `EvaluationHooks::callBuiltin` sees them
differently.

- **Missing arguments as in jsonata-js.** A missing first argument still gives no result, but a missing argument after it
  now counts as left out, where every missing argument used to give no result: `$substring(s, 1, nope)`,
  `$round(n, nope)`, `$pad(s, 5, nope)`, `$split(s, ',', nope)`, `$reduce(a, f, nope)`, `$toMillis(s, nope)` and so on
  now give jsonata-js's results. `$power(2, nope)` is D3061. `$contains`, `$replace` and `$split` give no result for a
  missing pattern, replacement or separator, and `$substringBefore`/`$substringAfter` return the string for a missing
  needle. `$join` and `$boolean` of nothing give no result. `$contains` checks its signature (`<s-(sf):b>`).
- **`$lookup`** gives no result for an absent key (a `null` that is there stays `null`), and keeps `null`s from an array.
- **`$length` and `$substring`** count code points with `mb_strlen`/`mb_substr` (a lone surrogate counts as one) instead
  of building an array of every character, which could take hundreds of megabytes on a long string. `$substring`
  follows jsonata-js for fractional and negative positions (`$substring('abcdef', 1.7, 2.9)` is `"bcd"`).
- **`EvaluationHooks::callBuiltin`** now runs before the missing-argument rule, so it sees every call. A missing argument
  is left out of the array it gets, keys kept (`$pad('a', nope, '-')` gives `[0 => 'a', 2 => '-']`).
- **With hooks, tail calls are counted and not capped.** Nodes in tail position go through the hooks and the time limit
  (not the depth), and the 10,000 tail-call cap applies only to an evaluation without hooks, so the hooks' own
  count decides how long a loop runs.

## 0.1.0

### Packaging

- The namespace is `FluxImporter\Vendor\Jsonata` and the package `fluximporter/jsonata-php`.
- PHP `>=8.1` (upstream `^8.2`). The test suite uses Pest 2 and Symfony Process 6.4, which run on 8.1. CI runs it on
  PHP 8.1 and 8.3.

### Closer to jsonata-js

- **Numbers.** An integer literal or `$number` text above 2^53 is read as a double, and arithmetic beyond 2^53 gives a
  double, as JavaScript does. `$string` and `&` write numbers as jsonata-js does: an integer as
  `Number.prototype.toString` writes it, any other number rounded to 15 significant digits first
  (`$string(123456789012345678)` is `"123456789012345680"`, `$string(1e21)` is `"1e+21"`). `$floor` and `$ceil` of a
  number beyond 2^53 stay doubles. `JsNumber` exposes these rules.
- **Empty objects.** An empty object is an empty `stdClass`, kept distinct from `[]`: `{}`, an object constructor
  whose values are all missing, and an empty grouping give one, and one in the input is read as an object
  (`$type`, `$string`, `=`, `$count`).
- **Comparisons.** `<`, `<=`, `>` and `>=` with a missing side give no result, after checking that both sides are
  comparable.
- **`$toMillis`.** The value must match jsonata-js's ISO 8601 pattern (an empty string fails with D3110), and is then
  read as V8's `Date.parse` reads it: a day up to 31 rolls over (`2024-02-30` is 1 March), `24:00:00` is the next
  midnight, and a matching value that is still not a date gives NaN. A date and time without an offset is UTC.
- **`$number`.** Only JSON-style number text is cast (`'-.5'`, `'5.'` and `'+5'` fail with D3030).
- **URL functions.** `$encodeUrlComponent` and `$encodeUrl` leave the characters `encodeURIComponent` and `encodeURI`
  leave. A lone surrogate (`'\ud800'`) is kept as its WTF-8 bytes, which they refuse with D3140. `$decodeUrlComponent`
  and `$decodeUrl` refuse a malformed escape with D3140, and `$decodeUrl` keeps the escapes of reserved characters.
- **Ranges.** `..` is only an item of an array constructor: `a..b` is S0201 and `items[0..1]` is S0202.
- **Function calls in a path step.** The context fills a missing argument only where a built-in's signature takes it
  (`[1,2,3].$count()` is T0410); a lambda's missing parameters stay missing.
- **Signatures.** Each argument a `+` matches is its own argument (`<n+n:o>` with `(1, 2, 3)`).
- **No result.** `$type` of nothing, `$keys` of a non-object or an empty object, `$reduce` of nothing without an
  initial value, and `$min`, `$max` and `$average` of an empty array give no result instead of `null`.
- **Syntax.** A path that ends early (`a.`) is S0207, unexpected end of expression.

### Limits and hooks

- `ExpressionService::parse()` returns the syntax tree, and `evaluateParsed()` evaluates one with a value of the
  caller's choice for no result (JSONata's undefined).
- `EvaluationOptions` takes jsonata-js 2.2's limits: `timeoutMs` (D1012), `stack` (D1011) and `sequence` (D2015, checked
  before a range is built and on each sequence a node builds). It also takes `EvaluationHooks`: `enter` and `leave` run
  around each node, like jsonata-js's `__evaluate_entry` and `__evaluate_exit`, and `callBuiltin` sees a built-in's
  validated arguments before it runs. A test checks that every upstream fixture gives the same outcome with
  permissive options and no-op hooks as without them.
