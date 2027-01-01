# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- A retry waits the whole delay. A signal that the process handles no longer ends the
  wait, after which the operation was called again before the time the failure had
  asked for. A signal handler that must end the wait throws. `NativeRuntime::sleep()`
  still returns early, so a worker that gets SIGTERM between two jobs stops at once.

### Fixed

- Of nested time limits, the one that runs out first interrupts the operation and is
  the one that the exception names. Before, a limit of 1 s around a limit of 5 s
  interrupted after 5 s, and many short limits in a row could keep the outer one from
  interrupting at all. An alarm that the application set itself also rings in time.
- `GenericPool` closes a resource that comes back after the pool was closed, which
  happens when `close()` runs while another fiber is inside `reset()` or the factory.
  Before, it stayed open in the closed pool.

### Documentation

- SECURITY.md has a section on the supply chain: the runtime dependencies, the locks and
  what CI and a release check.

## [5.2.0] — 2026-12-28

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
  An application that still needs 2.x stays on 5.1.3, the last release that accepts it; with a range such as
  `^5.0`, Composer chooses that release.

## [5.1.3] — 2026-12-28

### Fixed

- A retry wait or `NativeRuntime::sleep()` above 71 minutes lasts as long as asked.
  It wrapped around and became short, so a long Retry-After led to retries at
  once; a huge one ended in a `TypeError` that hid the failure.
- `GenericPool` keeps `maxSize` when the factory, the health check, `reset()` or
  `close()` suspends a fiber. Other fibers could open more resources meanwhile.
  A fiber abandoned inside one of these calls gives its room back.
- `GenericPool` closes the resources a failed warm-up had opened, and the one
  whose health checker throws; a `release()` during `close()` no longer closes a
  resource twice.
- `GenericPool` counts a resource in `$statistics->totalCreated` only after the
  factory returned it; a factory that throws no longer counts.
- `kariricode/exception` 3.x is accepted beside 2.x (`^2.1 || ^3.0`); the public
  API and its deprecations do not change.

### Changed

- Development only: KaririCode DevKit 1.15.0 with its own cognitive complexity
  rule (Specification 4.10.1, E-099), at most 15 per method; CI checks the signed
  tag, the digest and the attestation of the tool.
- The tests of the security controls form the `fail-closed` group, which
  `composer security` runs.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- `RetryExecutor` and `RetryStrategy` state that a budget of one attempt
  rethrows every failure as it was thrown.
- The README states that a time limit inside another one can postpone the outer
  one, and `SECURITY.md` names the tests as they are called now.
- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101).

## [5.1.2] — 2026-12-20

### Documentation

- Route private vulnerability reports to security@kariricode.org and clarify the
  support boundaries in `SECURITY.md`. No runtime changes.

## [5.1.1] — 2026-12-17

### Added

- `ExceptionShapeTest` checks that each named constructor reports the line
  that called it (E-074).

### Fixed

- `new InvalidConfigurationException(...)` and
  `new ProcessSignalException(...)`, which 5.1.0 broke by making the
  constructors private, work again: each class declares the public
  constructor of its `kariricode/exception` base, with
  `@deprecated 5.1.1 Private in 6.0.0`, as Specification 4.8.1 §32.3 and
  `kariricode/exception` ADR-006 ask (ADR-014). `$field` is empty and
  `$signal` is 0 when that constructor built the exception.

## [5.1.0] — 2026-12-17

Conformance with KaririCode Specification 4.8.1 (ADR-013). A 5.0 caller
keeps every named constructor and property; only `new` on two exceptions
stops working (below).

### Added

- `InvalidConfigurationException::belowMinimum()`, `notPositive()`,
  `notFiniteOrBelow()`, `outsideRange()`, `belowOther()` and `aboveOther()`,
  each with a fixed text, and the typed data `$field`, `$minimum`,
  `$maximum` and `$other`.
- `ProcessSignalException::pcntlUnavailable()`, `uncatchable()`,
  `notASignal()` and `refused()`, and the typed `$signal`.
- `TimeoutException::$operation` and `$elapsedSeconds`.
- Instruction lanes `async-pool` and `async-retry`, with their baseline in
  `tools/quality/devkit-instructions.json` and `composer perf-cachegrind`
  (§13.4); 5.1.0 counts the same instructions as 5.0.0.
- `ExceptionShapeTest` and `TestNamesTest` in the conformance suite.

### Changed

- Every configuration and signal failure states its rule in a fixed text;
  a `TimeoutException` no longer writes the operation name or the elapsed
  time into its message. Messages are not part of the compatibility
  promise (§32.3).
- `InvalidConfigurationException` and `ProcessSignalException` declare a
  private constructor, as §8.4 and the migration of §33 ask (E-073):
  `new` on them, which reached the public constructor of their
  `kariricode/exception` base, fails; build them with their named
  constructors.
- The five `@psalm-suppress` name the tool limitation they work around
  (E-077); two private properties take names that do not ask a question
  (E-089).
- Tests carry `#[Test]` and no `test` prefix (§19.8).
- CI runs KaririCode Devkit 1.9.0 from its release PHAR, checked by SHA-256;
  `composer.json` declares Specification 4.8.1.

