<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class FilenameMetadata
{
    /**
     * @return array{folder_hotel_slug: string, period_from: string, period_to: string, downloaded_at: string}
     */
    public static function extract(string $relativePath): array
    {
        $parts = explode('/', str_replace('\\', '/', $relativePath));
        $folderSlug = count($parts) > 1 ? $parts[0] : '';
        $basename = pathinfo(end($parts), PATHINFO_FILENAME);

        $periodFrom = '';
        $periodTo = '';
        $downloadedAt = '';

        if (preg_match('/(\d{4}[-_]\d{2}[-_]\d{2}).*?(\d{4}[-_]\d{2}[-_]\d{2})/u', $basename, $m) === 1) {
            $periodFrom = self::normalizeDateToken($m[1]);
            $periodTo = self::normalizeDateToken($m[2]);
        } elseif (preg_match('/(\d{4}-\d{2})/u', $basename, $m) === 1) {
            $periodFrom = $m[1] . '-01';
        }

        if (preg_match('/(?:descargado|download|dl)[-_]?(\d{4}[-_]\d{2}[-_]\d{2})/iu', $basename, $m) === 1) {
            $downloadedAt = self::normalizeDateToken($m[1]);
        }

        return [
            'folder_hotel_slug' => $folderSlug,
            'period_from' => $periodFrom,
            'period_to' => $periodTo,
            'downloaded_at' => $downloadedAt,
        ];
    }

    private static function normalizeDateToken(string $token): string
    {
        $token = str_replace('_', '-', $token);

        return $token;
    }
}
