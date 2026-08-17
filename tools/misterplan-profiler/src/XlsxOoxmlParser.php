<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class XlsxOoxmlParser
{
    public function parse(string $path, string $relativePath): ParseResult
    {
        if (!class_exists(\ZipArchive::class)) {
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
                    'message' => 'Zip extension not available for XLSX parsing',
                    'row_number' => '',
                    'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
                ]],
                errorMessage: 'Zip missing',
            );
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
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
                    'message' => 'Unable to open XLSX archive',
                    'row_number' => '',
                    'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
                ]],
                errorMessage: 'Zip open failed',
            );
        }

        $sharedStrings = $this->loadSharedStrings($zip);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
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
                    'message' => 'sheet1.xml not found in XLSX',
                    'row_number' => '',
                    'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
                ]],
                errorMessage: 'Missing sheet',
            );
        }

        return $this->parseSheetXml($sheetXml, $sharedStrings, $relativePath);
    }

    /** @return list<string> */
    private function loadSharedStrings(\ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $strings = [];
        foreach ($dom->getElementsByTagName('si') as $si) {
            $text = '';
            foreach ($si->getElementsByTagName('t') as $t) {
                $text .= $t->textContent ?? '';
            }
            $strings[] = $text;
        }

        return $strings;
    }

    /** @param list<string> $sharedStrings */
    private function parseSheetXml(string $sheetXml, array $sharedStrings, string $relativePath): ParseResult
    {
        $dom = new \DOMDocument();
        $dom->loadXML($sheetXml);
        $rowsByIndex = [];

        foreach ($dom->getElementsByTagName('row') as $rowEl) {
            if (!$rowEl instanceof \DOMElement) {
                continue;
            }
            $rowIndex = (int) $rowEl->getAttribute('r');
            $cells = [];
            foreach ($rowEl->getElementsByTagName('c') as $cell) {
                if (!$cell instanceof \DOMElement) {
                    continue;
                }
                $ref = $cell->getAttribute('r');
                $colLetters = preg_replace('/\d+/', '', $ref) ?? 'A';
                $colIndex = $this->columnLettersToIndex($colLetters);
                $value = '';
                $type = $cell->getAttribute('t');
                $vNode = $cell->getElementsByTagName('v')->item(0);
                if ($vNode !== null) {
                    $raw = $vNode->textContent ?? '';
                    $value = $type === 's' ? ($sharedStrings[(int) $raw] ?? '') : $raw;
                }
                $cells[$colIndex] = $value;
            }
            if ($cells !== []) {
                ksort($cells);
                $rowsByIndex[$rowIndex] = array_values($cells);
            }
        }

        ksort($rowsByIndex);
        $tableRows = array_values($rowsByIndex);
        if ($tableRows === []) {
            return new ParseResult(
                parseStatus: 'ok',
                rows: [],
                rawColumns: [],
                normalizedColumns: [],
                hasIdCasa: false,
                hasIdReserva: false,
                warningCount: 1,
                errorCount: 0,
                anomalies: [[
                    'relative_path' => $relativePath,
                    'severity' => 'info',
                    'code' => 'empty_export',
                    'message' => 'XLSX sheet has no rows',
                    'row_number' => '',
                    'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
                ]],
            );
        }

        $rawColumns = $tableRows[0];
        $normalizedColumns = array_map(
            static fn (string $c): string => ColumnNormalizer::normalize($c),
            $rawColumns,
        );
        $indexMap = [];
        foreach ($normalizedColumns as $idx => $norm) {
            $indexMap[$norm] = $idx;
        }

        $rows = [];
        $rowNumber = 0;
        foreach (array_slice($tableRows, 1) as $cells) {
            if ($this->isEmptyRow($cells)) {
                continue;
            }
            $rowNumber++;
            $record = [];
            foreach ($indexMap as $norm => $idx) {
                $record[$norm] = $cells[$idx] ?? '';
            }
            $record['_row_number'] = $rowNumber;
            $rows[] = $record;
        }

        return new ParseResult(
            parseStatus: 'ok',
            rows: $rows,
            rawColumns: $rawColumns,
            normalizedColumns: $normalizedColumns,
            hasIdCasa: false,
            hasIdReserva: false,
            warningCount: 0,
            errorCount: 0,
            anomalies: [],
        );
    }

    private function columnLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    /** @param list<string> $cells */
    private function isEmptyRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
