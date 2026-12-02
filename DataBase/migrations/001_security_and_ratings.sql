ALTER TABLE user_details ADD UNIQUE KEY user_name_unique (name);
ALTER TABLE user_details ADD UNIQUE KEY user_email_unique (email);
ALTER TABLE admin_details ADD UNIQUE KEY admin_name_unique (name);
ALTER TABLE admin_details ADD UNIQUE KEY admin_email_unique (email);

CREATE TABLE user_ratings (
  user_id int(4) NOT NULL,
  mov_id int(4) NOT NULL,
  score decimal(3,1) NOT NULL,
  updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, mov_id),
  KEY ratings_movie (mov_id),
  CONSTRAINT ratings_user FOREIGN KEY (user_id) REFERENCES user_details(user_id) ON DELETE CASCADE,
  CONSTRAINT ratings_movie FOREIGN KEY (mov_id) REFERENCES movies(mov_id) ON DELETE CASCADE,
  CONSTRAINT valid_score CHECK (score >= 1 AND score <= 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE password_resets (
  user_id int(4) NOT NULL,
  token_hash char(64) NOT NULL,
  created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at datetime NOT NULL,
  PRIMARY KEY (user_id),
  UNIQUE KEY reset_token_unique (token_hash),
  CONSTRAINT resets_user FOREIGN KEY (user_id) REFERENCES user_details(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
