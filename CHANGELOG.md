# Changelog

All notable changes to this package are documented here. The format
follows Keep a Changelog 1.1 and the package uses Semantic Versioning.

## [4.1.0] — 2026-09-30

### Changed
- **Breaking:** `PoolConfiguration`, `RetryConfiguration` and `TimeoutConfiguration` reject illegal values with
  `InvalidConfigurationException` (Configuration family, 1450): they accepted `minSize > maxSize`, a `maxSize`
  of 0, zero attempts and non-positive timeouts (Spec V4.3.3 §6, make illegal states unrepresentable).
- Property-based tests (Spec V4.3.3 §19.3) run on Eris (`giorgiosironi/eris`, require-dev only, §19.6);
  each property runs over generated inputs, shrinks a failure to its smallest counterexample, and
  `ERIS_SEED` reproduces a run. Properties: backoff bounds and growth (exponential, linear, fixed, every jitter mode),
  the retry budget, legal configurations, ordered latency percentiles.
- Contract interfaces and stateful classes state their non-obvious preconditions and thread-safety
  (Spec V4.3.3 §17, C2), read from the code — among them that `TimeoutExecutor` interrupts only outside a
  fiber and in whole seconds (a 0.3 s limit fires after 1 s), and that `LatencyTracker` percentiles cover the
  last `reservoirSize` observations. `DocumentationConformanceTest` checks both paragraphs.
- Every public class and interface carries an `Example:` (Spec V4.3.3 §17, C4). `ExampleConformanceTest`
  checks that each example parses and that every class it imports exists.
- ADR-001 amended: "zero dependencies" now means no component implementations — only `psr/clock`
  and `kariricode/contract`, both interface-only.
- The public API is everything not marked `@internal`; internal types are implementation details outside the
  semantic-versioning promise. Types an accepted ADR discusses reference it (Spec V4.3.3 §17, C5), checked by
  `DocumentationConformanceTest`.
- Every type whose code writes, publishes events or metrics, schedules work, blocks or touches process
  state, and every contract interface with operations, documents it in a "Side effects:" paragraph
  (Spec V4.3.3 §17, criterion C3); `DocumentationConformanceTest` enforces it.
- `ClockAndRandomnessConformanceTest` (Spec V4.3.3 §19.2): code reads "now" only through an injected
  PSR-20 clock and randomness only through `Random\Randomizer`; `hrtime()` stays for durations, deadlines
  and timers, which need a monotonic clock that PSR-20 does not provide.
- `Clock\SystemClock` (PSR-20) and injectable time and randomness (ADR-006):
  `InMemoryMetricsCollector` and `ThroughputCalculator` take a `ClockInterface`;
  `ExponentialBackoff` and `JitteredBackoff` take a `Random\Randomizer` (seed it for reproducible
  jitter); intervals and deadlines use `hrtime()`. `psr/clock` is a runtime dependency.
- **Breaking:** `RuntimeRegistry` is an instance — `new RuntimeRegistry(...$candidates)`, then
  `detect()` / `capabilities()` — with its detection kept per instance; the static `register()`,
  `override()` and `reset()` are gone (Spec V4.3.3 §12: no mutable static state).
- **Breaking:** accessors became properties (Spec V4.3.3: no getters without hooks):
  `AsyncRuntime::$name`, `Pool::$size` / `$idleCount` / `$activeCount`, `PoolableResource::$id`,
  `MetricsSnapshot::$capturedAt` / `$counters` / `$gauges` / `$latencies`, `ArfaBridge::$metrics`,
  `WorkerRunner::$iterations`. `LatencyTracker` implements `\Countable`.
- **Renamed** from `kariricode/async-helper` (namespace `KaririCode\AsyncHelper`) to
  `kariricode/async-primitives` (`KaririCode\AsyncPrimitives`): Spec V4.3.3 forbids Helper names, and
  the package holds the stack's async primitives (retry, pools, timeouts, metrics, runtime
  detection, signals). `AsyncHelperException` is `AsyncPrimitivesException`.
- `Retry\BackoffRetryPolicy` implements `kariricode/contract`'s `Resilience\RetryPolicy`
  (contract ADR-004, amendment 2.10.1); `RetryExecutor::run(callable, RetryPolicy)` drives any
  implementation, and `execute()` delegates to it. A breaker's `retryAfterSeconds` stretches the
  wait (ADR-004).
- **Breaking:** `BackoffStrategy::getMaxDelay()` / `getBaseDelay()` become the interface
  properties `$maxDelayMs` / `$baseDelayMs` (Spec V4.3.3: no getters without hooks; required by
  the contract amendment).
- Every exception implements one `kariricode/contract` 2.11 family (Runtime for retry, pool
  and timeout failures; Configuration for a missing runtime or signal support);
  `AsyncPrimitivesException` is abstract. `kariricode/contract` ^2.11 is a runtime dependency.
- `RetryConfiguration::isTransient()`: the default retry predicate of `RetryConfiguration` and
  `RetryExecutor` no longer repeats failures of a non-Runtime family.
- **Breaking:** `PromiseRetry::execute(callable, ?RetryConfiguration, ?float $timeoutSec)` and
  `ArfaBridge(?RetryConfiguration, ?TimeoutConfiguration, MetricsCollector)` replace the loose
  backoff / attempts / predicate arguments (§13 parameter budget).
- `composer complexity` exempts constructors of readonly DPO/VO classes from the parameter
  budget and counts a flat `switch`/`match` once (Spec V4.3.3 §5.1, §13, E-025).
- Tooling follows Spec V4.3.3 §29.1, §31 and §32, replacing the Devkit-only setup of
  the previous delivery: root configuration (PHPUnit, PHPStan `max`, Psalm level 1,
  Infection, PHP CS Fixer), quality-gate Composer scripts, `tools/complexity.php`
  (§13 budgets), `tools/sbom.php` (CycloneDX 1.5), CI with SHA-pinned actions,
  `composer.lock` versioned and export-ignored, `extra.asvs` declared (G4).
- PER Coding Style 2.0 applied; `#[\Override]` on every overriding method.
- `PromiseFallback` throws `RetryFailedException::allFallbacksFailed()` (1000, a
  `RuntimeException`) instead of a bare `RuntimeException`; a conformance test now guards the
  factory-only rule for exceptions.
- `TimeoutExecutor` interrupts the operation with SIGALRM when ext-pcntl is available
  and it runs outside a fiber (one-second resolution), restoring the previous handler,
  the async-signal setting and any outer alarm.
- Late completion — without pcntl, inside a fiber, or below the alarm resolution — is
  reported by the new `TimeoutException::completedLate()` (1200), which states that the
  operation was not interrupted; `TimeoutException::$operationCompleted` tells the two cases
  apart.


## [4.0.1] — 2026-09-30

### Added
- `README.md` in the canonical format; every code example was executed before publication.

### Fixed
- Tests built exceptions through private constructors; they use the
  semantic factories.

### Changed
- PHPStan level 9 clean: closure phpdoc types, `NativeRuntime::delay()` returns `int`,
  `GracefulShutdown` listeners match `callable(int): void`.
- ADRs and SPEC moved to `docs/adr/` and `docs/spec/`.
- Tooling through `kariricode/devkit`; `@package`/`@author`/`@license` tags
  removed; the base exception lists the ecosystem error-code map.
