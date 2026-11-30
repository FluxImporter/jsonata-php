# Changelog

This fork of [jhumanj/jsonata-php](https://github.com/JhumanJ/jsonata-php) follows upstream v0.0.9. Each change is
checked against `jsonata` 2.2.2, which the upstream fixture suite now runs against (it ran against 2.1.0).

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
