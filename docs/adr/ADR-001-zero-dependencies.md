# ADR-001: Zero External Dependencies

**Status:** Accepted, amended 2026-10-01  
**Date:** 2025-11-16 (V3.1), 2026-03-01 (V4.0 reaffirmed)

## Context

AsyncPrimitives sits at the bottom of the dependency graph. KaririCode\Async,
KaririCode\Queue, and KaririCode\EventLoop all depend on it. Any external
dependency here propagates transitively to every consumer.

## Decision

AsyncPrimitives has zero `require` entries in `composer.json` (PHP itself excluded).
PSR-3 logger support is `suggest`-only.

## Consequences

- Retry, pool, timeout, and monitoring must be implemented from scratch.
- No Guzzle, no Monolog, no Symfony component.
- Trade-off accepted: +2 kLoC vs. zero transitive risk.

## Amendment — 2026-10-01

The package now requires two interface-only packages, which Spec V4.3.3
allows (principle 16 exempts PSR contracts; §31 routes every
inter-component dependency through `kariricode/contract`):

- `psr/clock` — "now" comes from an injected PSR-20 clock (ADR-006);
- `kariricode/contract` ^2.11 — the exception families every exception
  implements, and the `RetryPolicy` port this package implements (ADR-004).

Neither brings code; there is still no dependency on another component's
implementation.
