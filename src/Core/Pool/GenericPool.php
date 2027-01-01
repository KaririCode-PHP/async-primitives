<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Core\Pool;

use KaririCode\AsyncPrimitives\Contract\HealthChecker;
use KaririCode\AsyncPrimitives\Contract\Pool;
use KaririCode\AsyncPrimitives\Contract\PoolableResource;
use KaririCode\AsyncPrimitives\Core\Clock\SystemClock;
use KaririCode\AsyncPrimitives\Exception\PoolExhaustedException;
use Psr\Clock\ClockInterface;

/**
 * Reuses expensive resources, such as database connections, inside one process and
 * bounds how many are open: lends idle ones first, creates new ones up to maxSize,
 * and fails at once with PoolExhaustedException (1100) beyond it. A resource being
 * opened, checked, reset or closed counts for maxSize too, so the bound also holds
 * when one of those calls suspends a fiber; $size counts only lent and idle ones.
 *
 * A released resource is reset at once, so nothing a borrower left behind
 * (an open transaction and its locks) waits in the idle set; one whose
 * reset() throws is closed instead. acquire() discards idle resources that
 * waited longer than maxIdleTimeSec or fail the health check. A resource is
 * tracked by object identity, and release() or destroy() of one that is not
 * on loan from this pool does nothing — a double release cannot hand one
 * resource to two borrowers.
 *
 * Preconditions: the factory returns a new, ready resource on every call;
 * idle time is measured on the injected PSR-20 clock; nothing is acquired
 * after close().
 *
 * Thread-safety: one process: share it among that process's fibers, never
 * across processes; each resource goes to one borrower at a time.
 *
 * Side effects: acquire() may call the factory and closes the idle resources
 * it discards; release() resets the resource; destroy() and close() close
 * resources, and so does the constructor when the factory fails during the
 * warm-up. Close failures are ignored: the resource is discarded anyway.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Contract\PoolableResource;
 * use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
 * use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
 *
 * $next = 0;
 * $pool = new GenericPool(static function () use (&$next): PoolableResource {
 *     return new class ('db-' . ++$next) implements PoolableResource {
 *         public function __construct(public readonly string $id) {}
 *         public function isHealthy(): bool
 *         {
 *             return true;
 *         }
 *         public function reset(): void {}
 *         public function close(): void {}
 *     };
 * }, new PoolConfiguration(minSize: 2, maxSize: 3, warmupOnCreate: true));
 *
 * $first = $pool->acquire();
 *
 * assert($first->id === 'db-1' && $pool->size === 2);
 * $pool->release($first);
 * $pool->close();
 * assert($pool->size === 0 && $pool->statistics->totalDestroyed === 2);
 * ```
 *
 * References: ADR-010 (Pool lending rules); ADR-006 (Time and Randomness);
 * ADR-007 (Exceptions and the AP code block); HikariCP idleTimeout.
 *
 * @see https://github.com/brettwooldridge/HikariCP
 *
 * @since 4.0.0
 *
 * @template TResource of PoolableResource
 * @implements Pool<TResource>
 *
 * @api
 */
final class GenericPool implements Pool
{
    /** @var \SplQueue<array{TResource, float}> Idle resources with the time they became idle (Unix seconds) */
    private \SplQueue $idle;

    /** @var array<int, TResource> Resources on loan, keyed by spl_object_id() */
    private array $active = [];

    /**
     * Open resources in any state: idle, on loan, or inside a check, a reset or a close. Weak, so the
     * place of one that was lost with an abandoned fiber is free again without a finally on each borrow.
     *
     * @var \WeakMap<object, mixed> Each open resource, with the value of $closings when its factory call began
     */
    private \WeakMap $open;

    /** How often close() has run: a resource that was opened before the last time is closed when it comes back */
    private int $closings = 0;

    /** Factory calls that have not returned yet */
    private int $opening = 0;

    private readonly HealthChecker $healthChecker;

    public readonly PoolStatistics $statistics;

    /**
     * @param \Closure(): TResource $factory Creates new resources on demand
     */
    public function __construct(
        private readonly \Closure $factory,
        private readonly PoolConfiguration $config = new PoolConfiguration(),
        ?HealthChecker $healthChecker = null,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
        $this->idle = new \SplQueue();
        $this->open = new \WeakMap();
        $this->healthChecker = $healthChecker ?? new DefaultHealthChecker();
        $this->statistics = new PoolStatistics();

        if ($this->config->warmupOnCreate) {
            $this->warmup();
        }
    }

