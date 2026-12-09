<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePayableInvoiceRequest extends FormRequest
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
            'factura' => [
                'required',
                'file',
                'mimes:pdf',
                'mimetypes:application/pdf',
                'max:'.(int) config('cuentas.factura_max_kb', 10240),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'factura.required' => 'Selecciona el archivo PDF de la factura.',
            'factura.file' => 'No se pudo subir la factura. Verifica el tamaño e intenta de nuevo.',
            'factura.mimes' => 'La factura debe ser un archivo PDF.',
            'factura.mimetypes' => 'La factura debe ser un archivo PDF.',
            'factura.max' => 'La factura no puede superar los 10 MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'factura' => 'factura',
        ];
    }
}
