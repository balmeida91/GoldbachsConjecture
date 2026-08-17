<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class TextNormalizer
{
    public static function fold(string $value): string
    {
        $value = trim($value);
        $value = mb_strtolower($value, 'UTF-8');
        $value = self::removeAccents($value);
        $value = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    public static function removeAccents(string $value): string
    {
        if (class_exists(\Normalizer::class) && extension_loaded('intl')) {
            $normalized = \Normalizer::normalize($value, \Normalizer::FORM_D);
            if ($normalized !== false) {
                return preg_replace('/\p{Mn}/u', '', $normalized) ?? $normalized;
            }
        }

        $replacements = [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U',
            'ñ' => 'n', 'Ñ' => 'N', 'ü' => 'u', 'Ü' => 'U',
        ];

        return strtr($value, $replacements);
    }

    public static function normalizeElement(string $raw): string
    {
        return self::fold($raw);
    }

    public static function normalizeOperator(string $raw): string
    {
        return self::fold($raw);
    }

    /**
     * @return array{code: ?string, confidence: string}
     */
    public static function inferExternalCode(string $elementRaw): array
    {
        if (preg_match('/^(\d{3,6})\s+(.+)$/u', trim($elementRaw), $matches) === 1) {
            return ['code' => $matches[1], 'confidence' => 'high'];
        }

        return ['code' => null, 'confidence' => 'none'];
    }
}
