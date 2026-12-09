<?php

namespace App\Services;

use App\Models\PayablePayment;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayableInvoiceStorage
{
    public const DISK = 'facturas';

    /**
     * Guarda el PDF del pago y actualiza sus metadatos. Si el pago ya tenía una
     * factura, la anterior se elimina después de guardar la nueva.
     */
    public function attach(PayablePayment $payment, UploadedFile $file): void
    {
        [$directory, $filename] = $this->buildDestination($payment);

        $this->disk()->putFileAs($directory, $file, $filename);

        $previous = $payment->factura_ruta;
        $path = $directory.'/'.$filename;

        $payment->forceFill([
            'factura_ruta' => $path,
            'factura_nombre' => $this->originalName($file),
            'factura_tamano' => (int) $file->getSize(),
            'factura_subida_en' => now(),
        ])->save();

        if (filled($previous) && $previous !== $path) {
            $this->deletePath($previous);
        }
    }

    /**
     * Borra el archivo de la factura (si existe) y limpia los metadatos del pago.
     */
    public function delete(PayablePayment $payment): void
    {
        if (filled($payment->factura_ruta)) {
            $this->deletePath($payment->factura_ruta);
        }

        if (filled($payment->factura_ruta) || filled($payment->factura_nombre)) {
            $payment->forceFill([
                'factura_ruta' => null,
                'factura_nombre' => null,
                'factura_tamano' => null,
                'factura_subida_en' => null,
            ])->save();
        }
    }

    public function exists(PayablePayment $payment): bool
    {
        return filled($payment->factura_ruta)
            && $this->disk()->exists($payment->factura_ruta);
    }

    /**
     * Respuesta autenticada para ver la factura en el navegador. Devuelve null
     * cuando el archivo ya no existe físicamente.
     */
    public function download(PayablePayment $payment): ?StreamedResponse
    {
        if (! $this->exists($payment)) {
            return null;
        }

        return $this->disk()->response(
            $payment->factura_ruta,
            $this->downloadName($payment),
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function buildDestination(PayablePayment $payment): array
    {
        $code = Str::slug((string) ($payment->payable?->codigo ?: 'pago-'.$payment->getKey()));

        if ($code === '') {
            $code = 'pago-'.$payment->getKey();
        }

        $directory = now()->format('Y').'/'.$code;
        $filename = now()->format('Y-m-d').'_'.Str::lower(Str::random(8)).'.pdf';

        return [$directory, $filename];
    }

    private function originalName(UploadedFile $file): string
    {
        $name = basename((string) $file->getClientOriginalName());
        $name = preg_replace('/[^\pL\pN._ -]+/u', '_', $name) ?: 'factura.pdf';

        return Str::limit($name, 200, '');
    }

    private function downloadName(PayablePayment $payment): string
    {
        $name = basename((string) ($payment->factura_nombre ?: 'factura.pdf'));

        return $name !== '' ? $name : 'factura.pdf';
    }

    private function deletePath(string $path): void
    {
        try {
            $this->disk()->delete($path);
        } catch (\Throwable $e) {
            Log::warning('No se pudo eliminar la factura del pago.', [
                'ruta' => $path,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }
}
