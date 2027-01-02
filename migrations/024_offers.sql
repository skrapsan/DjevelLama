CREATE TABLE IF NOT EXISTS {offers} (
  campaign_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  role ENUM('cogm','player','observer') NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (campaign_id, user_id),
  KEY (user_id),
  FOREIGN KEY (campaign_id) REFERENCES {campaigns} (id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES {users} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='People an import wants to add to a campaign, until they answer';
