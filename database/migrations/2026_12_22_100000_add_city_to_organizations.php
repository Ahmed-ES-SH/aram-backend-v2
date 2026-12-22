<?php

use App\Support\Locations\OmanCities;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The dashboard chart read every organization's location to find its nearest city on
     * each request. The city is now stored when the location is saved, and counted in SQL.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('city', 50)->nullable()->after('location')->index();
        });

        DB::table('organizations')->whereNotNull('location')->select('id', 'location')->orderBy('id')
            ->chunk(500, function ($organizations) {
                foreach ($organizations as $organization) {
                    $city = OmanCities::nearestTo($organization->location);
                    if ($city !== null) {
                        DB::table('organizations')->where('id', $organization->id)->update(['city' => $city]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropIndex(['city']);
            $table->dropColumn('city');
        });
    }
};
