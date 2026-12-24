<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the payment arrived, and a status for a payment whose amount or currency is not the
     * one the invoice asked for.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('payment_date')->nullable()->after('status');
        });

        DB::statement("ALTER TABLE invoices MODIFY status ENUM('pending', 'canceled', 'paid', 'refund_due', 'needs_review') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        // Nothing was delivered for these, which is what refund_due also means.
        DB::table('invoices')->where('status', 'needs_review')->update(['status' => 'refund_due']);
        DB::statement("ALTER TABLE invoices MODIFY status ENUM('pending', 'canceled', 'paid', 'refund_due') NOT NULL DEFAULT 'pending'");

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('payment_date');
        });
    }
};
