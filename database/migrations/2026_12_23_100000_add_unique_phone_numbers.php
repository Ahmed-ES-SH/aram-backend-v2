<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Login finds an account by email or phone, so two accounts with one phone number lock
     * each other out. No two users and no two organizations may share a phone number now.
     * Existing duplicates are not changed here: the migration stops and names how many, so
     * someone can decide which account keeps the number.
     */
    public function up(): void
    {
        $this->refuseDuplicates('users', 'phone');
        $this->refuseDuplicates('organizations', 'phone_number');

        Schema::table('users', fn (Blueprint $table) => $table->unique('phone'));
        Schema::table('organizations', fn (Blueprint $table) => $table->unique('phone_number'));
    }

    public function down(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->dropUnique(['phone_number']));
        Schema::table('users', fn (Blueprint $table) => $table->dropUnique(['phone']));
    }

    private function refuseDuplicates(string $table, string $column): void
    {
        $shared = DB::table($table)->whereNotNull($column)
            ->select($column)->groupBy($column)->havingRaw('COUNT(*) > 1')
            ->get()->count();

        if ($shared > 0) {
            throw new RuntimeException(
                "{$shared} phone numbers are shared by more than one row in {$table}.{$column}. Give each account its own number, then run the migration again."
            );
        }
    }
};
