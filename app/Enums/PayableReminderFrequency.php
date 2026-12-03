<?php

namespace App\Enums;

enum PayableReminderFrequency: string
{
    case Mensual = 'mensual';
    case Trimestral = 'trimestral';

    public function label(): string
    {
        return match ($this) {
            self::Mensual => 'Mensual',
            self::Trimestral => 'Trimestral',
        };
    }

    /**
     * Meses que avanza el recordatorio por cada abono normal.
     */
    public function months(): int
    {
        return match ($this) {
            self::Mensual => 1,
            self::Trimestral => 3,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $frequency) => [$frequency->value => $frequency->label()])
            ->all();
    }
}
