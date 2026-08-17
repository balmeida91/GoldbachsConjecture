<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class OutputWriter
{
    public function __construct(
        private readonly string $outputDirectory,
    ) {
        if (!is_dir($this->outputDirectory) && !mkdir($this->outputDirectory, 0775, true) && !is_dir($this->outputDirectory)) {
            throw new \RuntimeException('Unable to create output directory: ' . $this->outputDirectory);
        }
    }

    /** @param array<string, mixed> $summary */
    public function writeAll(CatalogAggregator $aggregator, array $summary): void
    {
        file_put_contents(
            $this->outputDirectory . '/summary.json',
            json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL,
        );

        $this->writeCsv('files.csv', [
            'relative_path', 'extension', 'size_bytes', 'detected_format', 'folder_hotel_slug',
            'period_from_filename', 'period_to_filename', 'downloaded_at_from_filename',
            'rows_detected', 'columns_detected_count', 'has_expected_columns', 'has_id_casa',
            'has_id_reserva', 'parse_status', 'warning_count', 'error_count',
        ], $aggregator->getFiles());

        $this->writeCsv('hotels.csv', [
            'folder_slug', 'misterplan_hotel_id', 'hotel_name_raw', 'files_count', 'rows_count',
            'first_seen', 'last_seen', 'name_variants_count', 'status',
        ], $aggregator->getHotels());

        $this->writeCsv('units.csv', [
            'hotel_slug', 'misterplan_hotel_id', 'hotel_name_raw', 'element_raw', 'normalized_element',
            'inferred_external_code', 'first_seen', 'last_seen', 'booking_first_seen', 'booking_last_seen',
            'occurrences', 'files_count', 'potential_alias_group', 'notes',
        ], $aggregator->getUnits());

        $this->writeCsv('operators.csv', [
            'operator_raw', 'normalized_operator', 'occurrences', 'files_count', 'first_seen', 'last_seen',
        ], $aggregator->getOperators());

        $this->writeCsv('statuses.csv', [
            'status_raw', 'normalized_candidate', 'occurrences', 'files_count', 'first_seen', 'last_seen',
        ], $aggregator->getStatuses());

        $this->writeCsv('payment_statuses.csv', [
            'payment_status_raw', 'normalized_candidate', 'occurrences', 'files_count', 'first_seen', 'last_seen',
        ], $aggregator->getPaymentStatuses());

        $this->writeCsv('columns.csv', [
            'column_raw', 'normalized_column', 'files_count', 'first_file', 'last_file', 'expected',
        ], $aggregator->getColumns());

        $this->writeCsv('anomalies.csv', [
            'relative_path', 'severity', 'code', 'message', 'row_number', 'hotel_slug',
        ], $aggregator->getAnomalies());
    }

    /**
     * @param list<string> $headers
     * @param list<array<string, mixed>> $rows
     */
    private function writeCsv(string $filename, array $headers, array $rows): void
    {
        $path = $this->outputDirectory . '/' . $filename;
        $fh = fopen($path, 'wb');
        if ($fh === false) {
            throw new \RuntimeException('Unable to write CSV: ' . $path);
        }

        fputcsv($fh, $headers);
        foreach ($rows as $row) {
            $line = [];
            foreach ($headers as $header) {
                $line[] = $row[$header] ?? '';
            }
            fputcsv($fh, $line);
        }

        fclose($fh);
    }
}