    #[\Override]
    public function acquire(): PoolableResource
    {
        $this->statistics->recordAcquisition();

        while (!$this->idle->isEmpty()) {
            [$resource, $idleSince] = $this->idle->dequeue();

            try {
                if ($this->usable($resource, $idleSince)) {
                    return $this->lend($resource);
                }
            } catch (\Throwable $failure) {
                $this->destroyResource($resource);

                throw $failure;
            }

            $this->destroyResource($resource);
        }

        if ($this->open->count() + $this->opening < $this->config->maxSize) {
            return $this->lend($this->createResource());
        }

        $this->statistics->recordExhaustion();

        throw PoolExhaustedException::exhausted($this->config->maxSize, \count($this->active));
    }

    #[\Override]
    public function release(PoolableResource $resource): void
    {
        if (!$this->takeBack($resource)) {
            return;
        }

        $this->statistics->recordRelease();

        try {
            $resource->reset();
        } catch (\Throwable) {
            $this->destroyResource($resource);

            return;
        }

        // The pool may have closed while reset() suspended the fiber
        if ($this->open[$resource] !== $this->closings) {
            $this->destroyResource($resource);

            return;
        }

        $this->idle->enqueue([$resource, $this->now()]);
    }

    #[\Override]
    public function destroy(PoolableResource $resource): void
    {
        if ($this->takeBack($resource)) {
            $this->destroyResource($resource);
        }
    }

    #[\Override]
    public function close(): void
    {
        ++$this->closings;

        // Taken off the loans first: a release() while one of them closes then does nothing
        $lent = $this->active;
        $this->active = [];

        foreach ($lent as $resource) {
            $this->destroyResource($resource);
        }

        while (!$this->idle->isEmpty()) {
            $this->destroyResource($this->idle->dequeue()[0]);
        }
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function warmup(): void
    {
        try {
            for ($i = 0; $i < $this->config->minSize; ++$i) {
                $this->idle->enqueue([$this->createResource(), $this->now()]);
            }
        } catch (\Throwable $failure) {
            // The caller gets no pool to close, so what is open would stay open
            $this->close();

            throw $failure;
        }
    }

    /**
     * @param TResource $resource
     *
     * @return TResource
     */
    private function lend(PoolableResource $resource): PoolableResource
    {
        $this->active[spl_object_id($resource)] = $resource;

        return $resource;
    }

    /** Removes the resource from the loans; false when it was not on loan from this pool. */
    private function takeBack(PoolableResource $resource): bool
    {
        $key = spl_object_id($resource);

        // Two live objects never share an id, so a match is this very resource
        if (!isset($this->active[$key])) {
            return false;
        }

        unset($this->active[$key]);

        return true;
    }

    /** @param TResource $resource */
    private function usable(PoolableResource $resource, float $idleSince): bool
    {
        if ($this->config->maxIdleTimeSec > 0 && $this->now() - $idleSince > (float) $this->config->maxIdleTimeSec) {
            $this->statistics->recordIdleEviction();

            return false;
        }

        if ($this->config->healthCheckOnAcquire && !$this->healthChecker->check($resource)) {
            $this->statistics->recordHealthCheckFailure();

            return false;
        }

        return true;
    }

    /** @return TResource */
    private function createResource(): PoolableResource
    {
        ++$this->opening;
        $closings = $this->closings;

        try {
            $resource = ($this->factory)();
            $this->open[$resource] = $closings;
        } finally {
            // Not in a catch: a suspended fiber that is abandoned only runs its finally blocks
            --$this->opening;
        }

        // Counted after the call: a factory that throws created nothing
        $this->statistics->recordCreation();

        return $resource;
    }

    private function destroyResource(PoolableResource $resource): void
    {
        $this->statistics->recordDestruction();

        try {
            $resource->close();
        } catch (\Throwable) {
            // Best-effort cleanup; resource is being discarded
        } finally {
            unset($this->open[$resource]);
        }
    }

    private function now(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored; Psalm 6 reads a virtual hooked property as one the constructor must set (E-077) */
    public int $activeCount {
        get => \count($this->active);
    }

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored; Psalm 6 reads a virtual hooked property as one the constructor must set (E-077) */
    public int $idleCount {
        get => $this->idle->count();
    }

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored; Psalm 6 reads a virtual hooked property as one the constructor must set (E-077) */
    public int $size {
        get => \count($this->active) + $this->idle->count();
    }
}
