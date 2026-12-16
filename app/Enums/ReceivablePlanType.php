<?php

namespace App\Enums;

enum ReceivablePlanType: string
{
    case Tasa12 = 'tasa12';
    case Tasa365 = 'tasa365';

    public function label(): string
    {
        return match ($this) {
            self::Tasa12 => 'Plan (tasa /12)',
            self::Tasa365 => 'Plan (tasa diaria /365)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Tasa12 => 'Tasa /12',
            self::Tasa365 => 'Tasa /365',
        };
    }

    /**
     * Tasa periódica aplicada a cada cuota del plan.
     */
    public function periodicRate(float $tasaAnual): float
    {
        return match ($this) {
            self::Tasa12 => $tasaAnual / 100 / 12,
            self::Tasa365 => $tasaAnual / 100 / 365,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $tipo) => [$tipo->value => $tipo->label()])
            ->all();
    }
}
