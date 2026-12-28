# KaririCode Async Primitives

[![CI](https://github.com/KaririCode-PHP/async-primitives/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/async-primitives/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/async-primitives)](https://packagist.org/packages/kariricode/async-primitives)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

Retries with backoff, resource pools, time limits, metrics and graceful worker shutdown, below the event loop.

A program that talks to databases, HTTP services and queues needs the same few
things each time: try a failed call again without flooding the other side, stop
waiting for a slow one, reuse connections, know how long calls take and stop
without losing the work in hand. This library has each of them as a small class
that works alone. Use it to call an unreliable API with retries and a time limit,
to keep a pool of connections inside a worker, to write a command that consumes
jobs until the supervisor asks it to stop, or to report the latency percentiles
of an import.

It needs no framework, no event loop and no running service: everything works in
plain PHP, in PHP-FPM or on the command line. Interrupting a slow call and
catching signals need `ext-pcntl`.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Limits](#limits)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

You wrap an operation, any PHP callable, in the behaviour it needs. Failures are
judged by their kind, so a wrong argument is not tried again and a lost
connection is. Each piece can be used alone, and `ArfaBridge` joins retries, a
time limit and metrics in one call.

| You want to | Use | See |
|---|---|---|
| call an API again after a temporary failure, with growing waits | `RetryExecutor` and a backoff | [Retries](#retries) |
| obey the delay a rate limit or an open circuit asks for | `BackoffRetryPolicy` | [Retries](#retries) |
| try a mirror, then a cache, then a default value | `PromiseFallback` | [Fallbacks](#fallbacks) |
| stop waiting for a slow report | `TimeoutExecutor` | [Time limits](#time-limits) |
| reuse database connections in a long-running process | `GenericPool` | [Resource pools](#resource-pools) |
| know the p95 or p99 of an operation without a metrics server | `InMemoryMetricsCollector` | [Metrics](#metrics) |
| end a worker between two jobs when the supervisor sends SIGTERM | `WorkerRunner` | [Workers and signals](#workers-and-signals) |

**Boundaries.** Calls run one at a time, and waits block the process. For timers and
non-blocking I/O use
[`kariricode/eventloop`](https://github.com/KaririCode-PHP/eventloop); for promises
and concurrent tasks use
[`kariricode/async`](https://github.com/KaririCode-PHP/async); for jobs in Redis or
PostgreSQL use [`kariricode/queue`](https://github.com/KaririCode-PHP/queue). All
three build on this package. To stop calling a service that keeps failing, use
[`kariricode/circuit-breaker`](https://github.com/KaririCode-PHP/circuit-breaker).
The application decides which operations are safe to repeat, and sends the metrics
to a backend if it has one.

## Features

- **Retries.** An attempt budget, a wait between attempts and a rule for which
  failures count. The default rule uses the exception families of
  `kariricode/contract`; you can pass your own. Any `RetryPolicy` of the contract
  can drive the loop. [Retries](#retries)
- **Waits.** Fixed, linear, exponential, or random in three modes (full, equal,
  decorrelated), up to a maximum you set. [Backoff strategies](#backoff-strategies)
- **Fallbacks.** A list of other ways to get the answer, tried in order.
  [Fallbacks](#fallbacks)
- **Time limits.** With `ext-pcntl`, outside a fiber, the call is interrupted.
  Otherwise it runs to its end and is reported as late.
  [Time limits](#time-limits)
- **Resource pools.** A maximum size, a health check before each loan, a reset
  after it, closing of idle resources and statistics. The pool accepts any resource
  that implements a small interface. [Resource pools](#resource-pools)
- **Metrics in memory.** Counters, gauges, latency percentiles and operations per
  second, with an interface for a collector of your own. [Metrics](#metrics)
- **Workers.** A loop with a pause, an iteration limit and a clean stop on SIGTERM
  or SIGINT; several listeners can share one signal.
  [Workers and signals](#workers-and-signals)
- **Runtime detection.** An interface that says whether the process has coroutines,
  signals and timers, and picks the first adapter that is available. The package
  ships the adapter for plain PHP; one for another runtime is yours to write.
  [SPEC-001 §8](docs/spec/SPEC-001-async-primitives.md)
- **One entry point.** Retries, a limit for each attempt and metrics by operation
  name. [One entry point](#one-entry-point)
- **Tests without waiting for chance.** The pool and the metrics take any PSR-20
  clock, and the random waits take a seeded generator.
  [ADR-006](docs/adr/ADR-006-time-and-randomness.md)

## Requirements

- PHP ^8.4
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.14.1
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^3.0
- [psr/clock](https://packagist.org/packages/psr/clock) ^1.0
- `ext-pcntl`, optional: without it a time limit cannot interrupt the code it
  guards, and no signal is caught

## Installation

```bash
composer require kariricode/async-primitives
```

## Usage

### Retries

Save this as `demo.php` beside `composer.json` and run `php demo.php`. It needs no
network: the first attempt fails, the second succeeds, and it prints `order-ready`.

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;

$attempts = 0;
$retry = new RetryExecutor(new FixedBackoff(0));
$result = $retry->execute(static function () use (&$attempts): string {
    if (++$attempts === 1) {
        throw new \RuntimeException('Temporary failure');
    }

    return 'order-ready';
}, maxAttempts: 2);

assert($result === 'order-ready' && $attempts === 2);
echo $result, PHP_EOL;
```

Retry side-effecting operations only if their effects are independently
known or the operation is safely idempotent.

```php
// illustrative — $client is your HTTP client
use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;

$retry = new RetryExecutor(new ExponentialBackoff(baseDelayMs: 100, maxDelayMs: 2_000));

$rates = $retry->execute(static fn (): array => $client->fetchRates(), maxAttempts: 4);
```

Which failures are retried, by the category kariricode/exception gives them
(KaririCode Specification ADR-001, decision 4; ADR-011): `Runtime` and its
subfamilies `Conflict`, `ResourceExhausted` and `DeadlineExceeded`, and any
exception from outside the contract (`PDOException`, a client library's
`RuntimeException`). Never retried: the other contract families
(Validation, NotFound, Unauthenticated, PermissionDenied, Configuration …),
a PSR-11 container exception, engine errors such as `TypeError`, and
`LogicException`. Pass `isRetriable:` to decide yourself.

What the caller receives: a failure that is not retried propagates as it
was thrown, so an HTTP edge still maps its family; a retriable failure that
outlasts the attempts ends in `RetryFailedException` (1000), with the last
failure as `getPrevious()`. With `maxAttempts: 1` nothing is retried, so every
failure propagates as it was thrown. The waits block the process.

`BackoffRetryPolicy` implements `KaririCode\Contract\Resilience\RetryPolicy`,
and `RetryExecutor::run()` drives any implementation of that port. A
failure's own delay stretches the wait, also beyond `maxDelayMs`: a rate limit's
`ResourceExhausted::$retryAfterSeconds` or a circuit breaker's
`CallNotPermittedException::$retryAfterSeconds` (ADR-011).

```php
// illustrative — $client is your HTTP client
use KaririCode\AsyncPrimitives\Core\Retry\BackoffRetryPolicy;
use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;

// 3 attempts, exponential backoff with full jitter
$rates = RetryExecutor::run(static fn (): array => $client->fetchRates(), BackoffRetryPolicy::default());
```

#### Backoff strategies

All delays a strategy returns are whole milliseconds, never above `maxDelayMs`; `$attempt` is
the number of calls that already failed.

| Strategy | Delay |
|---|---|
| `FixedBackoff(250)` | 250 every time |
| `LinearBackoff(200, 2_000)` | 200, 400, 600 … up to 2 000 |
| `ExponentialBackoff(100, 2.0, 30_000, 0.1)` | 100, 200, 400 … up to 30 000, minus up to 10 % jitter |
| `JitteredBackoff(100, 30_000, JitterMode::Full)` | random(0, cap), cap = 100 × 2^(attempt − 1) |
| `JitterMode::Equal` | cap/2 + random(0, cap/2) |
| `JitterMode::Decorrelated` | random(base, previous × 3), restarting at attempt 1 |

Jitter draws from an injectable `Random\Randomizer`; a seeded engine makes it
reproducible in tests.

### Fallbacks

A retry repeats the same call; a fallback tries another way:

```php
use KaririCode\AsyncPrimitives\Core\Promise\PromiseFallback;

$rate = PromiseFallback::withFallbacks(
    static fn (): float => throw new \RuntimeException('primary is down'),
    [static fn (): float => 5.42], // a mirror, a cache or a default
);

assert($rate === 5.42);
```

Any failure moves on to the next one, a programming error included. When all of them
fail, `RetryFailedException` (1001) has the last failure as `getPrevious()`.

### Time limits

```php
// illustrative — $warehouse is your service
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutConfiguration;
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutExecutor;

$timeouts = new TimeoutExecutor(new TimeoutConfiguration(defaultSeconds: 5.0, message: 'warehouse report'));
$report = $timeouts->execute(static fn (): array => $warehouse->buildReport());
```

- With ext-pcntl, outside a fiber, a SIGALRM interrupts the operation:
  `TimeoutException::exceeded()` (1200). The alarm works in whole seconds (a
  0.3 s limit fires after 1 s); the previous handler and any enclosing alarm
  are restored.
- Without pcntl, or inside a fiber, nothing can be interrupted. An operation
  that returns past its limit fails with `TimeoutException::completedLate()`
  (1201): its effects have happened, so do not blindly retry side-effecting
  work on it. `$e->operationCompleted` is `true` only here; `false`, after an
  interruption, does not prove that nothing happened.

`PromiseTimeout::withTimeout($operation, 2.0)` does the same for one call, and
`PromiseRetry::execute($operation, $retry, 2.0)` puts the limit on each attempt.

The default retry rule also retries an operation that went past its limit, so it
runs again. Its effects may have happened in both cases: a long call inside an
extension ends its work before the interruption arrives. For work that must not
repeat, pass a rule that refuses every time limit:

```php
use KaririCode\AsyncPrimitives\Core\Retry\FixedBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Exception\TimeoutException;

$retry = new RetryConfiguration(
    new FixedBackoff(200),
    isRetriable: static fn (\Throwable $e): bool => !$e instanceof TimeoutException
        && RetryConfiguration::isTransient($e),
);

assert($retry->shouldRetry(new \RuntimeException('connection lost')));
assert(!$retry->shouldRetry(TimeoutException::exceeded(limitSeconds: 1.0)));
assert(!$retry->shouldRetry(TimeoutException::completedLate(limitSeconds: 1.0, elapsedSeconds: 1.4)));
```

### Resource pools

```php
// illustrative — Connection and $dsn are your application's
use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;

$pool = new GenericPool(
    static fn (): Connection => Connection::open($dsn), // implements PoolableResource
    new PoolConfiguration(minSize: 2, maxSize: 10, maxIdleTimeSec: 300, warmupOnCreate: true),
);

$connection = $pool->acquire();
try {
    $connection->query('SELECT 1');
} finally {
    $pool->release($connection);
}
```

- `release()` resets the resource at once (rolling back what the borrower
  left open) and closes it when `reset()` fails; a second `release()` of the
  same resource does nothing.
- `acquire()` closes idle resources that waited longer than
  `maxIdleTimeSec` (0 keeps them) or fail the health check, and never waits:
  beyond `maxSize` it throws `PoolExhaustedException` (1100).
- `warmupOnCreate: true` opens `minSize` resources when the pool is built. It is
  off by default, and then `minSize` has no effect.
- `$pool->statistics` counts acquisitions, releases, creations, closes, idle
  evictions, failed health checks and exhaustion.

### Metrics

```php
use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsCollector;

$metrics = new InMemoryMetricsCollector();
$metrics->increment('orders.imported');
$metrics->recordLatency('orders.import', 12.5);

$metrics->snapshot()->counters;            // ['orders.imported' => 1]
$metrics->tracker('orders.import')?->p99(); // 12.5
```

`LatencyTracker` keeps the last 1 024 durations of an operation (nearest-rank
percentiles); `ThroughputCalculator` counts operations per second over a
sliding window, on an injectable PSR-20 clock.

### Workers and signals

```php
// illustrative — $queue is your work queue
use KaririCode\AsyncPrimitives\Core\Process\WorkerRunner;

$runner = new WorkerRunner(sleepMs: 100);
$runner->run(static function (int $iteration) use ($queue): bool {
    $queue->processNext();

    return true; // false stops the loop
});
```

The runner stops between ticks on SIGTERM or SIGINT (`GracefulShutdown`,
ext-pcntl), on `requestShutdown()`, or after `maxIterations`.
`SignalHandler::on($signal, $listener)` lets several listeners share a
signal; it refuses SIGKILL and SIGSTOP with `ProcessSignalException`
(1400).

### One entry point

`ArfaBridge` combines the pieces for resilient I/O: retries, a limit per
attempt and metrics per operation.

```php
// illustrative — $client is your HTTP client
use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryConfiguration;
use KaririCode\AsyncPrimitives\Core\Timeout\TimeoutConfiguration;
use KaririCode\AsyncPrimitives\Integration\ArfaBridge;

$bridge = new ArfaBridge(new RetryConfiguration(new ExponentialBackoff(), maxAttempts: 3), new TimeoutConfiguration(2.0));
$rates = $bridge->execute('rates.fetch', static fn (): array => $client->fetchRates());

$bridge->metrics->snapshot()->counters; // ['rates.fetch.success' => 1]
```

## Limits

- Timeouts interrupt only with ext-pcntl, outside a fiber, and in whole seconds (a 0.3 s limit fires after 1 s). Without pcntl, or inside a fiber, an operation that returns late fails with `completedLate()` (1201) after its effects have happened ([ADR-009](docs/adr/ADR-009-timeouts.md)).
- A time limit, 1200 or 1201, counts as retriable by default, in `RetryExecutor`, `PromiseRetry` and `ArfaBridge` alike: an operation that already took effect runs again, up to the attempt budget. Pass a rule that refuses `TimeoutException` for work that must not repeat ([Time limits](#time-limits), [ADR-012](docs/adr/ADR-012-a-time-limit-is-a-deadline.md)).
- The alarm acts between PHP instructions: a single long call inside an extension ends before the exception is thrown. The failure is then 1200 with `operationCompleted` false, although the call did its work ([ADR-009](docs/adr/ADR-009-timeouts.md)).
- Retry waits block the process for as long as the failure asks with `retryAfterSeconds`, even for hours, unless a signal the process handles arrives: it ends the wait early, and the next attempt starts then. Refuse such a failure with `isRetriable:` and schedule the work for later. Under an event loop, wait on a timer instead ([ADR-004](docs/adr/ADR-004-contract-retry-policy.md)).
- A time limit inside another one replaces the outer alarm while it runs, and leaves the outer one at least a second afterwards: an outer limit of 1 s around an inner limit of 5 s interrupts after 5 s, and many short limited calls in a row can keep the outer limit from interrupting at all. The outer call then ends in `completedLate()` (1201).
- A pool and the in-memory metrics belong to one PHP process: nothing is shared between workers, and under PHP-FPM they last one request.
- A full pool fails at once; `acquire()` never waits for a resource to come back ([ADR-010](docs/adr/ADR-010-pool-lending-rules.md)).
- Without `ext-pcntl`, `WorkerRunner` does not see SIGTERM or SIGINT; it stops through `requestShutdown()`, a `false` result or the iteration limit.

## Errors

Every exception is final, implements one kariricode/contract family and
carries a code from block 1000–1499 (prefix AP) of the ecosystem registry:

| Code | Exception (family) | When |
|---|---|---|
| 1000 | `RetryFailedException` (Runtime) | retriable failures used up the attempts |
| 1001 | `RetryFailedException` (Runtime) | every operation of a fallback chain failed |
| 1100 | `PoolExhaustedException` (Runtime) | the pool is at `maxSize` |
| 1200 | `TimeoutException` (DeadlineExceeded, under Runtime) | interrupted at the limit |
| 1201 | `TimeoutException` (DeadlineExceeded, under Runtime) | finished past the limit, not interrupted |
| 1400 | `ProcessSignalException` (Configuration) | a signal handler could not be installed |
| 1450 | `InvalidConfigurationException` (Configuration) | a configuration value breaks its rule |

Messages start with `[AP_<code>]`, state the rule and never repeat input; what a handler needs is typed data: `$field`, `$minimum`, `$maximum` and `$other` of a configuration value, `$signal`, `$operation` and `$elapsedSeconds` of a time limit, and the attempts, sizes and limits the other failures already carried ([ADR-013](docs/adr/ADR-013-specification-4-8-1.md)).

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | AP 1000–1499 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 42 public types tagged `@api` are covered: within 5.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). A member to be removed is deprecated first, in a minor release, with its replacement named in its `@deprecated` tag, and goes in the next major ([ADR-013](docs/adr/ADR-013-specification-4-8-1.md) lists those of 5.1.0). Message texts, performance and cache or serialized formats are not part of the promise.

From 5.2.0 on, `kariricode/exception` 3.x is required. The exception classes and
codes of this package are the same as with 2.x
([evidence](docs/quality/EXCEPTION-3-COMPATIBILITY.md)).

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(`kcode`), with the configs committed here
([ADR-008](docs/adr/ADR-008-toolchain-through-kcode.md)). Install once the release
that [ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, then run the
commands below.

```bash
composer install
kcode init          # the toolchain pinned in devkit.php, into .kcode/
composer check      # style, PHPStan (max), Psalm (1), complexity, tests, mutation
composer security   # composer audit (runtime and toolchain), secret scan, fail-closed tests
composer perf-cachegrind  # instruction lanes of a pool borrow and of a retried call (needs Valgrind)
```

A pooled connection and a retried call happen for each request an
application serves, so `composer perf-cachegrind` keeps their speed: it
counts the instructions of the lanes in [tools/quality](tools/quality), with
OPcache and with the JIT, and fails when one grows more than 1% over the
baseline committed in `tools/quality/devkit-instructions.json` (KaririCode
Specification 4.11.0 §13.4). Run it with `opcache.file_update_protection=0` in a file
of `PHP_INI_SCAN_DIR`; the reason and the measurements are in
[ADR-013](docs/adr/ADR-013-specification-4-8-1.md).

## Documentation

| Document | Topic |
|---|---|
| [SPEC-001](docs/spec/SPEC-001-async-primitives.md) | architecture and behaviour |
| [ADR-001](docs/adr/ADR-001-dependencies.md) | dependencies |
| [ADR-002](docs/adr/ADR-002-readonly-vs-private-set.md) | readonly classes and `private(set)` |
| [ADR-003](docs/adr/ADR-003-position-in-the-dependency-graph.md) | position below the async stack, runtimes |
| [ADR-004](docs/adr/ADR-004-contract-retry-policy.md) | the contract's retry policy, what the retry loop returns |
| [ADR-005](docs/adr/ADR-005-package-name.md) | package name |
| [ADR-006](docs/adr/ADR-006-time-and-randomness.md) | time and randomness |
| [ADR-007](docs/adr/ADR-007-exceptions-and-the-ap-code-block.md) | exceptions, codes 1000–1499 |
| [ADR-008](docs/adr/ADR-008-toolchain-through-kcode.md) | quality gates |
| [ADR-009](docs/adr/ADR-009-timeouts.md) | time limits |
| [ADR-010](docs/adr/ADR-010-pool-lending-rules.md) | pool lending rules |
| [ADR-011](docs/adr/ADR-011-retry-by-category.md) | retry by category |
| [ADR-012](docs/adr/ADR-012-a-time-limit-is-a-deadline.md) | a time limit is a DeadlineExceeded |
| [ADR-013](docs/adr/ADR-013-specification-4-8-1.md) | Specification 4.8.1: one rule per named constructor, typed data, instruction lanes |
| [ADR-014](docs/adr/ADR-014-inherited-constructors-stay-public.md) | the constructors two exceptions inherited stay public until 6.0.0 |
| [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md) | the gates of Specification 4.11.0, measured |
| [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md) | the gates of Specification 4.8.1, measured |
| [QD-V460-COMPLIANCE](docs/quality/QD-V460-COMPLIANCE.md) | the gates of Specification 4.6.0, measured |
| [Quality report](docs/quality/QD-V433-COMPLIANCE.md) | Spec V4.3.3 gates and deviations |
| [Exception 3 compatibility](docs/quality/EXCEPTION-3-COMPATIBILITY.md) | Historical: the checks with `kariricode/exception` 2.x and 3.x, before 5.2.0 required 3.x |
| [Security policy](SECURITY.md) | reporting, threat model |

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/async-primitives/issues); pull
requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
