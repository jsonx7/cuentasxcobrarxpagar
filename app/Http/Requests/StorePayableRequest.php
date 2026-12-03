<?php

namespace App\Http\Requests;

use App\Enums\PayablePaymentType;
use App\Enums\PayableReminderFrequency;
use App\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePayableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canWrite() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $tipoPago = (string) ($this->input('tipo_pago') ?: PayablePaymentType::Normal->value);
        $esAnticipoBl = $tipoPago === PayablePaymentType::AnticipoBl->value;

        $fechaPrimerPago = $this->input('fecha_primer_pago');
        $fechaVencimiento = $this->input('fecha_vencimiento');

        if (! $esAnticipoBl) {
            $fechaPrimerPago = $fechaPrimerPago ?: $fechaVencimiento;
            $fechaVencimiento = $fechaVencimiento ?: $fechaPrimerPago;
        }

        $plazo = $this->input('plazo_dias_bl');

        $this->merge([
            'supplier_id' => $this->integer('supplier_id') ?: null,
            'codigo' => filled($this->input('codigo'))
                ? strtoupper(trim((string) $this->input('codigo')))
                : null,
            'concepto' => trim((string) $this->input('concepto')),
            'monto' => $this->parseNumber($this->input('monto')),
            'fecha_emision' => $this->input('fecha_emision') ?: now()->toDateString(),
            'tipo_pago' => $tipoPago,
            'frecuencia_recordatorio' => $this->input('frecuencia_recordatorio') ?: PayableReminderFrequency::Mensual->value,
            'fecha_primer_pago' => $fechaPrimerPago ?: null,
            'fecha_vencimiento' => $fechaVencimiento ?: null,
            'plazo_dias_bl' => filled($plazo) ? (int) $plazo : 180,
            'tiene_prima' => $this->boolean('tiene_prima') ? 1 : 0,
            'monto_prima' => $this->parseNumber($this->input('monto_prima')),
            'fecha_prima' => $this->input('fecha_prima') ?: null,
            'observaciones' => filled($this->input('observaciones')) ? trim((string) $this->input('observaciones')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $esAnticipoBl = $this->input('tipo_pago') === PayablePaymentType::AnticipoBl->value;

        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'codigo' => ['nullable', 'string', 'max:30', Rule::unique('payables', 'codigo')],
            'concepto' => ['required', 'string', 'min:3', 'max:160'],
            'monto' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'fecha_emision' => ['required', 'date'],
            'tipo_pago' => ['required', Rule::in(array_keys(PayablePaymentType::options()))],
            'frecuencia_recordatorio' => ['required', Rule::in(array_keys(PayableReminderFrequency::options()))],
            'fecha_vencimiento' => $esAnticipoBl
                ? ['nullable', 'date']
                : ['required', 'date', 'after_or_equal:fecha_emision'],
            'fecha_primer_pago' => $esAnticipoBl
                ? ['nullable', 'date']
                : ['required', 'date', 'after_or_equal:fecha_emision'],
            'plazo_dias_bl' => $esAnticipoBl
                ? ['required', 'integer', 'min:1', 'max:3650']
                : ['nullable', 'integer', 'min:1', 'max:3650'],
            'tiene_prima' => $esAnticipoBl
                ? ['required', 'accepted']
                : ['required', 'boolean'],
            'monto_prima' => $esAnticipoBl
                ? ['required', 'numeric', 'min:0.01', 'max:10000000', 'lte:monto']
                : ['exclude_unless:tiene_prima,1', 'required', 'numeric', 'min:0.01', 'max:10000000', 'lte:monto'],
            'fecha_prima' => $esAnticipoBl
                ? ['required', 'date', 'after_or_equal:fecha_emision', 'before_or_equal:today']
                : ['exclude_unless:tiene_prima,1', 'required', 'date', 'after_or_equal:fecha_emision', 'before_or_equal:today'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $supplier = Supplier::query()->find($this->integer('supplier_id'));

            if ($supplier && ! $supplier->activo) {
                $validator->errors()->add('supplier_id', 'El proveedor está inactivo. Actívalo antes de crear una obligación.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'supplier_id.required' => 'Selecciona un proveedor.',
            'supplier_id.exists' => 'El proveedor seleccionado no existe.',
            'codigo.unique' => 'Ese código ya está registrado. Déjalo vacío para generarlo automáticamente.',
            'concepto.required' => 'El concepto de la obligación es obligatorio.',
            'monto.required' => 'El total de la deuda es obligatorio.',
            'monto.min' => 'El total de la deuda debe ser mayor que cero.',
            'tipo_pago.required' => 'Selecciona el tipo de pago.',
            'tipo_pago.in' => 'El tipo de pago seleccionado no es válido.',
            'frecuencia_recordatorio.required' => 'Selecciona la frecuencia del recordatorio.',
            'frecuencia_recordatorio.in' => 'La frecuencia del recordatorio no es válida.',
            'fecha_vencimiento.after_or_equal' => 'El vencimiento no puede ser anterior a la emisión.',
            'fecha_primer_pago.required' => 'Indica la primera fecha de pago.',
            'fecha_primer_pago.after_or_equal' => 'La primera fecha de pago no puede ser anterior a la emisión.',
            'plazo_dias_bl.required' => 'Indica el plazo en días desde el BL.',
            'plazo_dias_bl.integer' => 'El plazo desde el BL debe expresarse en días.',
            'plazo_dias_bl.min' => 'El plazo desde el BL debe ser de al menos un día.',
            'plazo_dias_bl.max' => 'El plazo desde el BL no puede superar los 3650 días.',
            'tiene_prima.accepted' => 'En las obligaciones con anticipo y BL la prima es obligatoria.',
            'monto_prima.required' => 'Indica el monto de la prima abonada.',
            'monto_prima.min' => 'El monto de la prima debe ser mayor que cero.',
            'monto_prima.lte' => 'La prima no puede ser mayor que el monto de la obligación.',
            'fecha_prima.required' => 'Indica la fecha en que se abonó la prima.',
            'fecha_prima.after_or_equal' => 'La fecha de la prima no puede ser anterior a la emisión.',
            'fecha_prima.before_or_equal' => 'La fecha de la prima no puede ser futura.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'supplier_id' => 'proveedor',
            'codigo' => 'código',
            'concepto' => 'concepto',
            'monto' => 'total de la deuda',
            'fecha_emision' => 'fecha de emisión',
            'tipo_pago' => 'tipo de pago',
            'frecuencia_recordatorio' => 'frecuencia del recordatorio',
            'fecha_vencimiento' => 'fecha de vencimiento',
            'fecha_primer_pago' => 'primera fecha de pago',
            'plazo_dias_bl' => 'plazo desde el BL',
            'tiene_prima' => 'prima abonada',
            'monto_prima' => 'monto de la prima',
            'fecha_prima' => 'fecha de la prima',
            'observaciones' => 'observaciones',
        ];
    }

    protected function parseNumber(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $clean = str_replace([',', '$', ' ', "\u{00A0}"], '', (string) $value);

        return is_numeric($clean) ? (float) $clean : null;
    }
}
