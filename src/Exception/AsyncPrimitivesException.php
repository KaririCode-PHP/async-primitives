<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Exception;

/**
 * Base exception for all AsyncPrimitives errors.
 *
 * Error code ranges:
 *   1000–1099  Retry errors
 *   1100–1199  Pool errors
 *   1200–1299  Timeout errors
 *   1300–1399  Runtime detection errors
 *   1400–1499  Process/signal errors
 *
 * Ecosystem allocation (non-overlapping):
 *   1000–1499  AsyncPrimitives     (this package)
 *   2000–2499  EventLoop       (kariricode/eventloop)
 *   3000–3049  Async           (kariricode/async)
 *   4000–4099  Queue           (kariricode/queue)
 *   7100–7199  CircuitBreaker  (kariricode/circuit-breaker)
 *   8100–8199  EventDispatcher (kariricode/event-dispatcher)
 *   8200–8249  Observability   (kariricode/observability)
 *   8300–8399  RateLimiter     (kariricode/rate-limiter)
 *
 * References: ADR-005 (Package Name).
 *
 * @since 4.0.0
 */
abstract class AsyncPrimitivesException extends \RuntimeException {}
