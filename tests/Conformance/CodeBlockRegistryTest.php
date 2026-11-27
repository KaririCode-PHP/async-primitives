<?php

declare(strict_types=1);

namespace KaririCode\AsyncPrimitives\Tests\Conformance;

use KaririCode\AsyncPrimitives\Exception\AsyncCode;
use KaririCode\Exception\ErrorCodeTable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * AsyncCode against the ecosystem registry of record, CODE-BLOCKS.md of
 * kariricode/exception, read from the installed package (ADR-007).
 */
#[CoversNothing]
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    #[Test]
    public function asyncCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(AsyncCode::class);

        self::assertSame('AP', $table->prefix);
        self::assertSame([1000, 1499], [$table->block->first, $table->block->last]);
    }

    #[Test]
    public function theRegistryGivesThisPackageItsBlockAndPrefix(): void
    {
        $rows = array_values(array_filter(
            file(self::REGISTRY, FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $line): bool => str_contains($line, '| kariricode/async-primitives |'),
        ));

        self::assertCount(1, $rows, 'one block for kariricode/async-primitives');
        self::assertMatchesRegularExpression('/\A\| 1000–1499 \| AP \| kariricode\/async-primitives \| (released|claimed) \|/u', $rows[0]);
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'retry and fallback' => [1000, 1099],
            'resource pools' => [1100, 1199],
            'timeouts' => [1200, 1299],
            'process signals' => [1400, 1449],
            'configuration' => [1450, 1499],
        ];

        foreach (AsyncCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }
    }
}
