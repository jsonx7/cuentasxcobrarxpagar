<?php

namespace App\Enums;

enum SupplierType: string
{
    case Natural = 'natural';
    case Juridica = 'juridica';

    public function label(): string
    {
        return match ($this) {
            self::Natural => 'Persona natural',
            self::Juridica => 'Persona jurídica',
        };
    }

    public function isNatural(): bool
    {
        return $this === self::Natural;
    }

    public function isJuridica(): bool
    {
        return $this === self::Juridica;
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
