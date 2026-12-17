<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            // The amount in the currency's smallest unit, as sent to the gateway.
            $table->unsignedBigInteger('amount_minor')->nullable()->after('total_invoice');
            $table->string('gateway_session_id')->nullable()->unique()->after('payment_method');
        });

        DB::statement("ALTER TABLE invoices MODIFY payment_method ENUM('thawani','stripe','credit_card','wallet','cash') NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE invoices MODIFY payment_method ENUM('thawani','credit_card','wallet','cash') NULL");

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['gateway_session_id']);
            $table->dropColumn(['amount_minor', 'gateway_session_id']);
        });
    }
};
