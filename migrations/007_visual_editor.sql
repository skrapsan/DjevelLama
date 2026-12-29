-- Whether someone writes notes in the visual editor or as Markdown.
ALTER TABLE {users} ADD COLUMN IF NOT EXISTS visual_editor TINYINT(1) NOT NULL DEFAULT 0;
