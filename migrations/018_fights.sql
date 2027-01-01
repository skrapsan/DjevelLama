CREATE TABLE IF NOT EXISTS {fights} (
  campaign_id INT UNSIGNED NOT NULL PRIMARY KEY COMMENT 'A campaign has one fight at a time',
  version INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Counts up with each change, so two game masters cannot overwrite each other',
  round INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 until it begins, and then players can see it',
  state MEDIUMTEXT NOT NULL COMMENT 'JSON, see src/Notes/Fight.php',
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (campaign_id) REFERENCES {campaigns} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