### Deprecated

- `InvalidConfigurationException::invalidValue()` and
  `ProcessSignalException::registrationFailed()`, which take their text
  from the caller: use the constructor of the rule. Both go in 6.0.0.

## [5.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\AsyncPrimitives\Clock\` | `KaririCode\AsyncPrimitives\Core\Clock\` |
  | `KaririCode\AsyncPrimitives\EventLoop\` | `KaririCode\AsyncPrimitives\Core\EventLoop\` |
  | `KaririCode\AsyncPrimitives\Monitor\` | `KaririCode\AsyncPrimitives\Core\Monitor\` |
  | `KaririCode\AsyncPrimitives\Pool\` | `KaririCode\AsyncPrimitives\Core\Pool\` |
  | `KaririCode\AsyncPrimitives\Process\` | `KaririCode\AsyncPrimitives\Core\Process\` |
  | `KaririCode\AsyncPrimitives\Promise\` | `KaririCode\AsyncPrimitives\Core\Promise\` |
  | `KaririCode\AsyncPrimitives\Retry\` | `KaririCode\AsyncPrimitives\Core\Retry\` |
  | `KaririCode\AsyncPrimitives\Timeout\` | `KaririCode\AsyncPrimitives\Core\Timeout\` |

- The tests mirror the new folders.
- Every method call, static call and `new` with three or more arguments
  in `src/` names them (§30): 9 calls.
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.10.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.3.0] — 2026-12-12

### Fixed

- `TimeoutException` implements `DeadlineExceeded` of kariricode/contract
  2.14, the category KaririCode Specification ADR-001 gives a timeout:
  an edge answers 504 or DEADLINE_EXCEEDED instead of the 503 and
  UNAVAILABLE of a plain Runtime failure. It keeps its Runtime base, so
  every catch of `Runtime` or of that base still catches it, and retries
  do not change (ADR-012). Codes, messages and properties do not change.

## [4.2.0] — 2026-12-12

### Changed

- `RetryConfiguration::isTransient()` reads the category kariricode/exception
  gives a failure (KaririCode Specification ADR-001, decision 4; ADR-011):
  Runtime, Conflict, ResourceExhausted and DeadlineExceeded are retried; the
  other families are not. A PSR-11 container exception without a contract
  family is no longer retried; every other answer is unchanged.
- `BackoffRetryPolicy::delayMilliseconds()` waits at least a
  `ResourceExhausted` failure's `retryAfterSeconds`, as it already did for a
  breaker's `CallNotPermittedException`.
- Requires kariricode/exception `^2.1` and kariricode/contract `^2.14.1`.

## [4.1.0] — 2026-11-27

First published release. The code is the reviewed 4.1.0 (2026-09-30),
which was delivered but never published, brought to KaririCode Spec V4.3.3
before publication; the changes below are relative to it. The earlier
history is summarised under "Before publication".

### Fixed

- **Time limits that were never enforced.** `PromiseTimeout` installed its
  SIGALRM handler without turning on asynchronous signals, so the handler
  did not run during the operation; without pcntl it reported "interrupted"
  for an operation that had completed. It now delegates to `TimeoutExecutor`
  (ADR-009).
- **Unbounded limits.** `TimeoutConfiguration` accepted `INF` and `NAN`, and
  the per-call limit of `TimeoutExecutor::execute()` was not checked; an
  infinite limit armed a one-second alarm. Limits must be finite and above
  0, and the alarm is held at 2 147 483 647 s instead of wrapping.
- **The configured limit of `ArfaBridge` was ignored** unless each call
  passed one; it now applies when the call gives none.
- **Families lost in the retry loop.** Every stop ended in
  `RetryFailedException`, a Runtime failure, so a Validation or
  Configuration failure that was never retried reached the edge as a server
  error. A failure the policy would not retry is rethrown unchanged (ADR-004).
- **Retrying bugs.** The default classification retried `TypeError` and
  other engine errors and `\LogicException`; they are no longer retried.
- **One pooled resource, two borrowers.** Releasing a resource twice queued
  it twice. Loans are tracked by object identity and a second release does
  nothing; resources with equal `$id` no longer displace each other
  (ADR-010).
- **Borrower state kept while idle.** A released resource was reset only
  when lent again; it is reset on release, and closed when `reset()` fails.
- **`PoolConfiguration::$maxIdleTimeSec` was never enforced**; idle
  resources past it are closed on `acquire()` (0 keeps them).
- **Signals that end the process.** `SignalHandler::on()` passed SIGKILL and
  SIGSTOP to PHP, which ends the process with a fatal error, and let
  out-of-range numbers escape as `ValueError`; both are refused with
  `ProcessSignalException` (1400), and a refused signal registers no
  listener.
- **Backoff bounds.** The strategies accepted negative delays, a cap below
  the base, a multiplier below 1 and jitter outside [0, 1]; an attempt
  below 1 produced fractional delays and, in `JitteredBackoff`, a
  `TypeError`; `LinearBackoff` could overflow. Bounds are validated (1450),
  and an attempt below 1 counts as 1.
- **Jitter lost at the cap.** `ExponentialBackoff` added jitter and then
  capped, so every client at the cap waited exactly the cap. Jitter now
  takes time off the capped delay.
- **Decorrelated jitter** carried its last delay into the next retry
  sequence; attempt 1 starts from `baseDelayMs`. Equal jitter could not
  reach an odd cap; it now spans [cap/2, cap].
- **Throughput at high rates.** `ThroughputCalculator::record()` filtered
  the whole window on every call (quadratic under load); stamps now leave a
  queue from the front.
- `LatencyTracker` and `ThroughputCalculator` accepted a window of 0
  (division by zero); `WorkerRunner` a negative pause or limit;
  `NativeRuntime::sleep()` a negative time (`ValueError` from `usleep()`).
  All are refused or treated as no wait.
- `TimeoutExecutor` cleanup could be interrupted by a late alarm when calls
  were nested on one instance; it now ignores SIGALRM before cancelling the
  alarm and holds no state between calls.
- Documentation claims that were not true: an "adaptive" sleep in
  `WorkerRunner`, a metrics-wrapped pool from `ArfaBridge::createPool()`, a
  no-op `NativeRuntime::cancel()`, "retry everything" as the default
  predicate, consumers that do not use the package, unmeasured overheads.

### Changed

These break code written against the reviewed 4.1.0, which was never
published:

- Exceptions extend the kariricode/exception bases with codes from
  `AsyncCode` (block 1000–1499, prefix AP, ADR-007); the abstract
  `AsyncPrimitivesException` is gone. `TimeoutException::completedLate()`
  has its own code, 1201. Messages start with `[AP_<code>]`;
  `ProcessSignalException` names the signal by number, and
  `allFallbacksFailed()` reads "All N operation(s) of the fallback chain
  failed."
- `kariricode/exception` ^2.0.2 is a runtime dependency (ADR-001).
- `GenericPool` takes an optional PSR-20 clock (fourth argument);
  `release()` and `destroy()` ignore resources that are not on loan.
- `ExponentialBackoff` subtracts its jitter; `JitteredBackoff` restarts the
  decorrelated sequence at attempt 1.
- `RetryExecutor`, `TimeoutExecutor` and `ArfaBridge` are readonly classes.

### Added

- `PoolStatistics::$idleEvictions`.
- `AsyncCode`, SECURITY.md, CONTRIBUTING.md, ADR-007 to ADR-010, SPEC-001
  rewritten, and a quality report.
- Quality gates through KaririCode Devkit (ADR-008): PHPStan max and Psalm
  level 1 over src, tests and tools with no baseline, complexity budgets,
  mutation testing, a conformance suite, CI with the actions pinned by
  commit SHA on PHP 8.4 and 8.5.

### Removed

- `RuntimeNotDetectedException` (1300): nothing threw it, because detection
  falls back to `NativeRuntime`. 1300–1399 stays reserved.
- `psalm-baseline.xml` and `require-dev`: the toolchain comes from
  `devkit.php`.

### Before publication

Delivered as tarballs and never published:

- **Reviewed 4.1.0 (2026-09-30).** Renamed from `kariricode/async-helper`
  (ADR-005); `RuntimeRegistry` became an instance with no static state;
  accessors became properties; `BackoffRetryPolicy` implements
  kariricode/contract's `RetryPolicy`, with `RetryExecutor::run()` (ADR-004);
  injectable PSR-20 clock and `Random\Randomizer` (ADR-006); configurations
  validate their values (1450); `TimeoutExecutor` interrupts with SIGALRM
  outside fibers and reports late completion otherwise; exceptions implement
  the kariricode/contract families; property-based tests on Eris.
- **4.0.1 (2026-09-30).** README, ADRs and SPEC in `docs/`, tests through the
  factories, PHPStan level 9.
- **4.0.0 (2026-03-01).** Retry and backoff, pools, timeouts, promise
  helpers, metrics, runtime detection and process signals extracted from
  kariricode/async, kariricode/queue and kariricode/eventloop.

[Unreleased]: https://github.com/KaririCode-PHP/async-primitives/compare/v5.2.0...HEAD
[5.2.0]: https://github.com/KaririCode-PHP/async-primitives/compare/v5.1.3...v5.2.0
[5.1.3]: https://github.com/KaririCode-PHP/async-primitives/compare/v5.1.2...v5.1.3
[5.1.2]: https://github.com/KaririCode-PHP/async-primitives/compare/v5.1.1...v5.1.2
[5.1.1]: https://github.com/KaririCode-PHP/async-primitives/compare/v5.1.0...v5.1.1
[5.1.0]: https://github.com/KaririCode-PHP/async-primitives/compare/v5.0.0...v5.1.0
[5.0.0]: https://github.com/KaririCode-PHP/async-primitives/compare/v4.3.0...v5.0.0
[4.3.0]: https://github.com/KaririCode-PHP/async-primitives/compare/v4.2.0...v4.3.0
[4.2.0]: https://github.com/KaririCode-PHP/async-primitives/compare/v4.1.0...v4.2.0
[4.1.0]: https://github.com/KaririCode-PHP/async-primitives/releases/tag/v4.1.0
