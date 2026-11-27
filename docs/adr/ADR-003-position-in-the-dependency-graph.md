# ADR-003 — Position in the Dependency Graph: Below the Async Stack

**Status:** Accepted
**Date:** 2025-11-16 (reaffirmed 2026-03-01; reviewed 2026-11-27)

## Context

Retry, pool and timeout code was duplicated across kariricode/async,
kariricode/queue and kariricode/eventloop. A shared package removes the
copies only if it sits below all three; if it imported any of them, the
graph would have a cycle.

## Decision

```
        kariricode/async      kariricode/queue      kariricode/eventloop
                   \                 |                   /
                    └──── kariricode/async-primitives ──┘
                                     |
              kariricode/contract, kariricode/exception, psr/clock
```

- Nothing here imports a package of the async stack; the conformance suite
  limits imports to this package, kariricode/contract, kariricode/exception
  and `Psr\Clock`.
- The runtime contract lives here: `AsyncRuntime` (sleep, one-shot timers,
  capability queries). `RuntimeRegistry` takes runtime adapters as
  constructor arguments and returns the first available one, or
  `NativeRuntime`, which every process has. Adapters for Swoole, RoadRunner
  or Revolt live in packages that may depend on those runtimes.
- The helpers take plain callables, never promise or loop types.

## Consequences

- `PromiseRetry`, `PromiseTimeout` and `PromiseFallback` work on callables
  and block the caller; inside an event loop, the loop's timers are the
  right tool, and kariricode/async builds its promises on top.
- `WorkerRunner` pauses through an `AsyncRuntime`, so a coroutine runtime
  passed to it suspends instead of blocking.

## Alternatives Considered

- **Runtime detection in kariricode/eventloop.** Rejected: queue workers need
  it without a loop.
- **Probing extensions with `extension_loaded()` and a static registry (the
  4.0 design).** Rejected in 4.1: static state leaks between requests on
  persistent runtimes (Spec V4.3.3 §12), and probing couples this package to
  each extension's API.

## References

- KaririCode Spec V4.3.3 §12, §31.
- ADR-001.
- https://www.php.net/manual/en/language.fibers.php
