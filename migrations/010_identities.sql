-- Accounts at Google or Discord that people log in with. The subject is the id the provider gives them, which never changes.
CREATE TABLE IF NOT EXISTS {identities} (
  provider VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  subject VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  label VARCHAR(254) NOT NULL COMMENT 'Shown to its owner, to tell which account it is',
  created_at DATETIME NOT NULL,
  PRIMARY KEY (provider, subject),
  UNIQUE KEY (user_id, provider),
  FOREIGN KEY (user_id) REFERENCES {users} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Requests from people who came through Google or Discord. They have no password, so password_hash is empty.
ALTER TABLE {sign_ups}
  ADD COLUMN IF NOT EXISTS provider VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD COLUMN IF NOT EXISTS subject VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD COLUMN IF NOT EXISTS label VARCHAR(254) NOT NULL DEFAULT '',
  ADD UNIQUE INDEX IF NOT EXISTS identity (provider, subject);
