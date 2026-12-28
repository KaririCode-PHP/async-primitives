<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Promise;

use KaririCode\AsyncPrimitives\Exception\RetryFailedException;

/**
 * Tries the primary operation, then each fallback in order, and returns the
 * first result; unlike a retry, each fallback is a different way to get the
 * answer (a mirror, a cache, a default).
 *
 * Preconditions: every operation returns the same kind of result; any
 * \Throwable moves on to the next operation, so keep programming errors out
 * of the chain.
 *
 * Thread-safety: stateless.
 *
 * Side effects: runs operations until one succeeds; each failed one may have
 * acted before failing.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Core\Promise\PromiseFallback;
 *
 * $down = static fn (): float => throw new \RuntimeException('rate service down');
 *
 * $rate = PromiseFallback::withFallbacks($down, [
 *     $down,                         // the mirror
 *     static fn (): float => 5.40,   // the last known rate
 * ]);
 *
 * assert($rate === 5.40);
 * ```
 *
 * References: ADR-007 (Exceptions and the AP code block); ADR-003
 * (callables, not promise types); Nygard, Release It! (2nd ed.), ch. 5;
 * Polly's fallback strategy.
 *
 * @see https://github.com/App-vNext/Polly
 *
 * @since 4.0.0
 *
 * @api
 */
final class PromiseFallback
{
    /**
     * Execute the primary callable, falling back through alternatives on failure.
     *
     * @template TResult
     *
     * @param callable(): TResult       $primary
     * @param list<callable(): TResult> $fallbacks
     *
     * @return TResult
     *
     * @throws RetryFailedException When every operation failed; the last failure is its previous
     */
    public static function withFallbacks(callable $primary, array $fallbacks): mixed
    {
        $lastFailure = null;
        $operations = [$primary, ...$fallbacks];

        foreach ($operations as $operation) {
            try {
                return $operation();
            } catch (\Throwable $failure) {
                $lastFailure = $failure;
            }
        }

        throw RetryFailedException::allFallbacksFailed(\count($operations), $lastFailure);
    }
}
