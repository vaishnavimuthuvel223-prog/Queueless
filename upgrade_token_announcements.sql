-- Run once on an existing database to enable admin token calls on the TV.
CREATE TABLE IF NOT EXISTS display_token_announcements (
  id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id             BIGINT UNSIGNED NOT NULL,
  token_date           DATE NOT NULL,
  token_number         INT UNSIGNED NOT NULL,
  announced_by_user_id INT UNSIGNED NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_display_calls_date_id (token_date, id),
  KEY idx_display_calls_order (order_id),
  CONSTRAINT fk_display_calls_order FOREIGN KEY (order_id)
    REFERENCES orders (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_display_calls_user FOREIGN KEY (announced_by_user_id)
    REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Allow anonymous calls from an intentionally public admin panel.
ALTER TABLE display_token_announcements
  DROP FOREIGN KEY fk_display_calls_user;

ALTER TABLE display_token_announcements
  MODIFY announced_by_user_id INT UNSIGNED NULL;

ALTER TABLE display_token_announcements
  ADD CONSTRAINT fk_display_calls_user FOREIGN KEY (announced_by_user_id)
    REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE;
