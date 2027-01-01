ALTER TABLE {campaigns} ADD COLUMN IF NOT EXISTS game_system VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NULL COMMENT 'Which set of fields its notes have. See src/Notes/Fields.php.';
ALTER TABLE {worlds} ADD COLUMN IF NOT EXISTS game_system VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NULL COMMENT 'Its main one, which new campaigns start with';

-- The fields of notes, for sorting and filtering lists. Rebuilt from the files, like the other note_ tables.
CREATE TABLE IF NOT EXISTS {note_stats} (
  note_id INT UNSIGNED NOT NULL,
  field_key CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'Stands for the game system, the type of note and the name of the field',
  value TEXT NOT NULL,
  number DOUBLE NULL,
  PRIMARY KEY (note_id, field_key),
  FOREIGN KEY (note_id) REFERENCES {notes} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
