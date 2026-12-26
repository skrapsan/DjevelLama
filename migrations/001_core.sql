CREATE TABLE {users} (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(40) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  is_admin TINYINT NOT NULL DEFAULT 0,
  is_active TINYINT NOT NULL DEFAULT 1,
  auth_version INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {login_failures} (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bucket CHAR(64) CHARACTER SET ascii NOT NULL,
  failed_at DATETIME NOT NULL,
  KEY (bucket, failed_at)
) ENGINE=InnoDB;

CREATE TABLE {worlds} (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(80) CHARACTER SET ascii NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  owner_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (owner_id) REFERENCES {users} (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {campaigns} (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  world_id INT UNSIGNED NOT NULL,
  slug VARCHAR(80) CHARACTER SET ascii NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  summary VARCHAR(1000) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  FOREIGN KEY (world_id) REFERENCES {worlds} (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {members} (
  campaign_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  role ENUM('gm','cogm','player','observer') NOT NULL,
  PRIMARY KEY (campaign_id, user_id),
  FOREIGN KEY (campaign_id) REFERENCES {campaigns} (id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES {users} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {invites} (
  token_hash CHAR(64) CHARACTER SET ascii PRIMARY KEY,
  campaign_id INT UNSIGNED NOT NULL,
  role ENUM('cogm','player','observer') NOT NULL,
  expires_at DATETIME NOT NULL,
  FOREIGN KEY (campaign_id) REFERENCES {campaigns} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {notes} (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uid CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
  world_id INT UNSIGNED NOT NULL,
  campaign_id INT UNSIGNED NULL,
  type VARCHAR(30) CHARACTER SET ascii NOT NULL,
  title VARCHAR(150) NOT NULL,
  path VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY (world_id, campaign_id, type),
  FOREIGN KEY (world_id) REFERENCES {worlds} (id) ON DELETE CASCADE,
  FOREIGN KEY (campaign_id) REFERENCES {campaigns} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {note_names} (
  note_id INT UNSIGNED NOT NULL,
  name_key VARCHAR(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  is_alias TINYINT NOT NULL,
  PRIMARY KEY (note_id, name_key),
  KEY (name_key),
  FOREIGN KEY (note_id) REFERENCES {notes} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {note_links} (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  note_id INT UNSIGNED NOT NULL,
  target_key VARCHAR(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  secret_path VARCHAR(255) CHARACTER SET ascii NOT NULL DEFAULT '',
  KEY (target_key),
  FOREIGN KEY (note_id) REFERENCES {notes} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {note_chunks} (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  note_id INT UNSIGNED NOT NULL,
  secret_path VARCHAR(255) CHARACTER SET ascii NOT NULL DEFAULT '',
  body MEDIUMTEXT NOT NULL,
  FOREIGN KEY (note_id) REFERENCES {notes} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {reveals} (
  campaign_id INT UNSIGNED NOT NULL,
  note_uid CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  secret_key VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  user_id INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 means the whole party',
  created_at DATETIME NOT NULL,
  PRIMARY KEY (campaign_id, note_uid, secret_key, user_id),
  FOREIGN KEY (campaign_id) REFERENCES {campaigns} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
