<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('tipo', 20)->default('natural')->after('id');
            $table->string('dui', 10)->nullable()->unique()->after('nombre');
            $table->string('nrc', 20)->nullable()->after('nit');
            $table->string('representante_legal', 160)->nullable()->after('nrc');

            $table->index('tipo');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropUnique(['dui']);
            $table->dropIndex(['tipo']);
            $table->dropColumn(['tipo', 'dui', 'nrc', 'representante_legal']);
        });
    }
};
