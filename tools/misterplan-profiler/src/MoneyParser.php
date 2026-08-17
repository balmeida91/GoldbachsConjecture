<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class MoneyParser
{
    public const VALID = 'valid';
    public const INVALID = 'invalid';
    public const NULL_VALUE = 'null';

    public static function classify(?string $value): string
    {
        if ($value === null) {
            return self::NULL_VALUE;
        }

        $value = trim($value);
        if ($value === '') {
            return self::NULL_VALUE;
        }

        return self::parse($value) !== null ? self::VALID : self::INVALID;
    }

    public static function parse(?string $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $normalized = str_replace([' ', '€'], '', $value);

        if (preg_match('/^\d+,\d{1,2}$/', $normalized) === 1) {
            $normalized = str_replace(',', '.', $normalized);

            return (float) $normalized;
        }

        if (preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$/', $normalized) === 1) {
            $normalized = str_replace('.', '', $normalized);
            $normalized = str_replace(',', '.', $normalized);

            return (float) $normalized;
        }

        if (preg_match('/^\d+(?:\.\d{1,2})?$/', $normalized) === 1) {
            return (float) $normalized;
        }

        if ($normalized === '0' || $normalized === '0,00' || $normalized === '0.00') {
            return 0.0;
        }

        return null;
    }
}
