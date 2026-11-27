# ADR-002: readonly vs final class + private(set)

**Status:** Accepted  
**Date:** 2026-03-01

## Context

ARFA 1.3 Erratum E-002 identified that PHP 8.4 `readonly` classes cannot
use property hooks. Value objects that need computed properties (e.g.,
`PoolStatistics.successRate`) must use `final class` with `private(set)`
instead of `readonly class`.

## Decision

Apply the following type taxonomy:

| Type            | PHP Keyword            | When to Use                        |
|-----------------|------------------------|------------------------------------|
| DPO / Config    | `readonly class`       | Pure data, no computed properties  |
| Entity / Stats  | `final class` + `private(set)` | Mutable counters, computed hooks |
| Value Object    | `readonly class`       | Immutable, no hooks needed         |

## Applied In

- `PoolStatistics`: `final class` with `private(set)` + `successRate` hook.
- `PoolConfiguration`, `RetryConfiguration`, `TimeoutConfiguration`:
  `readonly class` (pure data, no hooks).
- `InMemoryMetricsSnapshot`: `readonly class` (immutable snapshot).
