<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class FormatDetector
{
    public const MISTERPLAN_HTML = 'misterplan_html_export';
    public const GENERIC_HTML = 'html_generic';
    public const XLSX_OOXML = 'xlsx_ooxml';
    public const UNKNOWN = 'unknown';

    public static function detect(string $path, string $head): string
    {
        $trimmed = ltrim($head);

        if (str_starts_with($trimmed, 'PK')) {
            return self::XLSX_OOXML;
        }

        $lower = strtolower(substr($trimmed, 0, 4096));

        if (str_contains($lower, '<html') || str_contains($lower, '<table') || str_contains($lower, '<!doctype html')) {
            if (self::looksLikeMisterPlan($lower)) {
                return self::MISTERPLAN_HTML;
            }

            return self::GENERIC_HTML;
        }

        return self::UNKNOWN;
    }

    private static function looksLikeMisterPlan(string $lower): bool
    {
        $markers = [
            'fecha reserva',
            'alojamiento',
            'elemento',
            'id reserva',
            'misterplan',
            'id_casa',
            'id_reserva',
        ];

        foreach ($markers as $marker) {
            if (str_contains($lower, $marker)) {
                return true;
            }
        }

        return false;
    }
}
