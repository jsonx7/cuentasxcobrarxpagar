<?php

namespace App\Enums;

enum ReceivableModality: string
{
    case Plan = 'plan';
    case Irregular = 'irregular';

    public function label(): string
    {
        return match ($this) {
            self::Plan => 'Plan de pagos',
            self::Irregular => 'Pagos irregulares',
        };
    }

    public function isIrregular(): bool
    {
        return $this === self::Irregular;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $modality) => [$modality->value => $modality->label()])
            ->all();
    }
}
