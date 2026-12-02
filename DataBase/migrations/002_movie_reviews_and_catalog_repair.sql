CREATE TABLE movie_reviews (
  user_id int(4) NOT NULL,
  mov_id int(4) NOT NULL,
  body varchar(1000) NOT NULL,
  updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, mov_id),
  KEY reviews_by_movie (mov_id, updated_at, user_id),
  CONSTRAINT reviews_user FOREIGN KEY (user_id) REFERENCES user_details(user_id) ON DELETE CASCADE,
  CONSTRAINT reviews_movie FOREIGN KEY (mov_id) REFERENCES movies(mov_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

UPDATE movies SET rating = 'U/A'
WHERE rating REGEXP '^[0-9]+([.][0-9]+)?$'
AND (mov_id, mov_name, year) IN (
  (22, 'Love Today', 2022),
  (68, 'HIT 3', 2025),
  (73, 'F1', 2025),
  (76, 'Thunderbolts', 2025),
  (80, 'Kesari Chapter 2', 2025)
);
