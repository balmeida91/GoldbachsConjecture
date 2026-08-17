<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class PrivacyChecker
{
    /** @var list<string> */
    private const FORBIDDEN_DATA_HEADERS = [
        'cliente',
        'customer_name',
        'nombre',
    ];

    public function verifyOutputDirectory(string $outputDirectory): bool
    {
        $files = glob($outputDirectory . '/*') ?: [];
        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }

            $basename = basename($file);
            $content = file_get_contents($file);
            if ($content === false) {
                continue;
            }

            if ($basename === 'columns.csv') {
                continue;
            }

            if (str_ends_with($basename, '.csv')) {
                $this->assertCsvHasNoCustomerDataColumn($content, $basename);
            }

            if ($basename === 'summary.json') {
                continue;
            }

            if (str_contains($content, 'Cliente')) {
                throw new \RuntimeException('Privacy violation: "Cliente" found in ' . $basename);
            }

            foreach (self::FORBIDDEN_DATA_HEADERS as $forbidden) {
                if (preg_match('/^' . preg_quote($forbidden, '/') . ',/im', $content) === 1) {
                    throw new \RuntimeException('Privacy violation: forbidden data header in ' . $basename);
                }
            }
        }

        return true;
    }

    private function assertCsvHasNoCustomerDataColumn(string $content, string $basename): void
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($content)) ?: [];
        if ($lines === []) {
            return;
        }

        $headers = str_getcsv($lines[0]);
        foreach ($headers as $header) {
            $normalized = mb_strtolower(trim($header));
            if (in_array($normalized, self::FORBIDDEN_DATA_HEADERS, true)) {
                throw new \RuntimeException('Privacy violation: customer data column in ' . $basename);
            }
        }
    }
}
