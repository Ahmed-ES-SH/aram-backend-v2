<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            // An account's orders, newest first (ServiceOrderController::userServiceOrders).
            $table->index(['user_type', 'user_id', 'created_at']);
            // The hourly job that expires subscriptions (SubscriptionService).
            $table->index(['subscription_status', 'subscription_end_time']);
        });
    }

    public function down(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            $table->dropIndex(['user_type', 'user_id', 'created_at']);
            $table->dropIndex(['subscription_status', 'subscription_end_time']);
        });
    }
};
