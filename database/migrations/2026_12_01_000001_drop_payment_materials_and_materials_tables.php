<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Los materiales ya no se usan: los abonos se registran solo en dinero.
        // Se elimina primero la tabla pivote por su llave foránea a materials.
        Schema::dropIfExists('payment_materials');
        Schema::dropIfExists('materials');
    }

    public function down(): void
    {
        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->string('codigo', 40)->nullable()->unique();
            $table->string('unidad', 30)->default('unidad');
            $table->decimal('precio', 12, 2);
            $table->boolean('activo')->default(true);
            $table->text('notas')->nullable();
            $table->timestamps();

            $table->index('nombre');
            $table->index('activo');
        });

        Schema::create('payment_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materials')->restrictOnDelete();
            $table->decimal('cantidad', 12, 3);
            $table->decimal('precio_unitario', 12, 2);
            $table->decimal('monto', 12, 2);
            $table->timestamps();

            $table->index('payment_id');
        });
    }
};
