# ADR-009 — Timeouts: Interrupt with SIGALRM, or Report a Late Result

**Status:** Accepted
**Date:** 2026-11-27

## Context

PHP has no pre-emption. Outside an event loop, the only way to stop code
that runs too long is a signal: `pcntl_alarm()` delivers SIGALRM after whole
seconds, and with asynchronous signals on, a handler that throws unwinds
the running code. Inside a fiber that is unsafe: the alarm is one per
process, so concurrent fibers would overwrite each other's.

Reviewing the package for publication found:

- `PromiseTimeout` installed its handler without turning on asynchronous
  signals, so the handler never ran during the operation and the limit was
  never enforced; without pcntl it threw `exceeded()` — "interrupted" — for
  an operation that had completed.
- `TimeoutConfiguration` accepted `INF` and `NAN`, and the per-call limit was
  not checked at all; `(int) ceil(INF)` is 0, so an infinite limit armed a
  one-second alarm.
- `ArfaBridge` ignored the `TimeoutConfiguration` it was built with unless
  each call also passed a limit.

## Decision

- `TimeoutExecutor` is the one implementation. Hard mode (ext-pcntl,
  outside a fiber): arm SIGALRM for the limit rounded up to whole seconds,
  held at 2 147 483 647 s, with a handler that throws
  `TimeoutException::exceeded()` (1200). Soft mode (no pcntl, or inside a
  fiber): run the operation, and if it finished past the limit throw
  `completedLate()` (1201), whose `$operationCompleted` is true. Hard mode
  also checks late completion, for limits below one second.
- Cleanup sets SIGALRM to ignored before it cancels the alarm, so a late
  alarm cannot interrupt it (and a pending one is dropped); then the
  previous handler, the async-signal setting and any enclosing alarm, less
  the time spent, are restored.
- A limit must be a finite number of seconds above 0, in the configuration
  and per call (InvalidConfigurationException 1450).
- `PromiseTimeout::withTimeout()` delegates to `TimeoutExecutor`.
  `ArfaBridge` applies the per-call limit when given, else the configured
  one, else none.

## Consequences

- A hard interrupt works in whole seconds: a 0.3 s limit interrupts after
  1 s and is then reported as interrupted.
- After `completedLate()` the operation's effects have happened; retrying
  side-effecting work on it can repeat them. The default classification
  retries any Runtime failure, so callers of `PromiseRetry` with a limit pass
  a predicate when the operation must not run twice.
- Code that catches `\Throwable` inside the operation can swallow the
  interruption; code blocked in a C call is interrupted when control returns
  to PHP.

## Alternatives Considered

- **Polling with `pcntl_signal_dispatch()` or `declare(ticks=1)`.** Rejected:
  the first needs the operation's cooperation, the second slows every
  statement.
- **A watchdog process that kills the worker.** Rejected: it loses the
  worker's state and needs a supervisor; process managers already offer it.
- **Socket and stream timeouts.** The right tool for I/O, and callers should
  set them; they cannot bound CPU-bound or mixed code.

## References

- PHP manual: `pcntl_alarm()`, `pcntl_async_signals()`, `pcntl_signal()`.
- ADR-006, ADR-007.
- https://www.php.net/manual/en/function.pcntl-async-signals.php
