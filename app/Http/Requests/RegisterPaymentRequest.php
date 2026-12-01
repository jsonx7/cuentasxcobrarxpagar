<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Models\Installment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RegisterPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canWrite() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'monto' => $this->parseNumber($this->input('monto')) ?? 0.0,
            'monto_mora' => $this->parseNumber($this->input('monto_mora')) ?? 0.0,
            'fecha_pago' => $this->input('fecha_pago') ?: now()->toDateString(),
            'metodo' => $this->input('metodo') ?: PaymentMethod::Efectivo->value,
            'referencia' => filled($this->input('referencia')) ? trim((string) $this->input('referencia')) : null,
            'notas' => filled($this->input('notas')) ? trim((string) $this->input('notas')) : null,
            'installment_id' => $this->integer('installment_id') ?: null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'monto' => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'monto_mora' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'fecha_pago' => ['required', 'date', 'before_or_equal:today'],
            'metodo' => ['required', Rule::in(array_column(PaymentMethod::cases(), 'value'))],
            'referencia' => ['nullable', 'string', 'max:80'],
            'notas' => ['nullable', 'string', 'max:500'],
            'installment_id' => ['nullable', 'integer', 'exists:installments,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $installmentId = $this->input('installment_id');

            if (! $installmentId) {
                return;
            }

            $installment = Installment::query()->find($installmentId);
            $receivable = $this->route('receivable');

            if ($installment && $receivable && (int) $installment->receivable_id !== (int) $receivable->id) {
                $validator->errors()->add('installment_id', 'La cuota seleccionada no pertenece a este contrato.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'monto.required' => 'Ingresa el monto del abono.',
            'monto.gt' => 'El monto del abono debe ser mayor que cero.',
            'monto_mora.min' => 'El monto para mora no puede ser negativo.',
            'fecha_pago.before_or_equal' => 'La fecha del abono no puede ser futura.',
            'metodo.required' => 'Selecciona el método de pago.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'monto' => 'monto',
            'monto_mora' => 'monto para mora',
            'fecha_pago' => 'fecha de pago',
            'metodo' => 'método de pago',
            'referencia' => 'referencia',
            'notas' => 'notas',
            'installment_id' => 'cuota',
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
