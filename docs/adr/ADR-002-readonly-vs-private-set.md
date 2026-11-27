# ADR-002 — readonly Classes, or final Classes with private(set)

**Status:** Accepted
**Date:** 2026-03-01 (reviewed 2026-11-27)

## Context

PHP 8.4 offers two ways to expose state without letting callers change it:
`readonly` properties (or a `readonly` class) and asymmetric visibility
(`public private(set)`). A property hook cannot be declared on a readonly
property, so a type that needs a computed property cannot be a readonly
class (ARFA 1.3 erratum E-002). Counters must change after construction,
which readonly forbids.

## Decision

| Kind of type | Declaration | Here |
|---|---|---|
| Configuration and value objects, no computed property | `final readonly class` | `PoolConfiguration`, `RetryConfiguration`, `TimeoutConfiguration`, `InMemoryMetricsSnapshot`, the stateless backoff strategies |
| Counters with a computed property | `final class` with `public private(set)` and a get hook | `PoolStatistics` (`successRate`) |
| Services that hold collaborators only | `final readonly class` | the retry and timeout executors, the retry policy, the bridge |
| Services with state they own | `final class` with private properties | the pool, the jittered backoff, the latency and throughput windows |

## Consequences

- Every public property is readonly, `private(set)` or a get-only virtual
  property; the conformance suite checks it.
- `PoolStatistics` exposes `record*()` mutators marked `@internal`, because
  only the pool may move its counters.

## Alternatives Considered

- **Getter methods.** Rejected: Spec V4.3.3 §18 forbids zero-argument
  getters; properties with hooks replace them.
- **One mutable class for everything.** Rejected: configuration that can
  change after validation could become invalid again.

## References

- ARFA 1.3 erratum E-002; KaririCode Spec V4.3.3 §18.
- PHP RFCs "Property hooks" and "Asymmetric Visibility v2".
- https://wiki.php.net/rfc/asymmetric-visibility-v2
