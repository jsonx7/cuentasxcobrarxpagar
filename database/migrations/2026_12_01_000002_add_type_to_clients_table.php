<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('tipo', 20)->default('natural')->after('id');
            $table->string('nrc', 20)->nullable()->after('nit');
            $table->string('representante_legal', 160)->nullable()->after('nrc');

            $table->index('tipo');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex(['tipo']);
            $table->dropColumn(['tipo', 'nrc', 'representante_legal']);
        });
    }
};
