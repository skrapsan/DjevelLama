ALTER TABLE {worlds} ADD COLUMN IF NOT EXISTS picture CHAR(24) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE COMMENT 'File name in data/pictures. New for every picture.';
ALTER TABLE {campaigns} ADD COLUMN IF NOT EXISTS picture CHAR(24) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE COMMENT 'File name in data/pictures. New for every picture.';
