# ADR-006: Time and Randomness

## Status: Accepted
## Date: 2026-10-01

## Context

Spec V4.3.3 §19.2 allows test doubles only at non-deterministic boundaries —
clock and randomness among them — and §31 names `Clock` and `RandomBytes`
ports in `kariricode/contract`. The contract review decided against both
ports: PSR-20 already standardises the clock (circuit-breaker and
rate-limiter use it) and PHP 8.2's `Random\Randomizer` takes a pluggable
engine. The packages called `microtime()`, `time()` and `mt_rand()` directly,
so delays, leases and jitter could only be tested by sleeping or by ranges.

## Decision

- "Now" comes from an injected `Psr\Clock\ClockInterface`; `SystemClock` is
  the production implementation.
- Intervals, timeouts and deadlines inside one process use `hrtime()`: they
  must not follow wall-clock adjustments, and nothing outside the process
  observes them.
- Randomness comes from an injected `Random\Randomizer` (secure engine by
  default; tests pass a seeded engine), or `random_bytes()` for identifiers.
- A conformance test keeps `microtime`, `time`, `date`, `mt_rand`, `rand`,
  `lcg_value` and `uniqid` out of the source.

## Consequences

- Backoff jitter is reproducible with a seed; metric windows and snapshots
  follow a clock the test moves.
- `psr/clock` becomes a runtime dependency (interface only).
- Spec §19.2 and §31 need an erratum: the injectable abstractions are PSR-20
  and `Random\Randomizer`, not contract ports.

## References
- PHP-FIG PSR-20 (Clock); PHP RFC "Random Extension Improvement" (8.2).
- KaririCode Spec V4.3.3 §19.2, §31; kariricode/contract review (2.11 planning).
