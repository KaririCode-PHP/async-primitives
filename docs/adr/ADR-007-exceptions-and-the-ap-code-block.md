# ADR-007 — Exceptions and the AP Code Block 1000–1499

**Status:** Accepted
**Date:** 2026-11-27

## Context

The 4.1 review had an abstract `AsyncPrimitivesException` with six
subclasses, codes 1000–1450 written as integers in each factory, and one
code (1200) shared by two different outcomes of a timeout: interrupted, and
finished late. `RuntimeNotDetectedException` (1300) was never thrown:
runtime detection falls back to the native runtime, which every process
has.

KaririCode Spec V4.3.3 §8.4 identifies a failure by its kariricode/contract
family plus a code from the block the ecosystem registry (kariricode/exception,
CODE-BLOCKS.md) gives one package; E-047 forbids repeating input in
messages.

## Decision

- The registry gives kariricode/async-primitives block 1000–1499 under the
  prefix AP; kariricode/exception 2.0.2 lists it, so the constraint is
  `^2.0.2`.
- `AsyncCode` (an `ErrorCode` enum) holds the codes, one per outcome:

  | Code | Case | Class (family) | Thrown by |
  |---|---|---|---|
  | 1000 | `RetryFailed` | `RetryFailedException` (Runtime) | the retry loop, when retriable failures use up the budget (ADR-004) |
  | 1001 | `FallbacksFailed` | `RetryFailedException` (Runtime) | `PromiseFallback`, when every operation failed |
  | 1100 | `PoolExhausted` | `PoolExhaustedException` (Runtime) | `GenericPool::acquire()` at the maximum |
  | 1200 | `TimeoutExceeded` | `TimeoutException` (Runtime) | the SIGALRM handler: the operation was interrupted |
  | 1201 | `CompletedLate` | `TimeoutException` (Runtime) | the late-completion check: it finished, too late |
  | 1400 | `SignalRegistrationFailed` | `ProcessSignalException` (Configuration) | `SignalHandler::on()` |
  | 1450 | `InvalidConfiguration` | `InvalidConfigurationException` (Configuration) | every constructor and limit check that refuses a value |

  1300–1399 stays reserved for runtime detection; `RuntimeNotDetectedException`
  is removed.
- Five final classes on the kariricode/exception bases, built by named
  constructors only; each carries what a caller needs (`$attempts`,
  `$maxSize` and `$activeCount`, `$limitSeconds` and `$operationCompleted`).
- Messages are fixed text. The values in them are numbers, or names the
  application chose (a configuration field, the operation name a timeout
  is configured with), and go through `quote()`, which also escapes control
  characters.

## Consequences

- Handlers branch on `$e->errorCode` (an `AsyncCode`) or the family; an
  interrupted and a late operation have different codes, so a retry decision
  can tell "the effects did not happen" from "they did".
- Codes are stable API: never reused or renumbered; a new one takes the next
  free number in its range.
- The AP row in CODE-BLOCKS.md moves from "claimed" to "released" with this
  release.

## Alternatives Considered

- **Keep an abstract package base exception.** Rejected: the family is what
  edges map, and kariricode/exception already provides the bases; a second
  level of inheritance adds nothing a handler uses.
- **Keep `RuntimeNotDetectedException` for later.** Rejected: an exception no
  code throws is untestable API; the range stays reserved instead.
- **One code for both timeout outcomes.** Rejected: whether the operation's
  effects happened is the most important fact about a timeout.

## References

- KaririCode Spec V4.3.3 §8.4, E-047; kariricode/exception CODE-BLOCKS.md.
- ADR-004, ADR-009.
- https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
