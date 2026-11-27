# KaririCode\AsyncPrimitives

> Part of the KaririCode Framework — ARFA 1.3, Spec V4.0 (conformance level 1).

Resilience and runtime utilities with no runtime dependencies: retries with
pluggable backoff, resource pools, metrics collection and process signal
handling. The contracts defined here (`BackoffStrategy`, `MetricsCollector`)
are shared by `kariricode/eventloop`, `kariricode/async` and `kariricode/queue`.

## Why KaririCode\AsyncPrimitives

- **No runtime dependencies** — `require` holds only PHP 8.4.
- **Retries you can tune** — exponential, linear, fixed and jittered backoff
  behind one `BackoffStrategy` contract, plus a predicate that decides which
  failures are worth retrying.
- **Pools with health checks** — `GenericPool` creates resources on demand
  up to a maximum, checks health on acquire and closes idle ones.
- **One metrics contract for the async stack** — counters, gauges and
  latencies through `MetricsCollector`; `InMemoryMetricsCollector` for tests
  and small services.

### When not to use it

It does not do asynchronous I/O (see `kariricode/eventloop`), and it has no
circuit breaker or rate limiter — the framework provides those in
`kariricode/circuit-breaker` and `kariricode/rate-limiter`.

## Installation

```bash
composer require kariricode/async-primitives
```

`ext-pcntl` is needed for signal handling; `psr/log` is optional.

## Quick Start

```php
use KaririCode\AsyncPrimitives\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Retry\RetryExecutor;

$retry = new RetryExecutor(
    new ExponentialBackoff(baseDelayMs: 100, maxDelayMs: 2_000),
    isRetriable: static fn (\Throwable $e): bool => $e instanceof \RuntimeException,
);

$rates = $retry->execute(static fn (): array => $client->fetchRates(), maxAttempts: 4);
```

A failure rejected by the predicate stops the retries at once. Either way
the caller receives `RetryFailedException` (1000), with the last error as
`getPrevious()`.

### Retry policy of kariricode/contract

`BackoffRetryPolicy` implements `KaririCode\Contract\Resilience\RetryPolicy`
(contract ADR-004): an attempt budget, the error's family (only `Runtime`
failures are retried by default) and a `BackoffStrategy` for the wait,
stretched to a circuit breaker's `retryAfterSeconds`. `RetryExecutor::run()`
drives any implementation of that port.

```php
use KaririCode\AsyncPrimitives\Retry\BackoffRetryPolicy;
use KaririCode\AsyncPrimitives\Retry\RetryExecutor;

// 3 attempts, exponential backoff with full jitter
$rates = RetryExecutor::run(static fn (): array => $client->fetchRates(), BackoffRetryPolicy::default());
```

## Time and Randomness

Code that needs "now" takes a PSR-20 `ClockInterface` (`Clock\SystemClock` in
production); intervals and timeouts inside one process use `hrtime()`, which
is monotonic. Jitter draws from an injectable `Random\Randomizer`, so a seeded
engine makes it reproducible:

```php
use KaririCode\AsyncPrimitives\Retry\JitteredBackoff;
use KaririCode\AsyncPrimitives\Retry\JitterMode;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

$backoff = new JitteredBackoff(100, 10_000, JitterMode::Full, new Randomizer(new Xoshiro256StarStar(42)));
```

## Resource Pools

```php
use KaririCode\AsyncPrimitives\Pool\GenericPool;
use KaririCode\AsyncPrimitives\Pool\PoolConfiguration;

$pool = new GenericPool(
    static fn (): Connection => new Connection($dsn), // implements PoolableResource
    new PoolConfiguration(minSize: 2, maxSize: 10),
);

$connection = $pool->acquire();
try {
    // use the connection
} finally {
    $pool->release($connection);
}
```

`PoolableResource` requires `isHealthy()`, `reset()`, `close()` and `id()`.
Acquiring beyond `maxSize` raises `PoolExhaustedException` (1100).

## Metrics

```php
use KaririCode\AsyncPrimitives\Monitor\InMemoryMetricsCollector;

$metrics = new InMemoryMetricsCollector();
$metrics->increment('orders.imported');
$metrics->recordLatency('orders.import', 12.5);
$metrics->snapshot()->counters; // ['orders.imported' => 1]
```

## Timeouts

```php
use KaririCode\AsyncPrimitives\Timeout\TimeoutConfiguration;
use KaririCode\AsyncPrimitives\Timeout\TimeoutExecutor;

$timeout = new TimeoutExecutor(new TimeoutConfiguration(defaultSeconds: 5.0));
$report = $timeout->execute(static fn (): array => $warehouse->buildReport());
```

