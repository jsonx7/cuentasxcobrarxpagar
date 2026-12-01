<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Efectivo = 'efectivo';
    case Transferencia = 'transferencia';
    case Deposito = 'deposito';
    case Material = 'material';
    case Mixto = 'mixto';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Efectivo => 'Efectivo',
            self::Transferencia => 'Transferencia',
            self::Deposito => 'Depósito',
            self::Material => 'Material',
            self::Mixto => 'Mixto',
            self::Otro => 'Otro',
        };
    }

    /**
     * Métodos disponibles para nuevos abonos. Los casos Material y Mixto se
     * conservan solo para leer abonos históricos.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->reject(fn (self $method) => in_array($method, [self::Material, self::Mixto], true))
            ->mapWithKeys(fn (self $method) => [$method->value => $method->label()])
            ->all();
    }
}
