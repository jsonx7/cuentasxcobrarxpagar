<?php

namespace App\Enums;

enum PayablePaymentType: string
{
    case Normal = 'normal';
    case AnticipoBl = 'anticipo_bl';

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Crédito normal',
            self::AnticipoBl => 'Anticipo con BL',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Normal => 'Recordatorio recurrente desde la primera fecha de pago.',
            self::AnticipoBl => 'Anticipo o prima ahora; el vencimiento se calcula al registrar el BL.',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $type) => [$type->value => $type->label()])
            ->all();
    }
}
