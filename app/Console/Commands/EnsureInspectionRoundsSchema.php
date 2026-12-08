<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class EnsureInspectionRoundsSchema extends Command
{
    protected $signature = 'cameras:ensure-inspection-rounds-schema';

    protected $description = 'Ensure camera_inspections supports multiple rounds per month (round column + unique index)';

    public function handle(): int
    {
        $connection = Schema::getConnection();
        $database = $connection->getDatabaseName();
        $this->info('Database: '.$database);

        if (! Schema::hasTable('camera_inspections')) {
            $this->error('Table camera_inspections not found.');

            return self::FAILURE;
        }

        if (! Schema::hasColumn('camera_inspections', 'round')) {
            $this->warn('Adding column round...');
            DB::statement('ALTER TABLE `camera_inspections` ADD COLUMN `round` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `period`');
            $this->info('Added column round.');
        } else {
            $this->info('Column round already exists.');
        }

        $indexes = collect(DB::select('SHOW INDEX FROM `camera_inspections`'))
            ->pluck('Key_name')
            ->unique()
            ->all();

        if (in_array('camera_inspections_camera_id_period_unique', $indexes, true)) {
            $this->warn('Dropping old unique index camera_inspections_camera_id_period_unique...');
            try {
                DB::statement('ALTER TABLE `camera_inspections` DROP INDEX `camera_inspections_camera_id_period_unique`');
                $this->info('Dropped old unique index.');
            } catch (Throwable $e) {
                $this->error('Failed to drop old unique index: '.$e->getMessage());

                return self::FAILURE;
            }
        } else {
            $this->info('Old unique index already absent.');
        }

        $indexes = collect(DB::select('SHOW INDEX FROM `camera_inspections`'))
            ->pluck('Key_name')
            ->unique()
            ->all();

        if (! in_array('camera_inspections_camera_id_period_round_unique', $indexes, true)) {
            $this->warn('Adding unique index camera_inspections_camera_id_period_round_unique...');
            try {
                DB::statement('ALTER TABLE `camera_inspections` ADD UNIQUE INDEX `camera_inspections_camera_id_period_round_unique` (`camera_id`, `period`, `round`)');
                $this->info('Added new unique index.');
            } catch (Throwable $e) {
                $this->error('Failed to add new unique index: '.$e->getMessage());

                return self::FAILURE;
            }
        } else {
            $this->info('New unique index already exists.');
        }

        $this->info('Schema is ready for multiple inspection rounds.');

        return self::SUCCESS;
    }
}
