ALTER TABLE {worlds} ADD COLUMN IF NOT EXISTS ask_tables TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'A new world asks its game master about the random tables until they answer';
