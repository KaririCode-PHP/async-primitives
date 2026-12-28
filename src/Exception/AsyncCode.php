<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

/**
 * The error codes of kariricode/async-primitives: block 1000–1499 of the
 * ecosystem registry under the prefix AP, so a log line that starts with
 * `[AP_1100]` names this package and one failure. The layout follows the
 * modules:
 *
 *     1000–1099  retry and fallback
 *     1100–1199  resource pools
 *     1200–1299  timeouts
 *     1300–1399  reserved for runtime detection
 *     1400–1449  process signals
 *     1450–1499  configuration
 *
 * Preconditions: a code is stable API (registry rule 4). A case is never
 * renumbered and a retired value is never reused.
 *
 * Thread-safety: enum cases are immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AsyncPrimitives\Exception\AsyncCode;
 *
 * $code = AsyncCode::PoolExhausted;
 *
 * assert($code->value === 1100);
 * assert(AsyncCode::prefix() === 'AP');
 * assert(AsyncCode::tryFrom(1200) === AsyncCode::TimeoutExceeded);
 * ```
 *
 * References: KaririCode Spec V4.3.3 §8.4; kariricode/exception ErrorCode
 * and CODE-BLOCKS.md; ADR-007.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
enum AsyncCode: int implements ErrorCode
{
    case RetryFailed = 1000;
    case FallbacksFailed = 1001;

    case PoolExhausted = 1100;

    case TimeoutExceeded = 1200;
    case CompletedLate = 1201;

    case SignalRegistrationFailed = 1400;

    case InvalidConfiguration = 1450;

    #[\Override]
    public static function prefix(): string
    {
        return 'AP';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(1000, 1499);
    }
}
