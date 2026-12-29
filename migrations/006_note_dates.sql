-- When notes happen in the game world. Rebuilt from the files, like the other note_ tables.
CREATE TABLE IF NOT EXISTS {note_dates} (
  note_id INT UNSIGNED PRIMARY KEY,
  calendar_uid CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  start_year INT NOT NULL,
  start_month SMALLINT UNSIGNED NOT NULL COMMENT '0 when the month was removed from the calendar',
  start_day SMALLINT UNSIGNED NOT NULL,
  end_year INT NOT NULL,
  end_month SMALLINT UNSIGNED NOT NULL,
  end_day SMALLINT UNSIGNED NOT NULL,
  yearly TINYINT(1) NOT NULL DEFAULT 0,
  KEY (calendar_uid),
  FOREIGN KEY (note_id) REFERENCES {notes} (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
