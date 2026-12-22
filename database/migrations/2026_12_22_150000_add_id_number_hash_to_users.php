<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * users.id_number holds a bcrypt hash, which is different every time, so its unique check
     * never matched and one ID number could open many accounts. id_number_hash holds a fixed
     * keyed hash with a unique index. Existing rows cannot be filled from their bcrypt hashes.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('id_number_hash', 64)->nullable()->unique()->after('id_number');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['id_number_hash']);
            $table->dropColumn('id_number_hash');
        });
    }
};
