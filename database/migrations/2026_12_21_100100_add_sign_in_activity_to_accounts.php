<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Users already have failed_attempts and last_login_at; organizations get them too,
     * so sign-in records the same activity for both account types.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_seen_at')->nullable()->after('last_login_at');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->integer('failed_attempts')->default(0)->after('is_signed');
            $table->timestamp('last_login_at')->nullable()->after('failed_attempts');
            $table->timestamp('last_seen_at')->nullable()->after('last_login_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('last_seen_at');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['failed_attempts', 'last_login_at', 'last_seen_at']);
        });
    }
};
