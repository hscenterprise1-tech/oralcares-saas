<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What one performance of a service uses from stock. */
    public function up(): void
    {
        Schema::create('clinical_procedure_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('clinical_procedure_id')->constrained('clinical_procedures')->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->decimal('quantity', 10, 2);
            $table->timestamps();
            $table->unique(['clinical_procedure_id', 'inventory_item_id'], 'procedure_material_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_procedure_materials');
    }
};
