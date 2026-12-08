-- SCi-Safety: allow multiple inspection/repair rounds per camera per month
-- Run manually by the developer on MySQL (do not auto-apply from the app).
-- Database: safetydb

-- 1) Add round column (existing rows become round 1)
ALTER TABLE `camera_inspections`
  ADD COLUMN `round` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `period`;

-- 2) Drop old unique key that blocked more than one inspection per month
ALTER TABLE `camera_inspections`
  DROP INDEX `camera_inspections_camera_id_period_unique`;

-- 3) New unique key: one row per camera + period + round
ALTER TABLE `camera_inspections`
  ADD UNIQUE INDEX `camera_inspections_camera_id_period_round_unique` (`camera_id`, `period`, `round`);

-- Optional verify:
-- SHOW INDEX FROM `camera_inspections`;
-- DESCRIBE `camera_inspections`;
