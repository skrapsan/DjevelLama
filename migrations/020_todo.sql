ALTER TABLE {worlds} ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL COMMENT 'Nobody sees it from then on. The owner can bring it back for 30 days.';
ALTER TABLE {users} ADD COLUMN IF NOT EXISTS todo_open TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Whether the to-do list beside the page is unfolded';
CREATE TABLE IF NOT EXISTS {todos} (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL COMMENT 'Whose private list it is in, or null in a shared one',
  campaign_id INT UNSIGNED NULL COMMENT 'The campaign whose game masters share it, or null in a private list',
  body VARCHAR(300) NOT NULL,
  created_at DATETIME NOT NULL,
  done_at DATETIME NULL,
  KEY (user_id),
  KEY (campaign_id),
  FOREIGN KEY (user_id) REFERENCES {users} (id) ON DELETE CASCADE,
  FOREIGN KEY (campaign_id) REFERENCES {campaigns} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
