<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Anyone could sign up any address for the newsletter. A member now gets newsletters only
     * after opening the confirmation link sent to that address. Members who signed up before
     * this change count as confirmed, so the current list keeps working.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->timestamp('confirmed_at')->nullable()->after('email');
        });

        DB::table('members')->update(['confirmed_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('confirmed_at');
        });
    }
};
