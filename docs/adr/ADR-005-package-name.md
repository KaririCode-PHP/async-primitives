# ADR-005 — Package Name: kariricode/async-primitives

**Status:** Accepted
**Date:** 2026-10-01 (reviewed 2026-11-27)

## Context

Spec V4.3.3 prohibits Manager/Helper/Util names: vague names hide SRP
violations, and the alternative is a specific noun. The package was
`kariricode/async-helper` (namespace `KaririCode\AsyncHelper`), so every
type carried the word, `AsyncHelperException` included; renaming that
exception alone would have been cosmetic. No version had been published.

## Decision

The package is `kariricode/async-primitives`, namespace
`KaririCode\AsyncPrimitives`: it holds the building blocks the async stack
shares — retry and backoff (with the contract's `RetryPolicy`), resource
pools, timeouts, metrics, runtime detection and process signals. Its error
codes stay in 1000–1499, now under the registry prefix AP (ADR-007).

## Consequences

- kariricode/queue, kariricode/async and kariricode/eventloop require
  `kariricode/async-primitives`.
- kariricode/contract's ADR-004 amendment names `kariricode/async-helper` as
  the `RetryPolicy` implementer and needs the new name.
- Done before the first release, so no alias or deprecation period is
  needed. The base class `AsyncPrimitivesException` of the 4.1 review is
  gone too: exceptions extend the kariricode/exception bases (ADR-007).

## Alternatives Considered

- **kariricode/async-utils.** Rejected: "Utils" is on the same prohibited
  list.
- **Splitting into kariricode/retry, kariricode/pool and so on.** Rejected:
  each piece is small, the three consumers need most of them, and four
  packages would mean four releases for one change to the shared contracts.

## References

- KaririCode Spec V4.3.3, prohibited antipatterns (Manager/Helper/Util).
- ADR-007.
- https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
