<?php

namespace App\Http\Requests;

use App\Enums\SupplierType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canWrite() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $tipoInput = mb_strtolower(trim((string) $this->input('tipo')));
        $tipo = SupplierType::tryFrom($tipoInput) ?? SupplierType::Natural;

        $dui = preg_replace('/\D/', '', (string) $this->input('dui'));

        if (strlen($dui) === 9) {
            $dui = substr($dui, 0, 8).'-'.substr($dui, 8, 1);
        }

        $nit = filled($this->input('nit')) ? trim((string) $this->input('nit')) : null;
        $nrc = filled($this->input('nrc')) ? trim((string) $this->input('nrc')) : null;
        $representanteLegal = filled($this->input('representante_legal')) ? trim((string) $this->input('representante_legal')) : null;

        // Cada tipo de proveedor conserva solo los datos que le corresponden.
        if ($tipo->isJuridica()) {
            $dui = null;
        } else {
            $nit = null;
            $nrc = null;
            $representanteLegal = null;
        }

        $this->merge([
            'tipo' => $tipo->value,
            'nombre' => trim((string) $this->input('nombre')),
            'dui' => filled($dui) ? $dui : null,
            'nit' => $nit,
            'nrc' => $nrc,
            'representante_legal' => $representanteLegal,
            'telefono' => filled($this->input('telefono')) ? trim((string) $this->input('telefono')) : null,
            'email' => filled($this->input('email')) ? trim((string) $this->input('email')) : null,
            'direccion' => filled($this->input('direccion')) ? trim((string) $this->input('direccion')) : null,
            'notas' => filled($this->input('notas')) ? trim((string) $this->input('notas')) : null,
        ]);

        if ($this->has('activo')) {
            $this->merge(['activo' => $this->boolean('activo')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tipo = $this->tipoSeleccionado();

        return [
            'tipo' => ['required', Rule::enum(SupplierType::class)],
            'nombre' => ['required', 'string', 'min:3', 'max:160'],
            'dui' => [
                $tipo->isNatural() ? 'required' : 'nullable',
                'string',
                'regex:/^\d{8}-\d$/',
                Rule::unique('suppliers', 'dui')->ignore($this->ignoreId()),
            ],
            'nit' => [
                $tipo->isJuridica() ? 'required' : 'nullable',
                'string',
                'max:20',
                Rule::unique('suppliers', 'nit')->ignore($this->ignoreId()),
            ],
            'nrc' => [
                $tipo->isJuridica() ? 'required' : 'nullable',
                'string',
                'max:20',
            ],
            'representante_legal' => [
                $tipo->isJuridica() ? 'required' : 'nullable',
                'string',
                'min:3',
                'max:160',
            ],
            'telefono' => ['nullable', 'string', 'max:25'],
            'email' => ['nullable', 'email', 'max:120'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    protected function tipoSeleccionado(): SupplierType
    {
        return SupplierType::tryFrom((string) $this->input('tipo')) ?? SupplierType::Natural;
    }

    protected function ignoreId(): int|string|null
    {
        return null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tipo.required' => 'Selecciona el tipo de proveedor.',
            'tipo.enum' => 'El tipo de proveedor seleccionado no es válido.',
            'nombre.required' => 'El nombre del proveedor es obligatorio.',
            'dui.required' => 'El DUI es obligatorio para las personas naturales.',
            'dui.regex' => 'El DUI debe tener el formato 00000000-0.',
            'dui.unique' => 'Ya existe un proveedor con este DUI.',
            'nit.required' => 'El NIT es obligatorio para las personas jurídicas.',
            'nit.unique' => 'Ya existe un proveedor con este NIT.',
            'nrc.required' => 'El NRC es obligatorio para las personas jurídicas.',
            'representante_legal.required' => 'El representante legal es obligatorio para las personas jurídicas.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tipo' => 'tipo de proveedor',
            'nombre' => 'nombre',
            'dui' => 'DUI',
            'nit' => 'NIT',
            'nrc' => 'NRC',
            'representante_legal' => 'representante legal',
            'telefono' => 'teléfono',
            'email' => 'correo',
            'direccion' => 'dirección',
            'notas' => 'notas',
            'activo' => 'activo',
        ];
    }
}
