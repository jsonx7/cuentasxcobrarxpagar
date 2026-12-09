<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payable_payments', function (Blueprint $table) {
            $table->string('factura_ruta', 255)->nullable()->after('notas');
            $table->string('factura_nombre', 255)->nullable()->after('factura_ruta');
            $table->unsignedInteger('factura_tamano')->nullable()->after('factura_nombre');
            $table->timestamp('factura_subida_en')->nullable()->after('factura_tamano');
        });
    }

    public function down(): void
    {
        Schema::table('payable_payments', function (Blueprint $table) {
            $table->dropColumn([
                'factura_ruta',
                'factura_nombre',
                'factura_tamano',
                'factura_subida_en',
            ]);
        });
    }
};
