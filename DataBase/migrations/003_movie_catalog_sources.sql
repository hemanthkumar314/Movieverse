CREATE TABLE movie_catalog_sources (
  mov_id int(4) NOT NULL,
  imdb_id varchar(20) CHARACTER SET ascii NOT NULL,
  imdb_votes int unsigned NOT NULL,
  box_office_path varchar(64) CHARACTER SET ascii NOT NULL,
  worldwide_gross_usd bigint unsigned NOT NULL,
  worldwide_rank smallint unsigned NOT NULL,
  snapshot_date date NOT NULL,
  PRIMARY KEY (mov_id),
  UNIQUE KEY source_imdb_id (imdb_id),
  CONSTRAINT catalog_source_movie FOREIGN KEY (mov_id) REFERENCES movies(mov_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
