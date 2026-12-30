ALTER TABLE {worlds} ADD COLUMN IF NOT EXISTS wiki_on TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Whether anyone can read what is public';

CREATE TABLE IF NOT EXISTS {public_reveals} (
  note_uid CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  secret_key VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  campaign_id INT UNSIGNED NOT NULL COMMENT 'The one the note belonged to when it was made public, or 0 for the world. It counts only while that is still so.',
  created_at DATETIME NOT NULL,
  PRIMARY KEY (note_uid, secret_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
