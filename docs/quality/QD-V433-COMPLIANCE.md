# QD-V433: kariricode/async-primitives 4.1.0 — compliance with Spec V4.3.3

**Status:** Measured · **Date:** 2026-11-27 · PHP 8.4.28 with ext-pcntl and ext-posix, PHPUnit 11.5.56, PHPStan 2.3.7, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5, Eris 1.2.1 (all pinned in `devkit.php`, ADR-008)

Reproduce with `composer check` and `composer security`; each number below
comes from that run. Runtime: kariricode/contract 2.12.1, kariricode/exception
2.0.2, psr/clock 1.0.0. The suites also pass with `composer update
--prefer-lowest` (kariricode/contract 2.11.0).

Toolchain amended 2026-12-02: the complexity check, the secret scan and
the SBOM run from KaririCode Devkit 1.3.1 (`kcode complexity`,
`kcode secret:scan` with its self-test, `kcode sbom`), and CI pins kcode
1.3.1 by version and SHA-256. The copies in `tools/` are gone; the tool
versions pinned in `devkit.php` do not change.

## 1. Gates (§29.1)

| Gate | Command | Result |
|---|---|---|
| Style | `composer cs-check` (PER-CS 2.0) | pass: 0 files to fix |
| Static analysis | `composer phpstan` (level max; src, tests, tools) | pass: 0 errors |
| Static analysis | `composer psalm` (errorLevel 1, no baseline) | pass: 0 errors |
| Complexity | `composer complexity` | pass: 143 methods within budget, 0 accepted breaches; cognitive complexity 0 errors |
| Unit and integration | `composer test-unit` | 234 tests, 4 706 assertions, all pass |
| Conformance | `composer test-conformance` | 474 tests, 1 378 assertions, all pass |
| Coverage | PHPUnit with pcov | lines 99.13% (341 of 344), methods 97.52% |
| Mutation | `composer mutation` (MSI and covered MSI ≥ 80) | pass: MSI 93.88%, covered MSI 93.88% (572 mutants: 520 killed, 11 timed out, 6 errored, 35 escaped) |
| Security | `composer security` | `composer audit --locked`: 0 advisories (runtime and toolchain); secret scan: clean |
| SBOM | `composer sbom` | CycloneDX 1.5, 3 runtime components |

The 3 uncovered lines need a PHP build without ext-pcntl (the
`GracefulShutdown` and `SignalHandler` branches for it) or a
`pcntl_signal()` that returns false, which the platform turns into a fatal
error first.

The 35 escaped mutants are equivalent, or below what a test can measure:

| Mutants | Why they survive |
|---|---|
| 15 casts (`(int) hrtime(true)`, `(float)` before a division, `(int)` of a whole float or of a numeric array key) | the result is the same on 64-bit PHP; the casts are there for Psalm's strict operands |
| 7 sleep and delay arithmetic (`× 999`, `× 1001`, `max(1, …)` on a wait, the divisor of the elapsed seconds ± 1) | a difference of 0.1 % or 1 ms, below timer resolution |
| `pcntl_alarm(0)` read as `pcntl_alarm(±1)`, `pcntl_alarm` or `pcntl_async_signals` missing alone | the value is replaced by the next alarm; the two functions ship together |
| SIGALRM ignored before cleanup removed | it closes a race between the operation's return and the cleanup that a test cannot provoke |
| `> 0` read as `>= 0` (sleep, jitter factor, late check) | `usleep(0)` and subtracting 0 change nothing; floats are never exactly equal |
| the ring buffer stepping backwards or restarting at −1 | the window still holds the last N observations |
| `getInt(-1, cap)` in full jitter | −1 and 0 both end at the 1 ms floor |
| `GracefulShutdown` building its own `SignalHandler` | both install the same process-wide handlers |
| pruning removed from `ThroughputCalculator::record()` | every read prunes; only memory differs |
| the handler-restore guard fully negated | it still returns the handler for every value PHP can return |

## 2. Rules (§29.2), checked by `tests/Conformance`

| Rule | Result |
|---|---|
| One type per file, strict types, namespace | 42 of 42 types |
| Classes final | 32 of 32 classes |
| Exception families (§8.4) | 5 of 5 classes, one family each, on kariricode/exception bases; named constructors only |
| Codes (registry 1000–1499, prefix AP) | 7 codes, unique, in the documented ranges, one factory each; the row in CODE-BLOCKS.md of kariricode/exception |
| No echo of input (E-047) | fixed messages; names through `quote()` |
| Zero-argument getters, setters, magic methods (§18) | 0 |
| Static or writable public state (§18) | 0 |
| Untyped constants | 0 |
| Time and randomness (§19.2) | "now" from PSR-20, randomness from `Random\Randomizer`, durations from `hrtime()` |
| Error suppression, eval, debug output | 0 |
| Docblocks C1–C5 (§17) | 42 of 42 types; every example parses; types an ADR discusses cite it |
| ADRs with the canonical sections | 10 of 10 |
| Imports (§31) | this package, kariricode/contract, kariricode/exception and `Psr\Clock` only |

## 3. Accepted deviations

| # | Item | Reason |
|---|---|---|
| 1 | One `@psalm-suppress MixedArgumentTypeCoercion` in `TimeoutExecutor` | Psalm types `pcntl_signal_get_handler()` as `int\|string`; the value restored is the handler PHP returned, which `pcntl_signal()` accepted before |
| 2 | `@psalm-suppress PropertyNotSetInConstructor` on four virtual properties | they are computed by a get hook and store nothing |
| 3 | Public `record*()` mutators on `PoolStatistics`, marked `@internal` | only the pool moves its counters (ADR-002) |

## 4. Open items

1. The release tag is created by the GitHub release form and is not signed
   (§32); signing needs the maintainer's key.
2. Pools do not wait for a resource and do not evict in the background
   (ADR-010); a waiting pool belongs in a package with a loop.
3. Runtime adapters for Swoole, RoadRunner and Revolt live outside this
   package (ADR-003); 1300–1399 stays reserved for runtime detection.
4. kariricode/contract's ADR-004 amendment still names
   `kariricode/async-helper` as the `RetryPolicy` implementer (ADR-005).
