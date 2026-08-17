<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class HtmlMisterPlanParser
{
    public function parse(string $content, string $relativePath): ParseResult
    {
        $anomalies = [];
        $warnings = 0;
        $errors = 0;

        libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $content, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();

        if (!$loaded) {
            return new ParseResult(
                parseStatus: 'failed',
                rows: [],
                rawColumns: [],
                normalizedColumns: [],
                hasIdCasa: false,
                hasIdReserva: false,
                warningCount: 0,
                errorCount: 1,
                anomalies: [[
                    'relative_path' => $relativePath,
                    'severity' => 'error',
                    'code' => 'parse_error',
                    'message' => 'Unable to parse HTML document',
                    'row_number' => '',
                    'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
                ]],
                errorMessage: 'HTML parse failure',
            );
        }

        $tables = $dom->getElementsByTagName('table');
        if ($tables->length === 0) {
            return new ParseResult(
                parseStatus: 'failed',
                rows: [],
                rawColumns: [],
                normalizedColumns: [],
                hasIdCasa: false,
                hasIdReserva: false,
                warningCount: 0,
                errorCount: 1,
                anomalies: [[
                    'relative_path' => $relativePath,
                    'severity' => 'error',
                    'code' => 'parse_error',
                    'message' => 'No HTML table found',
                    'row_number' => '',
                    'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
                ]],
                errorMessage: 'No table',
            );
        }

        /** @var \DOMElement $table */
        $table = $tables->item(0);
        $headerInfo = $this->extractHeaders($table);
        $rawColumns = $headerInfo['raw'];
        $normalizedColumns = $headerInfo['normalized'];
        $columnIndex = $headerInfo['index_map'];

        $hasIdCasa = $this->documentHasAttribute($dom, 'id_casa');
        $hasIdReserva = $this->documentHasAttribute($dom, 'id_reserva');
        $fileIdCasa = $this->findDocumentAttributeValue($dom, 'id_casa');

        $rows = [];
        $rowNumber = 0;
        $reservationIdsInFile = [];
        $duplicateReservationCount = 0;

        foreach ($table->getElementsByTagName('tr') as $tr) {
            if (!$tr instanceof \DOMElement) {
                continue;
            }

            if ($this->isHeaderRow($tr, $rawColumns)) {
                continue;
            }

            $cells = $this->extractCells($tr);
            if ($this->isEmptyRow($cells)) {
                continue;
            }

            $rowNumber++;
            $record = $this->mapRow($tr, $cells, $columnIndex, $rawColumns);
            $record['_row_number'] = $rowNumber;

            $resId = $record['id_reserva'] ?? null;
            if ($resId !== null && $resId !== '') {
                $key = (string) $resId;
                if (isset($reservationIdsInFile[$key])) {
                    $duplicateReservationCount++;
                    $anomalies[] = [
                        'relative_path' => $relativePath,
                        'severity' => 'warning',
                        'code' => 'duplicate_reservation_id_within_file',
                        'message' => 'Duplicate reservation id within file',
                        'row_number' => (string) $rowNumber,
                        'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
                    ];
                    $warnings++;
                }
                $reservationIdsInFile[$key] = true;
            }

            $rows[] = $record;
        }

        if ($rowNumber === 0) {
            $anomalies[] = [
                'relative_path' => $relativePath,
                'severity' => 'info',
                'code' => 'empty_export',
                'message' => 'Valid structure but zero reservation rows',
                'row_number' => '',
                'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
            ];
            $warnings++;
        }

        $expectedKeys = ColumnNormalizer::expectedKeys();
        $missing = array_diff($expectedKeys, $normalizedColumns);
        foreach ($missing as $missingKey) {
            $anomalies[] = [
                'relative_path' => $relativePath,
                'severity' => 'warning',
                'code' => 'missing_expected_column',
                'message' => 'Missing expected column: ' . $missingKey,
                'row_number' => '',
                'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
            ];
            $warnings++;
        }

        foreach ($normalizedColumns as $col) {
            if (!in_array($col, $expectedKeys, true)) {
                $anomalies[] = [
                    'relative_path' => $relativePath,
                    'severity' => 'info',
                    'code' => 'unexpected_column',
                    'message' => 'Unexpected column: ' . $col,
                    'row_number' => '',
                    'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
                ];
                $warnings++;
            }
        }

        if (!$hasIdCasa) {
            $anomalies[] = [
                'relative_path' => $relativePath,
                'severity' => 'info',
                'code' => 'missing_id_casa',
                'message' => 'No id_casa attribute detected in file',
                'row_number' => '',
                'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
            ];
            $warnings++;
        }

        return new ParseResult(
            parseStatus: 'ok',
            rows: $rows,
            rawColumns: $rawColumns,
            normalizedColumns: $normalizedColumns,
            hasIdCasa: $hasIdCasa,
            hasIdReserva: $hasIdReserva,
            warningCount: $warnings,
            errorCount: $errors,
            anomalies: $anomalies,
            idCasaFileLevel: $fileIdCasa,
        );
    }

    /**
     * @return array{raw: list<string>, normalized: list<string>, index_map: array<string, int>}
     */
    private function extractHeaders(\DOMElement $table): array
    {
        $raw = [];
        $normalized = [];
        $indexMap = [];

        foreach ($table->getElementsByTagName('tr') as $tr) {
            if (!$tr instanceof \DOMElement) {
                continue;
            }

            $cells = $this->extractHeaderCells($tr);
            if ($cells === []) {
                continue;
            }

            $candidateNormalized = array_map(
                static fn (string $c): string => ColumnNormalizer::normalize($c),
                $cells,
            );

            $matches = count(array_intersect($candidateNormalized, ColumnNormalizer::expectedKeys()));
            if ($matches >= 3) {
                foreach ($cells as $idx => $cell) {
                    $raw[] = $cell;
                    $norm = ColumnNormalizer::normalize($cell);
                    $normalized[] = $norm;
                    $indexMap[$norm] = $idx;
                }
                break;
            }
        }

        return ['raw' => $raw, 'normalized' => $normalized, 'index_map' => $indexMap];
    }

    /** @return list<string> */
    private function extractHeaderCells(\DOMElement $tr): array
    {
        $cells = [];
        foreach ($tr->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            if (!in_array(strtolower($child->tagName), ['th', 'td'], true)) {
                continue;
            }
            $text = trim(html_entity_decode($child->textContent ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($text !== '') {
                $cells[] = $text;
            }
        }

        return $cells;
    }

    /** @param list<string> $rawColumns */
    private function isHeaderRow(\DOMElement $tr, array $rawColumns): bool
    {
        $cells = $this->extractHeaderCells($tr);
        if ($cells === [] || $rawColumns === []) {
            return false;
        }

        $normalizedCells = array_map(
            static fn (string $c): string => ColumnNormalizer::normalize($c),
            $cells,
        );
        $normalizedHeaders = array_map(
            static fn (string $c): string => ColumnNormalizer::normalize($c),
            $rawColumns,
        );

        return $normalizedCells === $normalizedHeaders;
    }

    /** @return list<string> */
    private function extractCells(\DOMElement $tr): array
    {
        $cells = [];
        foreach ($tr->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            if (!in_array(strtolower($child->tagName), ['th', 'td'], true)) {
                continue;
            }

            $style = strtolower($child->getAttribute('style'));
            $class = strtolower($child->getAttribute('class'));
            $hidden = str_contains($style, 'display:none') || str_contains($style, 'display: none')
                || str_contains($class, 'hidden');

            $text = trim(html_entity_decode($child->textContent ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($hidden && $text === '') {
                $text = trim(html_entity_decode($child->textContent ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }

            $cells[] = $text;
        }

        return $cells;
    }

    /** @param list<string> $cells @param array<string, int> $columnIndex @param list<string> $rawColumns */
    private function mapRow(\DOMElement $tr, array $cells, array $columnIndex, array $rawColumns): array
    {
        $record = [];
        foreach ($columnIndex as $norm => $idx) {
            $record[$norm] = $cells[$idx] ?? '';
        }

        foreach (['id_casa', 'id_reserva'] as $attr) {
            if ($tr->hasAttribute($attr)) {
                $record[$attr] = trim($tr->getAttribute($attr));
            }
        }

        foreach ($tr->getElementsByTagName('td') as $td) {
            if (!$td instanceof \DOMElement) {
                continue;
            }
            foreach (['id_casa', 'id_reserva'] as $attr) {
                if ($td->hasAttribute($attr) && empty($record[$attr])) {
                    $record[$attr] = trim($td->getAttribute($attr));
                }
            }
        }

        return $record;
    }

    /** @param list<string> $cells */
    private function isEmptyRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (trim($cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function documentHasAttribute(\DOMDocument $dom, string $attr): bool
    {
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query('//*[@' . $attr . ']');

        return $nodes !== false && $nodes->length > 0;
    }

    private function findDocumentAttributeValue(\DOMDocument $dom, string $attr): ?string
    {
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query('//*[@' . $attr . ']');
        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        $node = $nodes->item(0);
        if ($node instanceof \DOMElement) {
            $value = trim($node->getAttribute($attr));

            return $value !== '' ? $value : null;
        }

        return null;
    }
}
