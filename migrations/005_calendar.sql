-- The campaign's current date in the game world. Month 0 means it has to be set again.
ALTER TABLE {campaigns}
  ADD COLUMN IF NOT EXISTS calendar_uid CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD COLUMN IF NOT EXISTS today_year INT NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS today_month SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS today_day SMALLINT UNSIGNED NOT NULL DEFAULT 0;
