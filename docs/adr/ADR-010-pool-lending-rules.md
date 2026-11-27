# ADR-010 — Pool Lending Rules

**Status:** Accepted
**Date:** 2026-11-27

## Context

Reviewing `GenericPool` for publication found four faults:

- A released resource was reset only when lent again, so whatever its
  borrower left behind — an open transaction and its locks — waited in the
  idle set until the next `acquire()`.
- Releasing a resource twice put it in the idle set twice, and two
  borrowers could then receive the same connection.
- `PoolConfiguration::$maxIdleTimeSec` was validated and documented but
  never enforced.
- Loans were keyed by the resource's `$id`, so two resources with one id
  displaced each other.

## Decision

- `release()` resets the resource at once; a resource whose `reset()` throws
  is closed instead of kept.
- Loans are tracked by object identity (`spl_object_id()`); `release()` and
  `destroy()` of a resource that is not on loan from this pool do nothing,
  which makes a second release harmless and leaves other owners' resources
  alone.
- `acquire()` takes idle resources in the order they were released, and
  closes each one that waited longer than `maxIdleTimeSec` on the injected
  PSR-20 clock (`PoolStatistics::$idleEvictions`) or, when
  `healthCheckOnAcquire` is on, fails the health check; `maxIdleTimeSec: 0`
  keeps idle resources however long they wait, as HikariCP's `idleTimeout`
  0 does.
- `acquire()` never waits: at `maxSize` it throws `PoolExhaustedException`
  (1100). A failure in `close()` is ignored; the resource is discarded
  anyway.

## Consequences

- An idle resource holds no borrower state; a connection closed by the
  server after its idle timeout is not handed out if `maxIdleTimeSec` is set
  below that timeout.
- Eviction happens on `acquire()` only — there is no background thread —
  so an idle pool keeps its stale resources until the next acquisition or
  `close()`.
- `minSize` only sizes the warm-up; eviction may take the pool below it.

## Alternatives Considered

- **A waiting `acquire()` with a timeout.** Rejected here: waiting blocks
  the process outside a loop; kariricode/async can build a waiting pool on
  top of this one.
- **Throwing on a second release.** Rejected: releases usually sit in
  `finally` blocks, where a throw would mask the original failure.
- **Background eviction.** Rejected: there is no loop at this level
  (ADR-003).

## References

- HikariCP configuration (`idleTimeout`, `maxLifetime`); Apache Commons Pool.
- ADR-003, ADR-006, ADR-007.
- https://github.com/brettwooldridge/HikariCP
