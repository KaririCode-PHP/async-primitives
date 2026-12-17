<?php

declare(strict_types=1);

/*
 * The workload of the lane async-pool, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): an application that pools its
 * connections borrows one for each request it serves, so GenericPool::acquire()
 * and release() are on the request path. Devkit passes the number of passes in
 * $argv[1] and counts the instructions of one steady pass. A pass borrows and
 * returns a resource 1,000 times from a pool of at most 10, with the health
 * check on acquire and a clock that does not move; it reads every resource it
 * borrows (E-094), and a run whose count differs from the expected one fails
 * (ADR-013).
 */

use KaririCode\AsyncPrimitives\Contract\PoolableResource;
use KaririCode\AsyncPrimitives\Core\Pool\GenericPool;
use KaririCode\AsyncPrimitives\Core\Pool\PoolConfiguration;
use Psr\Clock\ClockInterface;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// pool, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_BORROWS = 1_000;

final readonly class LaneClock implements ClockInterface
{
    private DateTimeImmutable $instant;

    public function __construct()
    {
        $this->instant = new DateTimeImmutable('@1797465600');
    }

    public function now(): DateTimeImmutable
    {
        return $this->instant;
    }
}

final class LaneConnection implements PoolableResource
{
    public int $uses = 0;

    public function __construct(public readonly string $id) {}

    public function isHealthy(): bool
    {
        return true;
    }

    public function reset(): void {}

    public function close(): void {}
}

$passes = (int) ($argv[1] ?? 1);

$opened = 0;
$pool = new GenericPool(
    factory: static function () use (&$opened): LaneConnection {
        return new LaneConnection('connection-' . ++$opened);
    },
    config: new PoolConfiguration(minSize: 2, maxSize: 10),
    clock: new LaneClock(),
);

$uses = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    for ($borrow = 0; $borrow < LANE_BORROWS; ++$borrow) {
        $connection = $pool->acquire();
        if ($connection instanceof LaneConnection) {
            ++$connection->uses;
            ++$uses;
        }
        $pool->release($connection);
    }
}

if ($uses !== $passes * LANE_BORROWS) {
    fwrite(STDERR, sprintf("The lane borrowed %d of %d connections.\n", $uses, $passes * LANE_BORROWS));
    exit(1);
}
