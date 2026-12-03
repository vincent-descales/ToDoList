CREATE TABLE IF NOT EXISTS tasks (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	user_id BIGINT UNSIGNED NOT NULL,
	title VARCHAR(72) NOT NULL,
	description TEXT NULL,
	due_date DATE NULL,
	priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
	status ENUM('todo', 'in_progress', 'done') NOT NULL DEFAULT 'todo',
	created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
	updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	PRIMARY KEY (id),
	KEY idx_tasks_user_status (user_id, status),
	CONSTRAINT fk_tasks_user
		FOREIGN KEY (user_id) REFERENCES users (id)
		ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
