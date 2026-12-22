<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * - cvv was an integer, so a code such as 007 was stored as 7. It becomes three
     *   characters, and the codes already stored get their leading zeros back.
     * - Deleting a card deleted every bought copy of it. The key now refuses that delete;
     *   admins deactivate a card that has been bought.
     * - cards.price_before_discount was required by the table and optional in the API.
     */
    public function up(): void
    {
        Schema::table('owned_cards', function (Blueprint $table) {
            $table->char('cvv', 3)->nullable()->change();
        });
        DB::table('owned_cards')->whereNotNull('cvv')->update(['cvv' => DB::raw("LPAD(cvv, 3, '0')")]);

        Schema::table('owned_cards', function (Blueprint $table) {
            $table->dropForeign(['card_id']);
            $table->foreign('card_id')->references('id')->on('cards')->restrictOnDelete();
            // An account's cards (OwnedCardController::index).
            $table->index(['owner_type', 'owner_id']);
            // The daily job that expires cards (ExpireCardsCommand).
            $table->index(['status', 'expiry_date']);
        });

        Schema::table('cards', function (Blueprint $table) {
            $table->decimal('price_before_discount')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('cards')->whereNull('price_before_discount')->update(['price_before_discount' => DB::raw('price')]);
        Schema::table('cards', function (Blueprint $table) {
            $table->decimal('price_before_discount')->nullable(false)->change();
        });

        Schema::table('owned_cards', function (Blueprint $table) {
            $table->dropIndex(['status', 'expiry_date']);
            $table->dropIndex(['owner_type', 'owner_id']);
            $table->dropForeign(['card_id']);
            $table->foreign('card_id')->references('id')->on('cards')->cascadeOnDelete();
        });

        Schema::table('owned_cards', function (Blueprint $table) {
            $table->integer('cvv')->nullable()->change();
        });
    }
};
