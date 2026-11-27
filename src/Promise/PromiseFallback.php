<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Promise;

use KaririCode\AsyncPrimitives\Exception\RetryFailedException;

/**
 * Fallback chain: try the primary operation, then each fallback in
 * order until one succeeds or all are exhausted.
 *
 * Differs from retry (same operation, multiple attempts) in that
 * each fallback is a distinct alternative implementation.
 *
 * Example:
 *
 *     use KaririCode\AsyncPrimitives\Promise\PromiseFallback;
 *
 *     $rates = PromiseFallback::withFallbacks(
 *         static fn (): array => $primary->fetchRates(),
 *         [static fn (): array => $mirror->fetchRates(), static fn (): array => $cache->lastKnownRates()],
 *     ); // RetryFailedException when every option failed
 *
 * @since 4.0.0
 */
final class PromiseFallback
{
    /**
     * Execute the primary callable, falling back through alternatives on failure.
     *
     * @template TResult
     *
     * @param callable(): TResult          $primary
     * @param list<callable(): TResult>    $fallbacks
     *
     * @return TResult
     *
     * @throws \RuntimeException When all alternatives are exhausted
     */
    public static function withFallbacks(callable $primary, array $fallbacks): mixed
    {
        $lastException = null;

        $operations = [$primary, ...$fallbacks];

        foreach ($operations as $operation) {
            try {
                return $operation();
            } catch (\Throwable $throwable) {
                $lastException = $throwable;
            }
        }

        throw RetryFailedException::allFallbacksFailed(\count($operations), $lastException);
    }
}
