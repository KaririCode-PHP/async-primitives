# SPEC-001: KaririCode\AsyncPrimitives V4.0

**Version:** 4.0.0  
**ARFA:** 1.3  
**Quality Directive:** V4.0  

## 1. Purpose

Shared async utilities consumed by 7+ ecosystem components.
Eliminates retry/pool/timeout duplication that existed across
Async, Queue, and EventLoop.

## 2. Modules

| Module      | Files | Purpose                                   |
|-------------|-------|-------------------------------------------|
| Contract    | 8     | Interfaces: retry, pool, runtime, metrics |
| Retry       | 7     | Backoff strategies + executor             |
| Pool        | 4     | Generic resource pool + health checking   |
| Promise     | 3     | Timeout, fallback, retry wrappers         |
| EventLoop   | 2     | Runtime detection + native fallback       |
| Timeout     | 2     | Configurable timeout executor             |
| Monitor     | 4     | Latency (P50/P95/P99), throughput, metrics|
| Process     | 3     | Signal handling, worker loop, shutdown    |
| Integration | 1     | ARFA bridge facade                        |
| Exception   | 6     | Typed exception hierarchy                 |

**Total:** 40 source files

## 3. ARFA 1.3 Principle Mapping

| Principle | Implementation                                    |
|-----------|---------------------------------------------------|
| P1        | Immutable configs (readonly), immutable snapshots  |
| P2        | Composable retry → timeout → fallback chains       |
| P3        | Adaptive: JitteredBackoff, pool health checks      |
| P4        | RuntimeRegistry abstracts Swoole/Revolt/Native     |
| P5        | InMemoryMetricsCollector on every operation         |

## 4. Error Code Ranges

| Range       | Module   |
|-------------|----------|
| 1000–1099   | Retry    |
| 1100–1199   | Pool     |
| 1200–1299   | Timeout  |
| 1300–1399   | Runtime  |
| 1400–1499   | Process  |

## 5. Complexity

| Operation               | Time       | Space   |
|-------------------------|------------|---------|
| RetryExecutor.execute   | O(n)       | O(1)    |
| GenericPool.acquire     | O(k)       | O(n)    |
| LatencyTracker.p95      | O(N log N) | O(N)    |
| ThroughputCalculator    | O(n)       | O(n)    |

Where n = attempts, k = unhealthy resources skipped, N = reservoir size.

## 6. Ecosystem Consumers

| Consumer           | Uses                          |
|--------------------|-------------------------------|
| KaririCode\Async   | PromiseRetry, PromiseTimeout  |
| KaririCode\Queue   | RetryExecutor, GenericPool    |
| KaririCode\EventLoop | RuntimeRegistry, TimerManager|
| KaririCode\SSE     | RetryExecutor, GenericPool    |
| KaririCode\gRPC    | RetryExecutor, GenericPool    |
| KaririCode\WebSocket | GenericPool, HealthChecker  |
| KaririCode\Observability | InMemoryMetricsCollector |
