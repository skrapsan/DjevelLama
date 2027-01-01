ALTER TABLE {worlds} ADD COLUMN IF NOT EXISTS is_library TINYINT NOT NULL DEFAULT 0 COMMENT 'Holds rules instead of a world';
ALTER TABLE {worlds} ADD COLUMN IF NOT EXISTS is_shared TINYINT NOT NULL DEFAULT 0 COMMENT 'Every game master may use this library';
CREATE TABLE IF NOT EXISTS {campaign_libraries} (
  campaign_id INT UNSIGNED NOT NULL,
  library_id INT UNSIGNED NOT NULL,
  open_types VARCHAR(255) CHARACTER SET ascii NOT NULL DEFAULT '' COMMENT 'Types that players can read at once, with commas between',
  PRIMARY KEY (campaign_id, library_id),
  FOREIGN KEY (campaign_id) REFERENCES {campaigns} (id) ON DELETE CASCADE,
  FOREIGN KEY (library_id) REFERENCES {worlds} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
