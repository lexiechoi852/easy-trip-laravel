<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A trip item without a start and end is saved but not scheduled.
     *
     * The old table stays, because the previous version of the API still reads it
     * while this runs. Drop it in a later release.
     */
    public function up(): void
    {
        Schema::table('trip_items', function (Blueprint $table) {
            $table->boolean('overlap')->default(false)->change();
            $table->dateTimeTz('start')->nullable()->change();
            $table->dateTimeTz('end')->nullable()->change();
        });

        $columns = ['trip_id', 'attraction_id', 'created_at', 'updated_at'];

        DB::table('trip_items')->insertUsing(
            $columns,
            DB::table('schedule_items')->select($columns)->orderBy('id'),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $columns = ['trip_id', 'attraction_id', 'created_at', 'updated_at'];
        $unscheduled = DB::table('trip_items')->whereNull('start');

        DB::table('schedule_items')->delete();
        DB::table('schedule_items')->insertUsing(
            $columns,
            $unscheduled->clone()->select($columns)->orderBy('id'),
        );
        $unscheduled->delete();

        Schema::table('trip_items', function (Blueprint $table) {
            $table->boolean('overlap')->default(null)->change();
            $table->dateTimeTz('start')->nullable(false)->change();
            $table->dateTimeTz('end')->nullable(false)->change();
        });
    }
};
