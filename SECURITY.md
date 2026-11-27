# Security Policy

## Supported versions

| Version | Supported |
|---|---|
| 4.x | yes |

## Reporting a vulnerability

Report it privately through GitHub's
[security advisories](https://github.com/KaririCode-PHP/async-primitives/security/advisories/new),
or by e-mail to walmir.silva@kariricode.org. Please do not open a public
issue.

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

## ASVS 5.0, level 1

The relevant requirements are resource management (bounded pools and time
limits), error handling and logging that does not leak or inject (fixed
messages, quoted values) and secure randomness for jitter; the threat model
above maps them.
