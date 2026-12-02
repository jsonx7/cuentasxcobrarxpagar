<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receivables', function (Blueprint $table) {
            $table->string('modalidad', 20)->default('plan')->after('frecuencia');
            $table->date('fecha_vencimiento')->nullable()->after('fecha_primer_pago');
        });
    }

    public function down(): void
    {
        Schema::table('receivables', function (Blueprint $table) {
            $table->dropColumn(['modalidad', 'fecha_vencimiento']);
        });
    }
};
