<?php

namespace App\Http\Requests;

use App\Enums\ClientType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewReceivableImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canWrite() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::enum(ClientType::class)],
            'archivo' => [
                'required',
                'file',
                'mimes:xlsx,xls',
                'max:'.(int) config('cuentas.import_max_kb', 5120),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tipo.required' => 'Selecciona si el cliente es persona natural o jurídica.',
            'tipo.enum' => 'El tipo de cliente seleccionado no es válido.',
            'archivo.required' => 'Selecciona el archivo Excel con el plan de pagos.',
            'archivo.file' => 'El archivo no se pudo subir. Intenta de nuevo.',
            'archivo.mimes' => 'El archivo debe ser un Excel (.xlsx o .xls).',
            'archivo.max' => 'El archivo no puede superar los '
                .round(((int) config('cuentas.import_max_kb', 5120)) / 1024).' MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tipo' => 'tipo de cliente',
            'archivo' => 'archivo',
        ];
    }
}
