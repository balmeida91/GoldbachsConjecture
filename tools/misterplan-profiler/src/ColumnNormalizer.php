<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class ColumnNormalizer
{
    /** @var array<string, string> */
    public const EXPECTED = [
        'fecha reserva' => 'fecha_reserva',
        'alojamiento' => 'alojamiento',
        'elemento' => 'elemento',
        'id reserva' => 'id_reserva',
        'fecha entrada' => 'fecha_entrada',
        'fecha salida' => 'fecha_salida',
        'noches' => 'noches',
        'cliente' => 'cliente',
        'importe' => 'importe',
        'comision' => 'comision',
        'comisión' => 'comision',
        'estado' => 'estado',
        'pagada' => 'pagada',
        '¿pagada?' => 'pagada',
        'operador' => 'operador',
    ];

    public static function normalize(string $raw): string
    {
        $key = mb_strtolower(trim($raw));
        $key = preg_replace('/\s+/u', ' ', $key) ?? $key;

        return self::EXPECTED[$key] ?? self::slugify($raw);
    }

    public static function slugify(string $raw): string
    {
        $value = mb_strtolower(trim($raw));
        $value = preg_replace('/[^\p{L}\p{N}\s_]/u', '', $value) ?? $value;
        $value = preg_replace('/\s+/u', '_', $value) ?? $value;

        return $value !== '' ? $value : 'unknown_column';
    }

    /** @return list<string> */
    public static function expectedKeys(): array
    {
        return array_values(array_unique(array_values(self::EXPECTED)));
    }
}
