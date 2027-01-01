ALTER TABLE {notes} ADD COLUMN IF NOT EXISTS tags TEXT NULL COMMENT 'A JSON list, from the file. NULL until someone needs it, for notes from before this column.';
