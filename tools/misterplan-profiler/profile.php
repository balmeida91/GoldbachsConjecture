#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use MisterPlanProfiler\Profiler;

if ($argc < 2) {
    fwrite(STDERR, "Usage: php profile.php <source-directory> [--output=path]\n");
    exit(1);
}

$sourceDirectory = $argv[1];
$outputDirectory = dirname(__DIR__, 2) . '/var/f5-profile';

foreach (array_slice($argv, 2) as $arg) {
    if (str_starts_with($arg, '--output=')) {
        $outputDirectory = substr($arg, strlen('--output='));
    }
}

$realSource = realpath($sourceDirectory);
if ($realSource === false) {
    fwrite(STDERR, "Source path does not exist: {$sourceDirectory}\n");
    exit(1);
}

$realOutput = $outputDirectory;
if (is_dir($outputDirectory)) {
    $resolved = realpath($outputDirectory);
    if ($resolved !== false) {
        $realOutput = $resolved;
    }
} else {
    $parent = realpath(dirname($outputDirectory));
    if ($parent !== false) {
        $realOutput = $parent . DIRECTORY_SEPARATOR . basename($outputDirectory);
    }
}

if (str_starts_with($realOutput, $realSource)) {
    fwrite(STDERR, "Output directory must be outside source directory.\n");
    exit(1);
}

exit((new Profiler($realSource, $outputDirectory))->run());
