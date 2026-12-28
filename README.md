# KaririCode Async Primitives

[![CI](https://github.com/KaririCode-PHP/async-primitives/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/async-primitives/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/async-primitives)](https://packagist.org/packages/kariricode/async-primitives)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Retries with backoff, resource pools, time limits, metrics and graceful worker shutdown, below the event loop.

There is no event loop here: everything works in plain PHP, in PHP-FPM or a CLI
worker, and [kariricode/eventloop](https://github.com/KaririCode-PHP/eventloop),
[kariricode/async](https://github.com/KaririCode-PHP/async) and
[kariricode/queue](https://github.com/KaririCode-PHP/queue) build on it. Retries
follow kariricode/contract's `RetryPolicy`.

## Contents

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

## Requirements

Requires PHP 8.4. ext-pcntl is suggested: without it a time limit cannot
interrupt the code it guards, and no signal is caught.

## Installation

```bash
composer require kariricode/async-primitives
```

## Usage

### Retries

Try a deterministic retry first, without networking or delays:

```php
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
failure as `getPrevious()`. The waits block the process (`usleep()`).

`BackoffRetryPolicy` implements `KaririCode\Contract\Resilience\RetryPolicy`,
and `RetryExecutor::run()` drives any implementation of that port. A
failure's own delay stretches the wait: a rate limit's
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

All delays are whole milliseconds, never above `maxDelayMs`; `$attempt` is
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
  work on it. `$e->operationCompleted` tells the two cases apart.

`PromiseTimeout::withTimeout($operation, 2.0)` does the same for one call.

### Resource pools

```php
// illustrative — Connection and $dsn are your application's
use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;

$pool = new GenericPool(
    static fn (): Connection => Connection::open($dsn), // implements PoolableResource
    new PoolConfiguration(minSize: 2, maxSize: 10, maxIdleTimeSec: 300),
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
sliding window. Both read time from an injectable PSR-20 clock.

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
- Do not retry side-effecting work blindly after a late completion: `$e->operationCompleted` tells the two cases apart.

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

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record, measured on the CI run of the revision, is [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md); the records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | AP 1000–1499 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The runtime supports Exception 2.1+ within 2.x and Exception 3.x. Its own
exception families, constructors and codes retain their 5.x compatibility
contract; the scheduled 6.0 cleanup remains a separate change. See the
[dependency compatibility evidence](docs/quality/EXCEPTION-3-COMPATIBILITY.md).

The 42 public types tagged `@api` are covered: within 5.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.8.1 §32.3). A member to be removed is deprecated first, in a minor release, with its replacement named in its `@deprecated` tag, and goes in the next major ([ADR-013](docs/adr/ADR-013-specification-4-8-1.md) lists those of 5.1.0). Message texts, performance and cache or serialized formats are not part of the promise.

## Development

Use the [admitted DevKit 1.14.0 release](https://github.com/KaririCode-PHP/devkit/releases/tag/v1.14.0);
verify its signed tag, provenance, SHA-256 and attestation before installation.
It embeds Specification 4.10.1 and its first-party E-099 cognitive rule,
without changing the method ceiling. The historical component declaration
remains unchanged pending independent admission.

```bash
composer install
kcode init          # KaririCode DevKit 1.14.0: installs the pinned toolchain into .kcode/
composer check      # style, PHPStan (max), Psalm (1), complexity, tests, mutation
composer security   # composer audit (runtime and toolchain), secret scan
composer perf-cachegrind  # instruction lanes of a pool borrow and of a retried call (needs Valgrind)
```

A pooled connection and a retried call happen for each request an
application serves, so `composer perf-cachegrind` keeps their speed: it
counts the instructions of the lanes in [tools/quality](tools/quality), with
OPcache and with the JIT, and fails when one grows more than 1% over the
baseline committed in `tools/quality/devkit-instructions.json` (KaririCode
Specification 4.8.1 §13.4). For the original DevKit 1.9.0 baseline, it was run with
`opcache.file_update_protection=0` in a file of `PHP_INI_SCAN_DIR`, or the
first lane can count about 240,000 instructions more
([ADR-013](docs/adr/ADR-013-specification-4-8-1.md)).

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
| [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md) | the gates of Specification 4.8.1, measured |
| [QD-V460-COMPLIANCE](docs/quality/QD-V460-COMPLIANCE.md) | the gates of Specification 4.6.0, measured |
| [Quality report](docs/quality/QD-V433-COMPLIANCE.md) | Spec V4.3.3 gates and deviations |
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
