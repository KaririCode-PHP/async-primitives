# SPEC-001 — kariricode/async-primitives Architecture

**Version:** 5.2.0 · **Spec:** KaririCode V4.11.0 · **ARFA:** 1.3, level 1 · **ASVS:** 5.0, level 1
**Date:** 2026-11-27 (first written 2026-03-01)

## 1. Scope

kariricode/async-primitives holds what the KaririCode async stack shares,
for PHP 8.4 without an event loop: retries with backoff and the
kariricode/contract `RetryPolicy`, resource pools, time limits, in-process
metrics, runtime detection, and the loop and signals of a long-running
worker. kariricode/eventloop, kariricode/async and kariricode/queue depend
on it; it depends on none of them (ADR-003) and only on interfaces and the
exception bases (ADR-001).

## 2. Types

43 types in `src/`, of which `AlarmLimit` is internal:

| Namespace | Types |
|---|---|
| `Contract` | `AsyncRuntime`, `BackoffStrategy`, `HealthChecker`, `MetricsCollector`, `MetricsSnapshot`, `Pool`, `PoolableResource`, `RetryStrategy` |
| `Core\Retry` | `BackoffRetryPolicy`, `ExponentialBackoff`, `FixedBackoff`, `JitterMode`, `JitteredBackoff`, `LinearBackoff`, `RetryConfiguration`, `RetryExecutor` |
| `Core\Pool` | `DefaultHealthChecker`, `GenericPool`, `PoolConfiguration`, `PoolStatistics` |
| `Core\Timeout` | `AlarmLimit`, `TimeoutConfiguration`, `TimeoutExecutor` |
| `Core\Promise` | `PromiseFallback`, `PromiseRetry`, `PromiseTimeout` |
| `Core\Monitor` | `InMemoryMetricsCollector`, `InMemoryMetricsSnapshot`, `LatencyTracker`, `ThroughputCalculator` |
| `Core\EventLoop` | `NativeRuntime`, `RuntimeRegistry` |
| `Core\Process` | `GracefulShutdown`, `SignalHandler`, `WorkerRunner` |
| `Integration` | `ArfaBridge` |
| `Core\Clock` | `SystemClock` |
| `Exception` | `AsyncCode`, `InvalidConfigurationException`, `PoolExhaustedException`, `ProcessSignalException`, `RetryFailedException`, `TimeoutException` |

## 3. Retries

- `RetryExecutor::run(callable, RetryPolicy)` calls the operation; after a
  failure it asks `shouldRetry($error, $attempt)`, where `$attempt` counts
  the calls made, and waits `delayMilliseconds()` (a negative value counts
  as 0) with `NativeRuntime::sleep()`.
- When the policy stops: a failure it would not retry on a fresh budget
  (`shouldRetry($error, 1)` false) is rethrown unchanged; otherwise
  `RetryFailedException::allAttemptsFailed()` (1000) carries `$attempts` and
  the last failure as previous (ADR-004).
- `BackoffRetryPolicy`: `$attempt < maxAttempts` and the configuration's
  predicate; delay from the `BackoffStrategy`, raised to the failure's own
  delay × 1000, held at the integer range, when it has one (`Failure::of()->retryAfterSeconds`: a
  `ResourceExhausted` failure or a `CallNotPermittedException`; ADR-011).
- `RetryConfiguration::isTransient()`, the default predicate, by
  kariricode/exception's `Category` (ADR-011): Runtime, Conflict,
  ResourceExhausted and DeadlineExceeded are retried; the other families,
  PSR-11 container exceptions included, are not; outside the contract, not
  `\Error` and not `\LogicException`.
- `RetryExecutor::execute()` and `PromiseRetry::execute()` run the loop with
  a `BackoffRetryPolicy`; `PromiseRetry` can limit each attempt
  (`PromiseTimeout`).
- `PromiseFallback::withFallbacks()` tries the primary and each fallback in
  order; when all fail, `RetryFailedException::allFallbacksFailed()` (1001).

## 4. Backoff

| Strategy | `calculateDelay($attempt)`, with `n = max(1, $attempt)` |
|---|---|
| `FixedBackoff` | `delayMs` |
| `LinearBackoff` | `min(maxDelay, base × n)`, computed without overflow |
| `ExponentialBackoff` | `d = min(maxDelay, base × multiplier^(n−1))`; `d − random(0, d × jitterFactor)` |
| `JitteredBackoff`, Full | `random(0, cap)`, `cap = min(maxDelay, base × 2^(n−1))` |
| `JitteredBackoff`, Equal | `cap/2 + random(0, cap − cap/2)` |
| `JitteredBackoff`, Decorrelated | `min(maxDelay, random(base, max(base, previous × 3)))`, previous = base at n = 1 |

Jittered delays are then held in `[1, maxDelay]`. Constructors refuse a
negative base, a cap below the base, a multiplier that is not a finite
number ≥ 1 and a jitter factor outside [0, 1] (1450).

