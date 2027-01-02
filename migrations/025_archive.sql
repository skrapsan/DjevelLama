ALTER TABLE {campaigns} ADD COLUMN IF NOT EXISTS archived_at DATETIME NULL COMMENT 'It is over, and is kept apart on the front page. Everything in it works as before.';
