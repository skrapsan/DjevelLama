ALTER TABLE {todos} ADD COLUMN IF NOT EXISTS position INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The order of what is left to do';
UPDATE {todos} SET position = id WHERE position = 0;
