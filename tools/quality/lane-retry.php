<?php

declare(strict_types=1);

/*
 * The workload of the lane async-retry, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): a service client wraps each remote call
 * it makes for a request in RetryExecutor::execute(), so the path of a call
 * that succeeds at once is on the request path. Devkit passes the number of
 * passes in $argv[1] and counts the instructions of one steady pass. A pass
 * runs 1,000 operations that succeed on their first attempt, under an
 * exponential backoff that never waits; it reads every result (E-094), and a
 * run whose total differs from the expected one fails (ADR-013).
 */

use KaririCode\AsyncPrimitives\Core\Retry\ExponentialBackoff;
use KaririCode\AsyncPrimitives\Core\Retry\RetryExecutor;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// executor, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_CALLS = 1_000;

$passes = (int) ($argv[1] ?? 1);

$retries = new RetryExecutor(new ExponentialBackoff());
$operations = [];
for ($index = 0; $index < LANE_CALLS; ++$index) {
    $operations[] = static fn(): int => $index;
}

$sum = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($operations as $operation) {
        $result = $retries->execute($operation);
        $sum += is_int($result) ? $result : 0;
    }
}

// The results 0 to 999 add up to 499,500.
if ($sum !== $passes * 499_500) {
    fwrite(STDERR, sprintf("The lane read a total of %d in %d passes.\n", $sum, $passes));
    exit(1);
}
