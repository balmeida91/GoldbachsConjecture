<?php

declare(strict_types=1);

namespace MisterPlanProfiler;

final class DateParser
{
    /** @var list<string> */
    private const FORMATS = ['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y', 'd-m-y'];

    public static function parse(?string $value): ?\DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        foreach (self::FORMATS as $format) {
            $dt = \DateTimeImmutable::createFromFormat($format, $value);
            if ($dt instanceof \DateTimeImmutable) {
                $errors = \DateTimeImmutable::getLastErrors();
                if (($errors['warning_count'] ?? 0) === 0 && ($errors['error_count'] ?? 0) === 0) {
                    return $dt->setTime(0, 0);
                }
            }
        }

        return null;
    }

    public static function format(?\DateTimeImmutable $dt): string
    {
        return $dt?->format('Y-m-d') ?? '';
    }
}
