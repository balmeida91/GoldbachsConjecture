<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class ParseResult
{
    /**
     * @param list<array<string, mixed>> $rows
     * @param list<string> $rawColumns
     * @param list<string> $normalizedColumns
     * @param list<array<string, mixed>> $anomalies
     */
    public function __construct(
        public readonly string $parseStatus,
        public readonly array $rows,
        public readonly array $rawColumns,
        public readonly array $normalizedColumns,
        public readonly bool $hasIdCasa,
        public readonly bool $hasIdReserva,
        public readonly int $warningCount,
        public readonly int $errorCount,
        public readonly array $anomalies,
        public readonly ?string $idCasaFileLevel = null,
        public readonly ?string $errorMessage = null,
    ) {
    }
}
