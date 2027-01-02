ALTER TABLE {worlds} ADD COLUMN IF NOT EXISTS theme VARCHAR(40) NULL COMMENT 'How it looks. NULL follows the site';
ALTER TABLE {campaigns} ADD COLUMN IF NOT EXISTS theme VARCHAR(40) NULL COMMENT 'NULL follows the world';
ALTER TABLE {users} ADD COLUMN IF NOT EXISTS theme VARCHAR(40) NULL COMMENT 'One theme everywhere, instead of those others choose';
