ALTER TABLE {notes}
  ADD COLUMN IF NOT EXISTS parent_uid CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER campaign_id,
  ADD INDEX IF NOT EXISTS parent (world_id, parent_uid);

ALTER TABLE {users} ADD COLUMN IF NOT EXISTS nav_mode ENUM('tree','type') NOT NULL DEFAULT 'tree';
