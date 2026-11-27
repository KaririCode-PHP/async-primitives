# ADR-006 — Time and Randomness

**Status:** Accepted
**Date:** 2026-10-01 (reviewed 2026-11-27)

## Context

Spec V4.3.3 §19.2 allows test doubles only at non-deterministic boundaries —
clock and randomness among them — and §31 names `Clock` and `RandomBytes`
ports in `kariricode/contract`. The contract review decided against both
ports: PSR-20 already standardises the clock (circuit-breaker and
rate-limiter use it) and PHP 8.2's `Random\Randomizer` takes a pluggable
engine. The package called `microtime()`, `time()` and `mt_rand()` directly,
so delays, windows and jitter could only be tested by sleeping or by ranges.

## Decision

- "Now" comes from an injected `Psr\Clock\ClockInterface`; `SystemClock` is
  the production implementation. `InMemoryMetricsCollector` (snapshot
  stamps), `ThroughputCalculator` (its window) and `GenericPool` (how long a
  resource waited idle) take one.
- Intervals, timeouts and deadlines inside one process use `hrtime()`: they
  must not follow wall-clock adjustments, and nothing outside the process
  observes them (`TimeoutExecutor`, the latency `ArfaBridge` records).
- Randomness comes from an injected `Random\Randomizer` (secure engine by
  default; tests pass a seeded engine): `ExponentialBackoff`,
  `JitteredBackoff`.
- A conformance test keeps `microtime`, `time`, `date`, `mt_rand`, `rand`,
  `lcg_value` and `uniqid` out of the source.

## Consequences

- Backoff jitter is reproducible with a seed; metric windows, snapshots and
  idle eviction follow a clock the test moves.
- `psr/clock` is a runtime dependency (interface only, ADR-001).
- Spec §19.2 and §31 need an erratum: the injectable abstractions are PSR-20
  and `Random\Randomizer`, not contract ports.
- A wall clock that steps back delays expiry in the throughput window and
  the idle check; both document it.

## Alternatives Considered

- **Contract ports `Clock` and `RandomBytes`.** Rejected by the contract
  review: they would duplicate PSR-20 and `Random\Randomizer`.
- **`hrtime()` for idle time and the throughput window.** Rejected: tests
  could only cover them by sleeping.

## References

- PHP-FIG PSR-20 (Clock); PHP RFC "Random Extension Improvement" (8.2).
- KaririCode Spec V4.3.3 §19.2, §31; kariricode/contract review (2.11 planning).
- https://www.php-fig.org/psr/psr-20/
