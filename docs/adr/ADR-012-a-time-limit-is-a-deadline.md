# ADR-012 — A Time Limit Is a DeadlineExceeded

**Status:** Accepted
**Date:** 2026-12-12

## Context

[KaririCode Specification ADR-001](https://github.com/KaririCode-PHP/specification/blob/main/adr/ADR-001-protocol-agnostic-error-model.md)
classifies a failure once and lets each protocol encode it. Its matrix has
a DeadlineExceeded category, a subfamily of Runtime, for a timeout: HTTP
504, gRPC DEADLINE_EXCEEDED, CLI 75, and a queue that retries with
backoff. kariricode/contract 2.14 declares the `DeadlineExceeded` family.

`TimeoutException` (ADR-009) was a plain Runtime failure. An edge read it
as "the service is unavailable": HTTP 503 and gRPC UNAVAILABLE. The caller
learns more from "the operation did not finish in time", which is what the
exception says.

## Decision

- `TimeoutException` implements `DeadlineExceeded` and keeps the Runtime
  base of kariricode/exception. `Category::of()` reads DeadlineExceeded
  before Runtime, so an edge encodes it as a deadline, and every catch of
  `Runtime` or of that base still catches it: the release adds a family and
  removes nothing.
- Both factories take the family: `exceeded()` (1200) for an interrupted
  operation and `completedLate()` (1201) for one that finished past its
  limit. gRPC returns DEADLINE_EXCEEDED for a state-changing operation even
  when it completed, which is the case of 1201.
- Codes, messages and properties do not change.

## Consequences

- An HTTP edge answers 504 with the generic text of a deadline, a gRPC edge
  DEADLINE_EXCEEDED, a console with sysexits 75.
- Retries do not change: ADR-011 retries Runtime and DeadlineExceeded
  alike, so the queue and `PromiseRetry` behave as before. An operation
  that must not run twice still passes its own predicate.
- The next major release may build it on `DeadlineExceededException`, the
  base of the family.

## Alternatives Considered

- **Keep it a Runtime failure.** Rejected: the edge then tells the caller
  the service is unavailable, which is not what happened.
- **Extend `DeadlineExceededException` now.** Rejected: a catch of
  `KaririCode\Exception\RuntimeException`, the base it has today, would stop
  catching it, which a minor release must not do.
- **Only `exceeded()` is a deadline.** Rejected: the caller of
  `completedLate()` also waited past its limit; `operationCompleted` tells
  the two apart.

## References

- KaririCode Specification ADR-001, the DeadlineExceeded row of the matrix.
- gRPC, "Status codes and their use in gRPC" (DEADLINE_EXCEEDED).
- kariricode/contract ADR-011 (the families of 2.14); kariricode/exception
  ADR-005 (`Category`).
- ADR-009 (timeouts), ADR-011 (retry by category).
