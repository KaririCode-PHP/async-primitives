# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Supported versions

| Version | Supported |
|---|---|
| 5.x | yes |
| < 5.0 | no |

## Reporting a vulnerability

Report it privately through GitHub's
[security advisories](https://github.com/KaririCode-PHP/async-primitives/security/advisories/new),
or by e-mail to [security@kariricode.org](mailto:security@kariricode.org). Please do not open a public
issue.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Threat model

The package runs inside the application's own process: it calls the
application's operations, lends its resources, and handles the signals the
process receives. Its inputs are the application's configuration and the
failures its operations throw; no network input reaches it directly.

| Threat | Defence |
|---|---|
| One pooled connection lent to two borrowers (a double release in a `finally`), so one tenant's queries run on another's session | loans are tracked by object identity; a release of a resource not on loan does nothing (ADR-010) |
| A borrower's state — an open transaction, session variables, the locks they hold — reaching the next borrower or waiting idle | `release()` resets the resource at once and closes it when `reset()` fails |
| Stale connections handed out after the server closed them | idle resources past `maxIdleTimeSec`, or failing the health check, are closed instead of lent |
| Resource exhaustion: unbounded resource creation, unbounded waits | `maxSize` caps the pool and `acquire()` fails at once (1100); time limits bound an operation (ADR-009) |
| A time limit silently not enforced | limits must be finite and above 0; a limit that cannot interrupt is reported with `completedLate()` (1201), never ignored |
| Retry storms that multiply load on a failing dependency, retries of failures that cannot succeed | jittered backoff, a capped attempt budget, a breaker's Retry-After honoured; validation, configuration and programming errors are not retried (ADR-004) |
| A validation failure turned into a server error by the retry loop | failures that are not retried keep their type and family |
| Log injection through exception messages | messages are fixed text; names go through `quote()`, which escapes control characters (ADR-007) |
| A process killed by a signal handler that cannot exist | SIGKILL, SIGSTOP and out-of-range numbers are refused before PHP would end the process |
| Non-reproducible randomness or time in tests hiding defects | time and randomness are injected (PSR-20, `Random\Randomizer`), secure engine by default (ADR-006) |

Out of scope, by design:

- Isolation between processes: pools, metrics and signal state belong to
  one process.
- Interrupting code blocked in a C call: SIGALRM takes effect when control
  returns to PHP; set socket and stream timeouts for I/O.
- Exporting metrics: the in-memory collector holds them for the
  application to export.
- Secrets: the package stores no credentials and keeps no sessions; a
  pooled resource's credentials are the factory's.

## Supply chain

- Runtime dependencies: `kariricode/contract` (shared interfaces),
  `kariricode/exception` (the bases of the exceptions) and `psr/clock`. The PHP
  extension pcntl is optional ([Requirements](README.md#requirements)).
- `composer.lock` and `devkit.lock` are committed. `composer security` audits the
  runtime and the toolchain, scans the tree for secrets and runs the fail-closed tests.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build artifact.
- CI checks the SHA-256 of KaririCode DevKit before it runs, pins every action by its
  full commit SHA and runs the dependency review on pull requests.
- Each release is a signed tag (Specification 4.11.0 §32.2).

## ASVS 5.0 requirement map

The target is level 1; level 2 and 3 rows are listed where the package
already helps. ASVS verifies applications, so each row names what the
package does and what stays with the application; the threat model above
gives the reasoning. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V2.2.1 input validation | 1 | configurations that break their bounds are refused; time limits must be finite and above 0; signal numbers outside the platform's range, SIGKILL and SIGSTOP are refused before PHP would end the process | — | `aConfigurationThatBreaksItsBoundsIsRefused`, `aTimeoutIsPositive`, `aNumberOutsideThePlatformRangeIsRefused`, `sigkillAndSigstopAreRefusedBeforePhpWouldEndTheProcess` |
| V8.4.1 cross-tenant controls | 2 | a pooled resource is never lent to two borrowers: loans are tracked by identity and a second release does nothing; `release()` resets the resource at once and closes it when the reset fails, so one borrower's session state never reaches the next | implement `reset()` so it clears transactions, session variables and locks | `aSecondReleaseCannotLendOneResourceToTwoBorrowers`, `loansAreTrackedByIdentityNotById`, `aReleasedResourceIsResetAtOnceNotWhenItIsLentAgain`, `aResourceWhoseResetFailsIsClosedInsteadOfKept` |
| V11.5.1 CSPRNG | 2 | jitter draws from an injected `Random\Randomizer`, the secure engine by default; nothing reads weak randomness | — | `readsNoWallClockFloatAndNoWeakRandomness`, `readsTimeAndRandomnessOnlyThroughInjectedServices` |
| V15.2.2 resource-demanding functionality | 2 | `maxSize` caps the pool and `acquire()` fails at once when it is exhausted (1100); idle or unhealthy resources are closed, not lent; time limits bound an operation and a limit that could not interrupt is reported (1201), never ignored | set socket and stream timeouts for I/O blocked in C calls | `exhaustedPoolThrowsException`, `aResourceBeingOpenedAlreadyTakesItsRoom`, `aResourceInTransitionKeepsItsRoom`, `aResourceIdleLongerThanTheLimitIsClosedInsteadOfLent`, `hardModeInterruptsALongOperation`, `insideAFiberALateResultIsReportedAsNotInterrupted` |
| V16.4.1 log injection | 2 | messages are fixed text; names go through `quote()`, which escapes control characters (ADR-007) | — | `ExceptionCatalogueTest::quotedValuesCannotBreakTheLogLine` |
| V16.5.2 external resource failures | 2 | retries use jittered backoff within a capped budget and honour a breaker's Retry-After; validation, configuration and programming errors are not retried and keep their type | — | `aNonRuntimeFamilyIsNeverRetried`, `theDefaultExecutorDoesNotRetryAConfigurationFailure`, `retriableFailuresThatOutlastTheBudgetEndInRetryFailed`, `aVeryLongRetryAfterIsWaitedForInsteadOfRetriedAtOnce` |
