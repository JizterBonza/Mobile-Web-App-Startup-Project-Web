<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_checkout_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('maintenance_enabled')->default(false);
            $table->timestamps();
        });

        $now = now();
        DB::table('mobile_checkout_settings')->insert([
            'id' => 1,
            'maintenance_enabled' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_checkout_settings');
    }
};
