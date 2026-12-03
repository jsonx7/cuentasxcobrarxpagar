<?php

namespace App\Models;

use App\Enums\SupplierType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tipo', 'nombre', 'dui', 'nit', 'nrc', 'representante_legal',
    'telefono', 'email', 'direccion', 'notas', 'activo',
])]
class Supplier extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => SupplierType::class,
            'activo' => 'boolean',
        ];
    }

    public function payables(): HasMany
    {
        return $this->hasMany(Payable::class);
    }

    public function getDocumentoAttribute(): ?string
    {
        return $this->tipo?->isJuridica() ? $this->nit : $this->dui;
    }

    public function getTipoDocumentoAttribute(): string
    {
        return $this->tipo?->isJuridica() ? 'NIT' : 'DUI';
    }

    public function getInicialesAttribute(): string
    {
        return collect(explode(' ', trim($this->nombre)))
            ->filter()
            ->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        $term = trim($term);

        return $query->where(function (Builder $query) use ($term) {
            $query->where('nombre', 'like', "%{$term}%")
                ->orWhere('dui', 'like', "%{$term}%")
                ->orWhere('nit', 'like', "%{$term}%")
                ->orWhere('nrc', 'like', "%{$term}%")
                ->orWhere('representante_legal', 'like', "%{$term}%");
        });
    }
}