- With ext-pcntl, outside a fiber, a SIGALRM interrupts the operation and
  `TimeoutException::exceeded()` (1200) is thrown. The alarm resolution is one
  second; the previous signal handler and any outer `execute()` alarm are
  restored.
- Without pcntl, or inside a fiber, the operation cannot be interrupted. If it
  finishes late, `TimeoutException::completedLate()` says so — the work is
  done, so do not blindly retry side-effecting operations on it.
  `$exception->operationCompleted` tells the two cases apart.

## Process Signals

`SignalHandler::on(int $signal, callable $listener)` registers listeners
(ext-pcntl), and `GracefulShutdown` records SIGTERM and SIGINT so a
long-running loop can finish its current unit of work before exiting.

## Error Codes

| Code | Exception | Factories |
|---|---|---|
| 1000 | `RetryFailedException` | `allAttemptsFailed()`, `allFallbacksFailed()` |
| 1100 | `PoolExhaustedException` | `exhausted()` |
| 1200 | `TimeoutException` | `exceeded()`, `completedLate()` |
| 1300 | `RuntimeNotDetectedException` | `noRuntime()` |
| 1400 | `ProcessSignalException` | `registrationFailed()` |
| 1450 | `InvalidConfigurationException` | `invalidValue()` |

Ranges: 1000–1099 retry, 1100–1199 pool, 1200–1299 timeout, 1300–1399
runtime detection, 1400–1499 process and signals.

## Ecosystem Position

```
kariricode/async-primitives  ◄── kariricode/eventloop (suggest: LoopMetricsBridge)
        ▲                ◄── kariricode/async     (require)
        └─────────────────── kariricode/queue     (require)
```

## Architecture

```
src/
├── Clock/        SystemClock
├── Contract/     AsyncRuntime, BackoffStrategy, HealthChecker, MetricsCollector, MetricsSnapshot, Pool, PoolableResource, RetryStrategy
├── EventLoop/    NativeRuntime, RuntimeRegistry
├── Exception/    AsyncPrimitivesException, PoolExhaustedException, ProcessSignalException, RetryFailedException, RuntimeNotDetectedException, TimeoutException
├── Integration/  ArfaBridge
├── Monitor/      InMemoryMetricsCollector, InMemoryMetricsSnapshot, LatencyTracker, ThroughputCalculator
├── Pool/         DefaultHealthChecker, GenericPool, PoolConfiguration, PoolStatistics
├── Process/      GracefulShutdown, SignalHandler, WorkerRunner
├── Promise/      PromiseFallback, PromiseRetry, PromiseTimeout
├── Retry/        BackoffRetryPolicy, ExponentialBackoff, FixedBackoff, JitterMode, JitteredBackoff, LinearBackoff, RetryConfiguration, RetryExecutor
├── Timeout/      TimeoutConfiguration, TimeoutExecutor
```

Design decisions: `docs/adr/`. Specification: `docs/spec/SPEC-001-async-primitives.md`.

## Errors

Every exception implements exactly one family of `kariricode/contract`
(Spec V4.3.3 §8.4): `Runtime` (5), `Configuration` (2); codes stay in 1000–1499. Catch the family to
decide a response or a retry: only `Runtime` failures may succeed when
repeated, and the default retry predicate repeats nothing else.

## Development

Tool configuration lives at the repository root (Spec V4.3.3 §31), and every
quality-gate check is a Composer script (§29.1):

```bash
composer install
composer check       # PER-CS, PHPStan max, Psalm level 1, complexity, tests, conformance
composer infection   # mutation testing, MSI >= 80% (needs pcov or xdebug)
composer security    # composer audit --locked
composer sbom        # CycloneDX 1.5 SBOM from composer.lock
```

- `composer.lock` is committed once `kariricode/contract` 2.11 is published; until then Composer cannot resolve it.
- Psalm runs at level 1 against a baseline of 18 known issues
  (`psalm-baseline.xml`); the gate is met when the baseline is empty.
- Types marked `@internal` are implementation details, outside the SemVer promise.
- CI pins every action to a full commit SHA (`.github/workflows/ci.yml`).

## Metrics

Measured on 2026-09-30 (PHP 8.4.23):

| Item | Value |
|---|---|
| Source | 41 files, 1,985 non-blank lines |
| Tests | 597 tests, 4030 assertions |
| Static analysis | PHPStan level max: 0 errors · Psalm level 1: 18 baseline issues |
| Runtime dependencies | none |
| Error codes | 5 exception types/factories, range 1000–1499 |

## License

MIT