## 5. Time limits

`TimeoutExecutor::execute($operation, ?$seconds)` (ADR-009):

1. The limit (per call, else the configuration's) must be finite and above
   0 (1450).
2. With `pcntl_alarm` and `pcntl_async_signals`, outside a fiber: the
   previous SIGALRM handler, async setting and pending alarm are saved; a
   handler that throws `TimeoutException::exceeded()` (1200) is installed;
   `alarm(min(ceil(limit), 2^31 − 1))`. Inside another limit, or an alarm of
   the application that a function handles, the nearer of the two is armed,
   and when the outer one runs out first its handler is called. Cleanup
   ignores SIGALRM, cancels the alarm, restores the handler and the async
   setting, and re-arms an enclosing alarm with the time it has left (at
   least 1 second).
3. Otherwise the operation runs uninterrupted.
4. Either way, if `hrtime()` shows the call took longer than the limit,
   `TimeoutException::completedLate()` (1201), `$operationCompleted = true`.

`PromiseTimeout::withTimeout()` builds a `TimeoutExecutor` for one call.

## 6. Pools

`GenericPool` (ADR-010):

- `acquire()`: dequeue idle resources oldest first; close one idle longer
  than `maxIdleTimeSec` on the PSR-20 clock (0: no limit) or, when
  `healthCheckOnAcquire`, failing the `HealthChecker`; lend the first usable
  one. Otherwise create one while fewer than `maxSize` are open; otherwise
  `PoolExhaustedException` (1100). It never waits. A resource being opened,
  checked, reset or closed counts as open, also while that call suspends a
  fiber. When the checker itself throws, the resource is closed. When the fiber
  is abandoned inside one of those calls, the room is free again once nothing
  refers to the resource.
- `release()`: only for a resource on loan (tracked by `spl_object_id()`);
  `reset()`, then idle with the current time; closed instead when `reset()`
  throws, or when the pool was closed after the resource was opened.
- `destroy()`: only for a resource on loan; closes it.
- `close()`: closes every resource. Close failures are ignored. A warm-up whose
  factory throws closes what it opened and rethrows.
- `PoolStatistics` counts every event; `successRate = 1 − exhaustion /
  acquisitions`.

## 7. Metrics

- `InMemoryMetricsCollector`: counters (summed), gauges (last value), one
  `LatencyTracker` per operation; `snapshot()` copies them with the p95 of
  each tracker and the clock's time.
- `LatencyTracker`: a ring buffer of the last `reservoirSize` durations
  (≥ 1); `percentile($p)` is the nearest rank, `ceil(p/100 × N)`, clamped to
  `[1, N]`.
- `ThroughputCalculator`: a queue of stamps from the clock; stamps older
  than the window are dropped from the front; `opsPerSecond = count /
  windowSeconds`.

## 8. Runtimes and workers

- `RuntimeRegistry(...$candidates)` returns the first available candidate,
  or `NativeRuntime`, and keeps the answer per instance.
- `NativeRuntime`: `sleep()` with `time_nanosleep()`, nothing for 0 or less;
  `delay()` waits, then runs the callback unless a signal handler cancelled
  it during the wait.
- `SignalHandler::on()`: refuses SIGKILL and SIGSTOP and numbers out of the
  platform's range (1400) before PHP would end the process; installs one
  dispatcher per signal and turns on asynchronous signals.
- `GracefulShutdown`: SIGTERM and SIGINT raise a flag;
  `isShutdownRequested()` dispatches pending signals first.
- `WorkerRunner::run($tick)`: tick, record throughput, stop on `false`, the
  iteration limit or a shutdown, otherwise sleep through the runtime.

## 9. Composition

`ArfaBridge::execute($name, $operation, ?$maxAttempts, ?$timeoutSec)` runs
the retry loop with its `BackoffRetryPolicy` (or one with the given
budget), each attempt under the per-call limit, else the configured
`TimeoutConfiguration`, else none; it counts `<name>.success` or
`<name>.failure` and records the latency of the whole call.

## 10. Errors

See ADR-007: `AsyncCode`, block 1000–1499, prefix AP; five final classes in
the Runtime and Configuration families; fixed messages, values through
`quote()`. `TimeoutException` also implements `DeadlineExceeded`, the
subfamily of Runtime for a time limit (ADR-012).

## 11. ARFA 1.3

| Principle | Here |
|---|---|
| P1 Immutability | configurations, snapshots and the stateless strategies are readonly |
| P2 Composition | retry, time limit and fallback compose around any callable |
| P3 Adaptive context | the runtime is detected or injected; time limits degrade from interruption to a late report |
| P4 Protocol agnosticism | no transport or runtime type in the contracts |
| P5 Observability | typed failures with codes; counters, gauges and latency percentiles |
