<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payables', function (Blueprint $table) {
            $table->string('tipo_pago', 20)->default('normal')->after('fecha_vencimiento');
            $table->string('frecuencia_recordatorio', 20)->default('mensual')->after('tipo_pago');
            $table->date('fecha_bl')->nullable()->after('frecuencia_recordatorio');
            $table->unsignedSmallInteger('plazo_dias_bl')->default(180)->after('fecha_bl');
        });

        Schema::table('payables', function (Blueprint $table) {
            $table->date('fecha_vencimiento')->nullable()->change();
            $table->date('fecha_primer_pago')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('payables', function (Blueprint $table) {
            $table->dropColumn(['tipo_pago', 'frecuencia_recordatorio', 'fecha_bl', 'plazo_dias_bl']);
        });

        Schema::table('payables', function (Blueprint $table) {
            $table->date('fecha_vencimiento')->nullable(false)->change();
            $table->date('fecha_primer_pago')->nullable(false)->change();
        });
    }
};
