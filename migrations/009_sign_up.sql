-- Requests for an account. They become a row in users when an administrator approves them.
CREATE TABLE IF NOT EXISTS {sign_ups} (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
  username VARCHAR(40) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  message VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  confirmed_at DATETIME NULL COMMENT 'When the email address was confirmed. Until then nobody is asked to approve it, and it is dropped after a day.',
  KEY (username),
  KEY (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
