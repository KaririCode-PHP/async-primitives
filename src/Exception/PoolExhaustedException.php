<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * A pool has every resource it may create in use, so acquire() cannot
 * hand one out; the pool does not wait. $maxSize and $activeCount say how
 * full it was.
 *
 * ARFA 1.3: P5 (back-pressure as a typed failure). Spec V4.3.3: final, a
 * kariricode/contract Runtime failure, built by a named constructor.
 *
 * Preconditions: none.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Contract\PoolableResource;
 * use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
 * use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
 * use KaririCode\AsyncPrimitives\Exception\PoolExhaustedException;
 *
 * $pool = new GenericPool(static fn (): PoolableResource => new class implements PoolableResource {
 *     public string $id = 'db-1';
 *     public function isHealthy(): bool
 *     {
 *         return true;
 *     }
 *     public function reset(): void {}
 *     public function close(): void {}
 * }, new PoolConfiguration(minSize: 0, maxSize: 1));
 * $pool->acquire();
 *
 * try {
 *     $pool->acquire();
 * } catch (PoolExhaustedException $refused) {
 *     assert($refused->activeCount === 1 && $refused->maxSize === 1);
 * }
 *
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Spec V4.3.3 §8.4; ADR-007; ADR-010 (Pool lending
 * rules).
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class PoolExhaustedException extends RuntimeException
{
    private function __construct(AsyncCode $code, string $message, public readonly int $maxSize, public readonly int $activeCount)
    {
        parent::__construct($code, $message);
    }

    public static function exhausted(int $maxSize, int $activeCount): self
    {
        return new self(code: AsyncCode::PoolExhausted, message: sprintf('The pool is exhausted: %d of %d resources are in use.', $activeCount, $maxSize), maxSize: $maxSize, activeCount: $activeCount);
    }
}
