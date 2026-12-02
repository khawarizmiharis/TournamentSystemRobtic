ALTER TABLE categories
    ADD COLUMN IF NOT EXISTS bracket_mode ENUM('none','group','knockout','group_knockout') NOT NULL DEFAULT 'none' AFTER use_bracket,
    ADD COLUMN IF NOT EXISTS participant_table VARCHAR(120) NULL DEFAULT NULL AFTER bracket_mode,
    ADD COLUMN IF NOT EXISTS bracket_key VARCHAR(150) NULL DEFAULT NULL AFTER participant_table;

UPDATE categories SET bracket_mode = 'group_knockout', participant_table = 'sumo_1kg', bracket_key = 'Sumo 1 Kg' WHERE slug = 'sumo-1kg';
UPDATE categories SET bracket_mode = 'group', participant_table = 'sumo_basic', bracket_key = 'Sumo Basic' WHERE slug = 'sumo-basic';
UPDATE categories SET bracket_mode = 'knockout', participant_table = 'robot_soccer_junior', bracket_key = 'Robot Soccer Junior' WHERE slug = 'robot-soccer-junior';
UPDATE categories SET bracket_mode = 'knockout', participant_table = 'robot_soccer_open_senior', bracket_key = 'Robot Soccer Senior' WHERE slug = 'robot-soccer-open-senior';
