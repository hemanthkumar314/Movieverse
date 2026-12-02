CREATE TABLE movie_release_sync (
  mov_id int(4) NOT NULL,
  tmdb_id int unsigned NOT NULL,
  imdb_id varchar(20) CHARACTER SET ascii DEFAULT NULL,
  release_date date DEFAULT NULL,
  synced_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (mov_id),
  UNIQUE KEY release_tmdb_id (tmdb_id),
  UNIQUE KEY release_imdb_id (imdb_id),
  CONSTRAINT release_sync_movie FOREIGN KEY (mov_id) REFERENCES movies(mov_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
