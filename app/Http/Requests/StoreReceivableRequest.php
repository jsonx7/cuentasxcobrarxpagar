<?php

namespace App\Http\Requests;

use App\Enums\PaymentFrequency;
use App\Enums\ReceivableModality;
use App\Enums\ReceivablePlanType;
use App\Models\Client;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreReceivableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canWrite() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $modalidad = (string) $this->input('modalidad', ReceivableModality::Plan->value);
        $esIrregular = $modalidad === ReceivableModality::Irregular->value;
        $frecuencia = $esIrregular
            ? PaymentFrequency::Unico->value
            : (string) $this->input('frecuencia', PaymentFrequency::Mensual->value);
        $fechaVencimiento = $esIrregular ? $this->input('fecha_vencimiento') : null;

        $this->merge([
            'client_id' => $this->integer('client_id') ?: null,
            'codigo' => filled($this->input('codigo'))
                ? strtoupper(trim((string) $this->input('codigo')))
                : null,
            'monto' => $this->parseNumber($this->input('monto')),
            'tasa_interes_anual' => $esIrregular
                ? 0
                : ($this->parseNumber($this->input('tasa_interes_anual'))
                    ?? (float) config('cuentas.tasa_interes_default', 8)),
            'tasa_mora_mensual' => $this->parseNumber($this->input('tasa_mora_mensual'))
                ?? (float) config('cuentas.tasa_mora_default', 5),
            'plazo' => $esIrregular
                ? $this->input('plazo')
                : ($frecuencia === PaymentFrequency::Unico->value ? 1 : $this->input('plazo')),
            'frecuencia' => $frecuencia,
            'modalidad' => $modalidad,
            'tipo_plan' => $this->input('tipo_plan') ?: ReceivablePlanType::Tasa12->value,
            'fecha_desembolso' => $this->input('fecha_desembolso') ?: now()->toDateString(),
            'fecha_primer_pago' => $esIrregular
                ? ($fechaVencimiento ?: $this->input('fecha_primer_pago'))
                : $this->input('fecha_primer_pago'),
            'fecha_vencimiento' => $fechaVencimiento,
            'observaciones' => filled($this->input('observaciones')) ? trim((string) $this->input('observaciones')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'codigo' => ['nullable', 'string', 'max:30', Rule::unique('receivables', 'codigo')],
            'monto' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'tasa_interes_anual' => ['required', 'numeric', 'min:0', 'max:100'],
            'tasa_mora_mensual' => ['required', 'numeric', 'min:0', 'max:100'],
            'plazo' => [
                'nullable',
                'integer',
                'min:1',
                'max:520',
                Rule::requiredIf(fn () => $this->input('modalidad') === ReceivableModality::Irregular->value
                    || $this->input('frecuencia') !== PaymentFrequency::Unico->value),
            ],
            'frecuencia' => ['required', Rule::in(array_keys(PaymentFrequency::createOptions()))],
            'modalidad' => ['required', Rule::in(array_keys(ReceivableModality::options()))],
            'tipo_plan' => ['required', Rule::in(array_keys(ReceivablePlanType::options()))],
            'fecha_desembolso' => ['required', 'date'],
            'fecha_primer_pago' => [
                'nullable',
                'date',
                'after_or_equal:fecha_desembolso',
                Rule::requiredIf(fn () => $this->input('modalidad') !== ReceivableModality::Irregular->value),
            ],
            'fecha_vencimiento' => [
                'nullable',
                'date',
                'after_or_equal:fecha_desembolso',
                Rule::requiredIf(fn () => $this->input('modalidad') === ReceivableModality::Irregular->value),
            ],
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $client = Client::query()->find($this->integer('client_id'));

            if ($client && ! $client->activo) {
                $validator->errors()->add('client_id', 'El cliente está inactivo. Actívalo antes de crear un contrato.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'client_id.required' => 'Selecciona un cliente.',
            'client_id.exists' => 'El cliente seleccionado no existe.',
            'codigo.unique' => 'Ese código ya está registrado. Déjalo vacío para generarlo automáticamente.',
            'monto.required' => 'El monto del contrato es obligatorio.',
            'monto.min' => 'El monto debe ser mayor que cero.',
            'plazo.required' => 'Indica el plazo en meses.',
            'plazo.min' => 'El plazo debe tener al menos un mes.',
            'modalidad.required' => 'Selecciona la modalidad del contrato.',
            'tipo_plan.required' => 'Selecciona el tipo de plan.',
            'fecha_primer_pago.after_or_equal' => 'La primera fecha de pago no puede ser anterior al desembolso.',
            'fecha_vencimiento.required' => 'Indica la fecha de vencimiento del plazo.',
            'fecha_vencimiento.after_or_equal' => 'La fecha de vencimiento no puede ser anterior al desembolso.',
            'tasa_interes_anual.max' => 'La tasa de interés no puede superar el 100%.',
            'tasa_mora_mensual.max' => 'La tasa de mora no puede superar el 100%.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'client_id' => 'cliente',
            'codigo' => 'código',
            'monto' => 'monto',
            'tasa_interes_anual' => 'tasa de interés',
            'tasa_mora_mensual' => 'tasa de mora mensual',
            'plazo' => 'plazo en meses',
            'frecuencia' => 'frecuencia de pago',
            'modalidad' => 'modalidad',
            'tipo_plan' => 'tipo de plan',
            'fecha_desembolso' => 'fecha de desembolso',
            'fecha_primer_pago' => 'primera fecha de pago',
            'fecha_vencimiento' => 'fecha de vencimiento',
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
