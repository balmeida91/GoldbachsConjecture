<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class Profiler
{
    private readonly string $sourceDirectory;

    private readonly HtmlMisterPlanParser $htmlParser;
    private readonly XlsxOoxmlParser $xlsxParser;

    public function __construct(
        string $sourceDirectory,
        private readonly string $outputDirectory,
    ) {
        $this->sourceDirectory = rtrim($sourceDirectory, '/\\');
        $this->htmlParser = new HtmlMisterPlanParser();
        $this->xlsxParser = new XlsxOoxmlParser();
    }

    public function run(): int
    {
        if (!is_dir($this->sourceDirectory)) {
            fwrite(STDERR, "Source directory not found: {$this->sourceDirectory}\n");

            return 1;
        }

        $files = $this->discoverFiles($this->sourceDirectory);
        $totalFiles = count($files);

        $aggregator = new CatalogAggregator($this->sourceDirectory);
        $filesByExtension = [];
        $filesByFormat = [];
        $parsedFiles = 0;
        $emptyFiles = 0;
        $failedFiles = 0;
        $totalRows = 0;
        $filesWithInternalHotelId = 0;
        $filesWithoutInternalHotelId = 0;

        foreach ($files as $index => $absolutePath) {
            $relativePath = ltrim(str_replace($this->sourceDirectory, '', $absolutePath), '/\\');
            $relativePath = str_replace('\\', '/', $relativePath);
            $current = $index + 1;
            fwrite(STDOUT, "[{$current}/{$totalFiles}] {$relativePath}\n");

            $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
            $filesByExtension[$extension] = ($filesByExtension[$extension] ?? 0) + 1;
            $sizeBytes = filesize($absolutePath) ?: 0;

            if ($sizeBytes === 0) {
                $failedFiles++;
                $aggregator->addFileResult([
                    'relative_path' => $relativePath,
                    'extension' => $extension,
                    'size_bytes' => 0,
                ], null, FormatDetector::UNKNOWN);
                $aggregator->addAnomaly([
                    'relative_path' => $relativePath,
                    'severity' => 'error',
                    'code' => 'empty_export',
                    'message' => 'File is empty',
                    'row_number' => '',
                    'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
                ]);
                $filesByFormat[FormatDetector::UNKNOWN] = ($filesByFormat[FormatDetector::UNKNOWN] ?? 0) + 1;
                continue;
            }

            $head = file_get_contents($absolutePath, false, null, 0, 8192) ?: '';
            $detectedFormat = FormatDetector::detect($absolutePath, $head);
            $filesByFormat[$detectedFormat] = ($filesByFormat[$detectedFormat] ?? 0) + 1;

            $parseResult = null;

            try {
                if ($detectedFormat === FormatDetector::MISTERPLAN_HTML || $detectedFormat === FormatDetector::GENERIC_HTML) {
                    $content = file_get_contents($absolutePath);
                    if ($content === false) {
                        throw new \RuntimeException('Unable to read file');
                    }

                    $redetected = FormatDetector::detect($absolutePath, $content);
                    if ($redetected === FormatDetector::GENERIC_HTML) {
                        $lower = strtolower($content);
                        if (!str_contains($lower, 'fecha reserva') && !str_contains($lower, 'alojamiento')) {
                            $aggregator->addAnomaly([
                                'relative_path' => $relativePath,
                                'severity' => 'info',
                                'code' => 'unclassified_html',
                                'message' => 'Generic HTML without MisterPlan markers',
                                'row_number' => '',
                                'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
                            ]);
                            $failedFiles++;
                            $aggregator->addFileResult([
                                'relative_path' => $relativePath,
                                'extension' => $extension,
                                'size_bytes' => $sizeBytes,
                            ], null, $detectedFormat);
                            continue;
                        }
                    }

                    $parseResult = $this->htmlParser->parse($content, $relativePath);
                } elseif ($detectedFormat === FormatDetector::XLSX_OOXML) {
                    $parseResult = $this->xlsxParser->parse($absolutePath, $relativePath);
                } else {
                    $failedFiles++;
                    $aggregator->addAnomaly([
                        'relative_path' => $relativePath,
                        'severity' => 'error',
                        'code' => 'unknown_format',
                        'message' => 'Unable to detect supported format',
                        'row_number' => '',
                        'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
                    ]);
                    $aggregator->addFileResult([
                        'relative_path' => $relativePath,
                        'extension' => $extension,
                        'size_bytes' => $sizeBytes,
                    ], null, $detectedFormat);
                    continue;
                }
            } catch (\Throwable $e) {
                $failedFiles++;
                $aggregator->addAnomaly([
                    'relative_path' => $relativePath,
                    'severity' => 'error',
                    'code' => 'parse_error',
                    'message' => 'Exception during parse: ' . $e->getMessage(),
                    'row_number' => '',
                    'hotel_slug' => FilenameMetadata::extract($relativePath)['folder_hotel_slug'],
                ]);
                $aggregator->addFileResult([
                    'relative_path' => $relativePath,
                    'extension' => $extension,
                    'size_bytes' => $sizeBytes,
                ], null, $detectedFormat);
                continue;
            }

            if ($parseResult->parseStatus === 'failed') {
                $failedFiles++;
            } else {
                $parsedFiles++;
                $rowCount = count($parseResult->rows);
                $totalRows += $rowCount;
                if ($rowCount === 0) {
                    $emptyFiles++;
                }
            }

            if ($parseResult->hasIdCasa) {
                $filesWithInternalHotelId++;
            } else {
                $filesWithoutInternalHotelId++;
            }

            $aggregator->addFileResult([
                'relative_path' => $relativePath,
                'extension' => $extension,
                'size_bytes' => $sizeBytes,
            ], $parseResult, $detectedFormat);
        }

        $aggregator->assignAliasGroups();
        $aggregator->finalizeSummary(
            filesByExtension: $filesByExtension,
            filesByFormat: $filesByFormat,
            totalFiles: $totalFiles,
            parsedFiles: $parsedFiles,
            emptyFiles: $emptyFiles,
            failedFiles: $failedFiles,
            totalRows: $totalRows,
            filesWithInternalHotelId: $filesWithInternalHotelId,
            filesWithoutInternalHotelId: $filesWithoutInternalHotelId,
        );

        $summary = $aggregator->getSummary();
        $writer = new OutputWriter($this->outputDirectory);
        $writer->writeAll($aggregator, $summary);

        $privacy = new PrivacyChecker();
        $privacy->verifyOutputDirectory($this->outputDirectory);

        fwrite(STDOUT, "Profiling complete. Outputs written to {$this->outputDirectory}\n");

        return 0;
    }

    /** @return list<string> */
    private function discoverFiles(string $directory): array
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
        );

        $files = [];
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                continue;
            }
            $ext = strtolower($file->getExtension());
            if (!in_array($ext, ['xlsx', 'html', 'htm'], true)) {
                continue;
            }
            $files[] = $file->getPathname();
        }

        sort($files);

        return $files;
    }
}
