ALTER TABLE {members} ADD COLUMN IF NOT EXISTS news_since DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'What is newer is in the list of news';
CREATE TABLE IF NOT EXISTS {journal} (
  uid CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  campaign_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  readers ENUM('me','gm','party') NOT NULL DEFAULT 'me' COMMENT 'Only me is never shown to game masters',
  title VARCHAR(150) NOT NULL,
  body MEDIUMTEXT NOT NULL COMMENT 'A copy for searching. The text is in the file.',
  created_at DATETIME NOT NULL,
  shared_at DATETIME NOT NULL COMMENT 'When more people could last begin to read it',
  KEY (campaign_id, created_at),
  FOREIGN KEY (campaign_id) REFERENCES {campaigns} (id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES {users} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS {comments} (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  campaign_id INT UNSIGNED NOT NULL,
  note_uid CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  edited_at DATETIME NULL,
  KEY (campaign_id, note_uid),
  FOREIGN KEY (campaign_id) REFERENCES {campaigns} (id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES {users} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS {messages} (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  campaign_id INT UNSIGNED NOT NULL,
  player_id INT UNSIGNED NOT NULL COMMENT 'The player whose conversation with the game masters it is in',
  user_id INT UNSIGNED NOT NULL COMMENT 'Who wrote it',
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY (campaign_id, player_id),
  FOREIGN KEY (campaign_id) REFERENCES {campaigns} (id) ON DELETE CASCADE,
  FOREIGN KEY (player_id) REFERENCES {users} (id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES {users} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS {message_reads} (
  campaign_id INT UNSIGNED NOT NULL,
  player_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  last_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (campaign_id, player_id, user_id),
  FOREIGN KEY (campaign_id) REFERENCES {campaigns} (id) ON DELETE CASCADE,
  FOREIGN KEY (player_id) REFERENCES {users} (id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES {users} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
