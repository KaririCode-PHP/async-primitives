# ADR-014 — The Constructors Two Exceptions Inherited Stay Public until 6.0.0

**Status:** Accepted; amends ADR-013 (decisions 1 and 2)
**Date:** 2026-12-17

## Context

ADR-013 gave `InvalidConfigurationException` and `ProcessSignalException`
private constructors in 5.1.0. In 5.0.0 both classes declared no
constructor, so `new InvalidConfigurationException($code, $message)`
reached the public constructor of their `kariricode/exception` base, and
5.1.0 broke that call inside 5.x. KaririCode Specification 4.8.1 §32.3
deprecates an `@api` element in a minor release and removes it in the next
major, and `kariricode/exception` asks the same of a class that inherited
its base's public constructor: declare it with
`@deprecated <version> Private in <next major>` in the next minor release
and make it private in the next major (its SPEC-001 §4 and ADR-006).

## Decision

1. In 5.1.1 `InvalidConfigurationException` and `ProcessSignalException`
   declare the constructor of their base,
   `__construct(ErrorCode $errorCode, string $message, ?Throwable $previous = null)`,
   with `@deprecated 5.1.1 Private in 6.0.0`; 6.0.0 makes it private.
2. The named constructors build the exception through it and then set the
   typed data, which stays `public private(set)`: `$field` is empty and
   `$signal` is 0 when the deprecated constructor built the exception.
3. `ExceptionShapeTest` lists the two classes among those whose public
   constructor stays until the next major release, and the specification
   test lets a deprecated constructor stand beside the named constructors.

## Consequences

- A 5.0 caller that builds either exception with `new` works again, with a
  deprecation.
- Messages, codes and the named constructors do not change.

## Alternatives Considered

- **Keep the private constructors.** Rejected: a 5.0 caller of `new`
  breaks inside 5.x.
- **Deprecate without a release until 6.0.0.** Rejected: 5.1.0 is published
  with the break, and a patch release is the only way to undo it within
  5.x.

## References

- KaririCode Specification 4.8.1 §8.4, §32.3, §33.
- `kariricode/exception` SPEC-001 §4; its ADR-006, the shape of a failure
  class.
- ADR-007, ADR-013.
