# ADR-001 — Dependencies: Interfaces and the Exception Bases Only

**Status:** Accepted (2025-11-16, as "zero external dependencies"; amended 2026-10-01 and 2026-11-27)
**Date:** 2026-11-27

## Context

kariricode/async-primitives sits at the bottom of the async stack:
kariricode/eventloop, kariricode/async and kariricode/queue require it
(ADR-003). Whatever it requires, every one of them inherits, and a
dependency on a package above it would close a cycle.

The 2025 decision was to require nothing. Two things changed that. Every
exception must implement one kariricode/contract family and carry a code
from the ecosystem registry (KaririCode Spec V4.3.3 §8.4), and "now" must
come from an injected PSR-20 clock (§19.2, ADR-006). kariricode/contract
also declares the `RetryPolicy` port this package implements (ADR-004).

## Decision

The runtime requirements are, and stay:

| Package | Why | Brings code |
|---|---|---|
| `php` ^8.4 | property hooks, asymmetric visibility | — |
| `kariricode/contract` ^2.11 | exception families, `Resilience\RetryPolicy` and `CallNotPermittedException` | interfaces only |
| `kariricode/exception` ^2.0.2 | the exception bases and `ErrorCode` the classes extend (ADR-007); 2.0.2 lists block AP | a leaf package that requires only kariricode/contract |
| `psr/clock` ^1.0 | `ClockInterface` (ADR-006) | interface only |

`ext-pcntl` is suggested, not required: without it timeouts are reported
after the fact instead of interrupting (ADR-009) and no signal is caught.

No other component, framework or library is required; logging is the
caller's (the package returns exceptions and records metrics in its own
collector).

## Consequences

- Retry, pools, timeouts, metrics and signal handling are written here, about
  3 kLoC, instead of pulled from libraries.
- The packages above inherit three small dependencies, none of which can
  reach back up the stack.
- A new requirement needs an amendment of this ADR; the conformance suite
  pins the list.

## Alternatives Considered

- **Zero dependencies (the 2025 decision).** Rejected in 2026: the exception
  families and the retry port live in kariricode/contract, and redeclaring
  them here would split the ecosystem's vocabulary.
- **Own exception base classes instead of kariricode/exception.** Rejected:
  the bases, `quote()` and the code table would be duplicated in every
  component; kariricode/exception is a leaf, so it adds no cycle.
- **Require a PSR-3 logger.** Rejected: nothing here needs to log; callers
  log the exceptions they catch.

## References

- KaririCode Spec V4.3.3 principle 16, §8.4, §19.2, §31.
- ADR-003, ADR-004, ADR-006, ADR-007, ADR-009.
- https://www.php-fig.org/psr/psr-20/
