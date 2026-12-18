<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('stock_method', 12)->nullable();
            $table->decimal('shared_stock_quantity', 15, 4)->nullable();
            $table->decimal('shared_reorder_level', 15, 4)->nullable();
            $table->string('shared_stock_unit', 50)->nullable();
        });

        Schema::create('item_selling_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_catalog_selling_option_id')
                ->constrained('product_catalog_selling_options', indexName: 'item_option_catalog_fk')
                ->restrictOnDelete();
            $table->decimal('price', 12, 2);
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('stock_quantity')->nullable();
            $table->unsignedInteger('reorder_level')->nullable();
            $table->timestamps();
            $table->unique(['item_id', 'product_catalog_selling_option_id'], 'item_catalog_option_unique');
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->foreignId('item_selling_option_id')->nullable()->constrained()->cascadeOnDelete();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('item_selling_option_id')->nullable()->constrained()->nullOnDelete();
            $table->string('selling_option_label_at_purchase', 150)->nullable();
            $table->decimal('amount_per_purchase_snapshot', 12, 4)->nullable();
            $table->string('amount_unit_snapshot', 50)->nullable();
            $table->decimal('delivery_weight_kg_at_purchase', 12, 6)->nullable();
            $table->string('stock_method_at_purchase', 12)->nullable();
            $table->timestamp('option_stock_restored_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('item_selling_option_id');
            $table->dropColumn([
                'selling_option_label_at_purchase', 'amount_per_purchase_snapshot', 'amount_unit_snapshot',
                'delivery_weight_kg_at_purchase', 'stock_method_at_purchase', 'option_stock_restored_at',
            ]);
        });
        Schema::table('carts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('item_selling_option_id');
        });
        Schema::dropIfExists('item_selling_options');
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn(['stock_method', 'shared_stock_quantity', 'shared_reorder_level', 'shared_stock_unit']);
        });
    }
};
