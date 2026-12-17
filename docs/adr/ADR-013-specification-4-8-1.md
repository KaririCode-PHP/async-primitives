# ADR-013 — Specification 4.8.1: One Rule per Named Constructor, Typed Data, Instruction Lanes

**Status:** Accepted
**Date:** 2026-12-17

## Context

KaririCode Specification 4.8.1 asks each named constructor of a failure to
state one rule in a fixed text and to take no part of it from its caller;
what a handler needs is typed data (§8.4, E-073, E-047). It asks each inline
override to be fixed at its source or to name the tool limitation it works
around (E-077), each name that asks a question to return `bool` (§18,
E-089), each component on the request path to declare instruction lanes
(§13.4, E-078), and each test to carry `#[Test]` and no `test` prefix
(§19.8, E-091).

5.0.0 broke these in five places:

- `InvalidConfigurationException::invalidValue($field, $rule)` took the
  text of the rule from 20 call sites.
- `ProcessSignalException::registrationFailed($signal, $reason)` took the
  reason's text from its caller.
- `TimeoutException` wrote the operation name its caller gave into the
  message, and kept the elapsed time of a late completion only there.
- The private properties `RetryConfiguration::$isRetriable` and
  `RetryExecutor::$isRetriable` hold a closure under a name that asks a
  question.
- Five `@psalm-suppress` gave a reason but not the tool limitation, 216
  tests had the `test` prefix, and the pool and the retry executor, which
  an application uses for each request it serves, had no lane.

## Decision

1. **Configuration rules.** `InvalidConfigurationException` has a private
   constructor and six named constructors, each with a fixed text:
   `belowMinimum()`, `notPositive()`, `notFiniteOrBelow()`, `outsideRange()`,
   `belowOther()` and `aboveOther()`. Its data is `$field`, `$minimum`,
   `$maximum` and `$other`. Every throw site uses the constructor of its rule.
2. **Signal reasons.** `ProcessSignalException` has a private constructor and
   one named constructor per reason: `pcntlUnavailable()`, `uncatchable()`,
   `notASignal()` and `refused()`, with the typed `$signal`.
3. **Timeouts.** `exceeded()` and `completedLate()` keep their signatures; the
   operation name becomes `$operation` and the elapsed time `$elapsedSeconds`,
   and the message states the rule and the limit only.
4. **Deprecated until 6.0.0 (§32.3).** `invalidValue()` and
   `registrationFailed()`, which take a text; their `@deprecated` tags name
   the replacements.
5. **Names.** The two private properties become `$retryPredicate`. The
   constructor parameter `isRetriable` stays: a caller passes it by name.
6. **Inline overrides.** The five `@psalm-suppress` stay, each with its
   limitation beside it: Psalm 6 reads a virtual hooked property as one the
   constructor must set (four), and `is_callable()` cannot narrow a signal
   handler to the signature Psalm's stub of `pcntl_signal()` asks for (one).
   Without them Psalm reports `PropertyNotSetInConstructor` and
   `MixedArgumentTypeCoercion`.
7. **What waits for 6.0.0.** `RetryFailedException` (1000, 1001) and
   `TimeoutException` (1200, 1201) carry two codes each until a class for
   each failure; `ExceptionShapeTest` lists them exactly.
8. **Instruction lanes.** `async-pool` borrows and returns a resource 1,000
   times per pass from a pool of at most 10, with the health check on
   acquire; `async-retry` runs 1,000 operations that succeed on their first
   attempt. Both read every result (E-094) and fail when a count differs from
   the expected one. `tools/quality/devkit-instructions.json` holds the
   baseline, instructions per steady pass on PHP 8.4.28:

   | Lane / mode | 5.1.0 (baseline) | 5.0.0, same lanes |
   |---|---|---|
   | async-pool / opcache | 10,995,092 | 10,995,092 |
   | async-pool / jit | 8,348,407 | 8,348,407 |
   | async-retry / opcache | 4,469,096 | 4,469,096 |
   | async-retry / jit | 3,768,423 | 3,768,423 |

   The runs set `opcache.file_update_protection=0` through
   `PHP_INI_SCAN_DIR`: with its default of 2 seconds, Devkit 1.9.0 can count
   about 240,000 more instructions in the first lane of a run.

## Consequences

- No message repeats a caller's value; a handler reads the typed data.
  Messages are not part of the compatibility promise (§32.3).
- A log that read the operation name or the elapsed time from the message
  of a `TimeoutException` reads `$operation` and `$elapsedSeconds`.
- `composer perf-cachegrind` gates the speed of a borrow and of a retried
  call.

## Alternatives Considered

- **Keep `invalidValue()` without deprecating it.** Rejected: its callers
  would keep writing the rules (E-073).
- **One class per failure now.** Rejected: it changes what a `catch` block
  of 5.x receives, so it waits for a major release.
- **Rename the constructor parameter `isRetriable`.** Rejected: a call that
  passes it by name would break in a minor release.

## References

- KaririCode Specification 4.8.1 §8.4, §13.4, §18, §19.8, §32.3; errata
  E-047, E-073, E-077, E-078, E-089, E-091, E-093, E-094.
- ADR-007, ADR-009, ADR-012.
