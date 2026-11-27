# ADR-005: Package Name

## Status: Accepted
## Date: 2026-10-01

## Context

Spec V4.3.3 prohibits Manager/Helper/Util names: vague names hide SRP
violations, and the alternative is a specific noun. The package was
`kariricode/async-helper` (namespace `KaririCode\AsyncHelper`), so every type
carried the word, `AsyncHelperException` included; renaming that exception
alone would have been cosmetic. No version had been published.

## Decision

The package is `kariricode/async-primitives`, namespace
`KaririCode\AsyncPrimitives`: it holds the building blocks the async stack
shares — retry and backoff (with the contract's `RetryPolicy`), resource
pools, timeouts, metrics, runtime detection and process signals. The base
exception is `AsyncPrimitivesException`; codes stay in 1000–1499.

## Consequences

- Queue, Async and EventLoop require `kariricode/async-primitives`.
- kariricode/contract's ADR-004 amendment names `kariricode/async-helper` as
  the `RetryPolicy` implementer and needs the new name.
- Done before the first release, so no alias or deprecation period is needed.

## References
- KaririCode Spec V4.3.3, prohibited antipatterns (Manager/Helper/Util).
