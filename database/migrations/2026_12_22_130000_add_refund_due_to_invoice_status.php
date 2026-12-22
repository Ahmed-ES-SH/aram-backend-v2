<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A paid booking whose time was taken while the buyer paid is not delivered; its invoice
     * waits as refund_due for an admin to refund it.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE invoices MODIFY status ENUM('pending', 'canceled', 'paid', 'refund_due') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        // The money was received, so a refund_due invoice is closest to paid.
        DB::table('invoices')->where('status', 'refund_due')->update(['status' => 'paid']);
        DB::statement("ALTER TABLE invoices MODIFY status ENUM('pending', 'canceled', 'paid') NOT NULL DEFAULT 'pending'");
    }
};
