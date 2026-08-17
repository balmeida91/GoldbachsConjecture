<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class KnownHotels
{
    /** @var array<string, string> */
    public const IDS = [
        '580392' => 'S30 Reina Victoria',
        '581286' => 'Prado Sastre',
        '582165' => 'La Plaza',
        '582720' => 'Velázquez',
        '583819' => 'Mercado',
        '584632' => 'La Plaza 2',
    ];

    public static function status(?string $idCasa): string
    {
        if ($idCasa === null || $idCasa === '') {
            return 'unknown_hotel';
        }

        return isset(self::IDS[$idCasa]) ? 'known' : 'unknown_hotel';
    }
}
