<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('selling_options', function (Blueprint $table) {
            $table->id();
            $table->string('label', 150)->unique();
            $table->decimal('amount_per_purchase', 12, 4)->nullable();
            $table->string('amount_unit', 50)->nullable();
            $table->decimal('delivery_weight_kg', 12, 6)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_catalog_selling_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_catalog_id')->constrained('product_catalog')->cascadeOnDelete();
            $table->foreignId('selling_option_id')->constrained()->restrictOnDelete();
            $table->string('label', 150);
            $table->decimal('amount_per_purchase', 12, 4);
            $table->string('amount_unit', 50);
            $table->decimal('delivery_weight_kg', 12, 6);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['product_catalog_id', 'selling_option_id'], 'catalog_selling_option_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_catalog_selling_options');
        Schema::dropIfExists('selling_options');
    }
};
