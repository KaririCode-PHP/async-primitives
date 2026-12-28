# ADR-004 — The Contract's Retry Policy, and What the Retry Loop Returns

**Status:** Accepted (amended 2026-11-27)
**Date:** 2026-10-01

## Context

`kariricode/contract` declares `Resilience\RetryPolicy`: two questions asked
with the error — `shouldRetry(Throwable $error, int $attempt)` and
`delayMilliseconds(Throwable $error, int $attempt)` — where `$attempt`
counts the calls already made, all failed. The policy decides; the caller
counts and waits. The contract's ADR-004 (amendment 2.10.1) assigns the
default implementation to this package, "an adapter that classifies the
error and takes the delay from a BackoffStrategy".

Reviewing the package for publication showed three faults in the loop
around the policy:

- every stop ended in `RetryFailedException`, a Runtime failure, so a
  Validation or Configuration failure that was never retried reached the
  edge as a server error;
- the default classification retried anything outside the contract,
  including `TypeError` and `\LogicException`, which fail the same way on
  every attempt;
- decorrelated jitter carried its last delay into the next, unrelated retry
  sequence.

## Decision

- `BackoffStrategy` exposes `$maxDelayMs` and `$baseDelayMs` as interface
  properties (Spec V4.3.3: no getters).
- `Retry\BackoffRetryPolicy` implements the port over a
  `RetryConfiguration`: retry while fewer than `maxAttempts` calls were made
  and the error is retriable; wait the backoff's delay, or a breaker
  rejection's `retryAfterSeconds` when that is longer.
  `BackoffRetryPolicy::default()` is three attempts with exponential backoff
  and full jitter (Brooker, 2015).
- `RetryConfiguration::isTransient()`, the default classification: a
  contract failure is retried only in the Runtime family (which includes
  `CallNotPermittedException`); outside the contract, an engine `\Error`
  and a `\LogicException` are not retried, any other exception is.
  (Amended in 4.2.0 by ADR-011: the rule reads kariricode/exception's
  `Category`, and the delay honours a `ResourceExhausted` failure's own.)
- `RetryExecutor::run(callable, RetryPolicy)` is the loop for any
  implementation of the port, and `execute()` builds a `BackoffRetryPolicy`
  and delegates to it. When the policy stops, the loop asks it once more
  with `$attempt = 1`: a failure it would not retry even on a fresh budget
  is rethrown as it was thrown; otherwise the budget is spent and the loop
  throws `RetryFailedException` (1000) with that failure as previous. A
  negative delay is treated as 0.
- Every strategy treats an attempt below 1 as 1 and validates its bounds at
  construction (InvalidConfigurationException 1450). Exponential jitter
  takes time off the capped delay instead of adding to it, so the cap holds
  and clients at the cap still spread out. Decorrelated jitter starts each
  sequence from `baseDelayMs` at attempt 1.

## Consequences

- An edge that maps families still answers 422 for a Validation failure
  thrown inside a retried operation; `RetryFailedException` means "a
  transient failure outlasted the budget".
- Policies must be stateless, as the contract requires, for the extra
  `shouldRetry($error, 1)` question to be meaningful; `BackoffRetryPolicy`
  is, unless its backoff is decorrelated jitter shared between concurrent
  sequences.
- `run()` waits with `NativeRuntime::sleep()`, blocking the process; inside an event loop
  use the loop's timers instead.

## Alternatives Considered

- **Always rethrow the last failure, as the contract's example does.**
  Rejected: callers lose the attempt count of a transient failure that
  outlasted the budget.
- **Always wrap.** Rejected: it changes the family of failures that were
  never retried (the 4.1 review behaviour).
- **A third policy method telling "not retriable" from "budget spent".**
  Rejected: the port belongs to kariricode/contract and is already
  implemented elsewhere; asking with attempt 1 needs no new method.

## References

- kariricode/contract ADR-004 and its amendment 2.10.1; `Resilience\RetryPolicy`.
- Brooker, M. (2015). "Exponential Backoff And Jitter". AWS Architecture Blog.
- KaririCode Spec V4.3.3 §8.4.
- https://aws.amazon.com/blogs/architecture/exponential-backoff-and-jitter/
