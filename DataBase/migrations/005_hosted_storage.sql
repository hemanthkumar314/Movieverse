CREATE TABLE movieverse_sessions (
  id varchar(128) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
  data mediumblob NOT NULL,
  expires_at bigint unsigned NOT NULL,
  KEY sessions_expiry (expires_at)
) ENGINE=InnoDB;

CREATE TABLE movieverse_posters (
  filename varchar(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
  mime varchar(20) CHARACTER SET ascii NOT NULL,
  data mediumblob NOT NULL
) ENGINE=InnoDB;
