<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use MisterPlanProfiler\ColumnNormalizer;
use MisterPlanProfiler\DateParser;
use MisterPlanProfiler\FormatDetector;
use MisterPlanProfiler\HtmlMisterPlanParser;
use MisterPlanProfiler\MoneyParser;
use MisterPlanProfiler\PrivacyChecker;
use MisterPlanProfiler\Profiler;
use MisterPlanProfiler\TextNormalizer;

$failures = 0;

function assertTrue(bool $condition, string $message): void
{
    global $failures;
    if (!$condition) {
        echo "FAIL: {$message}\n";
        $failures++;
    } else {
        echo "PASS: {$message}\n";
    }
}

function assertEquals(mixed $expected, mixed $actual, string $message): void
{
    assertTrue($expected === $actual, $message . " (expected: " . var_export($expected, true) . ", got: " . var_export($actual, true) . ")");
}

// Unit: format detection
$htmlFixture = file_get_contents(__DIR__ . '/fixtures/s30-reina-victoria/2024-01-15_2024-01-31.xlsx');
assertEquals(
    FormatDetector::MISTERPLAN_HTML,
    FormatDetector::detect('fake.xlsx', $htmlFixture ?: ''),
    'HTML with .xlsx extension detected as misterplan_html_export',
);

$htmlExt = file_get_contents(__DIR__ . '/fixtures/la-plaza/export-marzo.html');
assertEquals(
    FormatDetector::MISTERPLAN_HTML,
    FormatDetector::detect('export.html', $htmlExt ?: ''),
    'HTML with .html extension detected as misterplan_html_export',
);

assertEquals(
    FormatDetector::GENERIC_HTML,
    FormatDetector::detect('page.html', file_get_contents(__DIR__ . '/fixtures/unclassified.html') ?: ''),
    'Unclassified HTML detected as html_generic',
);

assertEquals(
    FormatDetector::UNKNOWN,
    FormatDetector::detect('data.bin', 'random binary data'),
    'Unknown format for non-HTML non-XLSX',
);

// Unit: money parser
assertEquals(MoneyParser::VALID, MoneyParser::classify('298,08'), 'Spanish decimal 298,08 valid');
assertEquals(298.08, MoneyParser::parse('298,08'), 'Spanish decimal parse value');
assertEquals(MoneyParser::VALID, MoneyParser::classify('1.173,52'), 'Spanish thousands decimal valid');
assertEquals(1173.52, MoneyParser::parse('1.173,52'), 'Spanish thousands parse value');
assertEquals(MoneyParser::VALID, MoneyParser::classify('0'), 'Zero amount valid');
assertEquals(MoneyParser::NULL_VALUE, MoneyParser::classify(''), 'Empty amount is null');

// Unit: date parser
$dt = DateParser::parse('20/02/2024');
assertTrue($dt !== null && $dt->format('Y-m-d') === '2024-02-20', 'Valid Spanish date');

// Unit: column normalizer
assertEquals('fecha_reserva', ColumnNormalizer::normalize('Fecha Reserva'), 'Normalize fecha reserva');
assertEquals('pagada', ColumnNormalizer::normalize('¿Pagada?'), 'Normalize pagada column');

// Unit: hidden estado and id attributes
$parser = new HtmlMisterPlanParser();
$result = $parser->parse($htmlFixture ?: '', 's30-reina-victoria/2024-01-15_2024-01-31.xlsx');
assertEquals('ok', $result->parseStatus, 'Valid HTML parse status');
assertEquals(2, count($result->rows), 'Two data rows parsed');
assertTrue($result->hasIdCasa, 'id_casa present');
assertTrue($result->hasIdReserva, 'id_reserva present');
$hiddenStatus = trim((string) ($result->rows[1]['estado'] ?? ''));
assertEquals('CANCELADA', $hiddenStatus, 'Hidden estado with display:none preserved');

// Unit: alias inference
$inferred = TextNormalizer::inferExternalCode('2202 G. MIRÓ AZUL');
assertEquals('2202', $inferred['code'], 'Inferred external code from element');
assertEquals('high', $inferred['confidence'], 'High confidence inference');

$norm1 = TextNormalizer::normalizeElement('2202 G. MIRO AZUL');
$norm2 = TextNormalizer::normalizeElement('2202 G. MIRÓ AZUL');
assertEquals($norm1, $norm2, 'Accent-insensitive element normalization');

// Integration: full profiler on fixtures
$fixturesDir = realpath(__DIR__ . '/fixtures');
$outputDir = sys_get_temp_dir() . '/f5-profile-test-' . getmypid();
@mkdir($outputDir, 0775, true);

$exitCode = (new Profiler($fixturesDir, $outputDir))->run();
assertEquals(0, $exitCode, 'Profiler exits successfully on fixtures');

$summary = json_decode(file_get_contents($outputDir . '/summary.json') ?: '{}', true);
assertTrue(is_array($summary), 'summary.json generated');
assertTrue(($summary['total_files'] ?? 0) >= 6, 'All fixture files discovered');
assertTrue(($summary['parsed_files'] ?? 0) >= 4, 'Most fixtures parsed');
assertTrue(($summary['units_detected'] ?? 0) >= 3, 'Units catalog generated');
assertTrue(($summary['operators_detected'] ?? 0) >= 3, 'Operators catalog generated');
assertTrue(($summary['hotels_detected'] ?? 0) >= 2, 'Hotels catalog generated');

$unitsCsv = file_get_contents($outputDir . '/units.csv') ?: '';
assertTrue(str_contains($unitsCsv, '2202 G. MIRÓ AZUL'), 'Unit raw preserved in units.csv');
assertTrue(str_contains($unitsCsv, '2202 G. MIRO AZUL'), 'Alias variant unit present');

$aliasGroups = array_filter(
    str_getcsv($unitsCsv, "\n"),
    static fn (string $line): bool => str_contains($line, 'alias_group_'),
);
assertTrue(count($aliasGroups) > 0, 'Potential alias groups assigned');

// Privacy check
$privacy = new PrivacyChecker();
assertTrue($privacy->verifyOutputDirectory($outputDir), 'Outputs pass privacy verification');
assertTrue(!str_contains(file_get_contents($outputDir . '/units.csv') ?: '', 'Cliente Sintético'), 'No customer names in units.csv');
assertTrue(!str_contains(file_get_contents($outputDir . '/summary.json') ?: '', 'Cliente Sintético'), 'No customer names in summary.json');

// Empty export
$filesCsv = file_get_contents($outputDir . '/files.csv') ?: '';
assertTrue(str_contains($filesCsv, 'empty-export.xlsx'), 'Empty export file listed');
assertTrue(str_contains($filesCsv, 'prado-sastre/empty-export.xlsx'), 'Empty export relative path');

// Anomalies
$anomaliesCsv = file_get_contents($outputDir . '/anomalies.csv') ?: '';
assertTrue(str_contains($anomaliesCsv, 'night_count_mismatch') || str_contains($anomaliesCsv, 'invalid_money'), 'Quality anomalies detected');
assertTrue(str_contains($anomaliesCsv, 'missing_expected_column') || str_contains($anomaliesCsv, 'unexpected_column'), 'Column anomalies detected');

// Cleanup
array_map('unlink', glob($outputDir . '/*') ?: []);
@rmdir($outputDir);

echo str_repeat('-', 40) . "\n";
if ($failures > 0) {
    echo "Tests failed: {$failures}\n";
    exit(1);
}

echo "All tests passed.\n";
exit(0);
