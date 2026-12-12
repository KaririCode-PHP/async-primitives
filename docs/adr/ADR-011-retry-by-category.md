# ADR-011 — Retry by Category

**Status:** Accepted
**Date:** 2026-12-12

## Context

[KaririCode Specification ADR-001](https://github.com/KaririCode-PHP/specification/blob/main/adr/ADR-001-protocol-agnostic-error-model.md)
classifies a failure once and, in its decision 4, asks service-client, the
queue and the circuit breaker to decide retries by category, not by status
number or class name. The queue and every caller of `RetryExecutor` take
their default from `RetryConfiguration::isTransient()`, so the rule lives
here.

`isTransient()` (ADR-004) read the families of kariricode/contract itself:
a contract failure was retried only in the Runtime family. kariricode/
contract 2.14 adds `Conflict`, `ResourceExhausted` and `DeadlineExceeded`
under Runtime, and kariricode/exception 2.1 adds `Category::of()`, which
also treats a PSR-11 container exception as a ContainerFailure. A
`ResourceExhausted` failure says when to come back (`retryAfterSeconds`),
but `BackoffRetryPolicy` only stretched its delay for a breaker's
`CallNotPermittedException`.

## Decision

- `isTransient()` reads `Category::of()`:

  | Category | Retried |
  |---|---|
  | Runtime, Conflict, ResourceExhausted, DeadlineExceeded | yes |
  | Validation, Protocol, NotFound, Unauthenticated, PermissionDenied, Configuration, ContainerFailure | no |
  | no family | yes, unless an engine `\Error` or a `\LogicException` |

- `BackoffRetryPolicy::delayMilliseconds()` waits at least the failure's own
  delay, as `Failure::of()` reads it: a `ResourceExhausted` failure's
  `retryAfterSeconds` or a breaker rejection's.
- kariricode/exception `^2.1` and kariricode/contract `^2.14.1`.

## Consequences

- A rate-limited call is retried no sooner than the limiter allows, instead
  of after the backoff alone.
- A PSR-11 container exception without a contract family is no longer
  retried: a container that cannot build a service fails the same way on
  the next attempt. Every other answer is the one ADR-004 gave, so the queue
  and the other callers keep their behaviour.
- `Conflict` is retried here, by the operation's own retry. Specification
  ADR-001 reads gRPC's ABORTED as "retry at a higher level"; a caller that
  must read again before retrying passes its own predicate.

## Alternatives Considered

- **Keep reading the families here.** Rejected: the order of the families,
  the PSR-11 rule and the fail-closed choice for a Throwable with two
  families would live in two places.
- **Never retry `Conflict` by default.** Rejected: an optimistic-lock
  conflict inside an operation that reads and writes again on each call
  succeeds on retry, and the queue already retried it as a Runtime failure.

## References

- KaririCode Specification ADR-001, decision 4; kariricode/exception
  ADR-005 (`Category`, `Failure`); kariricode/contract ADR-011.
- gRPC, "Status codes and their use in gRPC" (UNAVAILABLE, ABORTED).
- ADR-004 (the contract's retry policy).
