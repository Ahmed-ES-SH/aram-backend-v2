<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Verification links now expire, and organizations record when their email was
     * verified in the same column users do (they only had the email_verified flag).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('email_verification_expires_at')->nullable()->after('email_verification_token');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->timestamp('email_verified_at')->nullable()->after('email_verified');
            $table->timestamp('email_verification_expires_at')->nullable()->after('email_verification_token');
        });

        // The flag has no date; the last update is the closest known time.
        DB::table('organizations')->where('email_verified', true)->update(['email_verified_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['email_verified_at', 'email_verification_expires_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('email_verification_expires_at');
        });
    }
};
