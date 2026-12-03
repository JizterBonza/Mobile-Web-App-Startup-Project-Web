<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait InstallsPaymentSecuritySchema
{
    private function installPaymentSecuritySchema(): void
    {
        if (! Schema::hasTable('farm_orders')) {
            Schema::create('farm_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_id')->nullable();
                $table->timestamp('deposit_paid_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();
            });
        }
        foreach (['purpose', 'attempt_key'] as $column) {
            if (! Schema::hasColumn('payments', $column)) {
                Schema::table('payments', fn (Blueprint $table) => $table->string($column)->nullable());
            }
        }
        (require database_path('migrations/2026_10_30_000002_harden_payment_processing.php'))->up();
        config()->set('services.paymongo.live_mode', false);
    }
}
