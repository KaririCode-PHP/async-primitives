# ADR-004: Contract Retry Policy

## Status: Accepted
## Date: 2026-10-01

## Context

`kariricode/contract` declares `Resilience\RetryPolicy`: two questions asked
with the error — `shouldRetry(Throwable $error, int $attempt)` and
`delayMilliseconds(Throwable $error, int $attempt)` — where `$attempt`
counts the calls already made, all failed. The policy decides; the caller
counts and waits. The contract's ADR-004 (amendment 2.10.1) assigns the
default implementation to this package, "an adapter that classifies the
error and takes the delay from a BackoffStrategy", instead of a new
`kariricode/retry`, and asks for a Spec V4.3.3 pass on this package's
interfaces first (parameterless getters such as `getMaxDelay()`).

## Decision

- `BackoffStrategy::getMaxDelay()` and `getBaseDelay()` become the interface
  properties `$maxDelayMs` and `$baseDelayMs` (Spec V4.3.3: property hooks or
  public readonly instead of getters).
- `Retry\BackoffRetryPolicy` implements the port over a
  `RetryConfiguration`: retry while fewer than `maxAttempts` calls were made
  and the error is retriable (by default `RetryConfiguration::isTransient()`:
  a `Runtime` failure or one outside the contract); wait the backoff's delay,
  or a breaker rejection's `retryAfterSeconds` when that is longer.
  `BackoffRetryPolicy::default()` is three attempts with exponential backoff
  and full jitter (Brooker, 2015).
- `RetryExecutor::run(callable, RetryPolicy)` is the decorator for any
  implementation of the port; `RetryExecutor::execute()` builds a
  `BackoffRetryPolicy` and delegates to it, so one loop serves both.

## Consequences

- DataFlow, Observability and the Queue can share one retry policy and stop
  keeping their own loops.
- Stateless as the contract requires, provided the backoff is: decorrelated
  jitter remembers the previous delay, so each retry sequence needs its own
  policy in that mode.
- `run()` waits with `usleep()`, blocking the process; inside an event loop
  use `PromiseRetry` or a timer instead.
- Breaking for implementers of `BackoffStrategy` (getters became properties);
  4.1.0 is unreleased.

## References
- kariricode/contract ADR-004 and its amendment 2.10.1; `Resilience\RetryPolicy`.
- Brooker, M. (2015). "Exponential Backoff And Jitter". AWS Architecture Blog.
- KaririCode Spec V4.3.3 §8.4.
