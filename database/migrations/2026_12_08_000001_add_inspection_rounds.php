<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('camera_inspections', 'round')) {
            Schema::table('camera_inspections', function (Blueprint $table) {
                $table->unsignedInteger('round')->default(1)->after('period');
            });
        }

        // Older installs used unique(camera_id, period).
        try {
            Schema::table('camera_inspections', function (Blueprint $table) {
                $table->dropUnique('camera_inspections_camera_id_period_unique');
            });
        } catch (\Throwable) {
            // Index may already be absent on fresh schema.
        }

        try {
            Schema::table('camera_inspections', function (Blueprint $table) {
                $table->unique(['camera_id', 'period', 'round'], 'camera_inspections_camera_id_period_round_unique');
            });
        } catch (\Throwable) {
            // Unique may already exist on fresh schema.
        }
    }

    public function down(): void
    {
        try {
            Schema::table('camera_inspections', function (Blueprint $table) {
                $table->dropUnique('camera_inspections_camera_id_period_round_unique');
            });
        } catch (\Throwable) {
        }

        $duplicates = DB::table('camera_inspections')
            ->select('camera_id', 'period')
            ->groupBy('camera_id', 'period')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $row) {
            $keepId = DB::table('camera_inspections')
                ->where('camera_id', $row->camera_id)
                ->where('period', $row->period)
                ->orderByDesc('round')
                ->orderByDesc('id')
                ->value('id');

            DB::table('camera_inspections')
                ->where('camera_id', $row->camera_id)
                ->where('period', $row->period)
                ->where('id', '!=', $keepId)
                ->delete();
        }

        if (Schema::hasColumn('camera_inspections', 'round')) {
            Schema::table('camera_inspections', function (Blueprint $table) {
                $table->dropColumn('round');
            });
        }

        try {
            Schema::table('camera_inspections', function (Blueprint $table) {
                $table->unique(['camera_id', 'period'], 'camera_inspections_camera_id_period_unique');
            });
        } catch (\Throwable) {
        }
    }
};
