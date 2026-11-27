# ADR-003: Circular Dependency Prevention

**Status:** Accepted  
**Date:** 2025-11-16 (V3.1), 2026-03-01 (V4.0 reaffirmed)

## Context

Retry, pool, and timeout logic was duplicated across KaririCode\Async,
KaririCode\Queue, and KaririCode\EventLoop. Extracting these into a shared
package eliminates ~14 kLoC of duplication, but the package must sit below
all three in the dependency graph.

## Decision

AsyncPrimitives depends on nothing. All other async-related packages depend on it.

```
AsyncPrimitives (zero deps)
  ↑           ↑           ↑
Async       Queue      EventLoop
```

## Consequences

- AsyncPrimitives cannot use Promise or EventLoop types from KaririCode\Async.
- Promise helpers operate on plain `callable` instead of typed `Promise` objects.
- Runtime detection probes extensions directly via `extension_loaded()`.
