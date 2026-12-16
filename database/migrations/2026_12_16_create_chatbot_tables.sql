-- FlyHigh AI Assistant: conversation history and server-side quota counters.
-- Additive only; this migration does not alter existing FlyHigh tables.

CREATE TABLE IF NOT EXISTS `chat_conversations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `public_id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `guest_token_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `title` VARCHAR(160) NOT NULL DEFAULT 'Cuộc trò chuyện mới',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_chat_conversations_public_id` (`public_id`),
  KEY `idx_chat_conversations_user_updated` (`user_id`, `updated_at`),
  KEY `idx_chat_conversations_guest_updated` (`guest_token_hash`, `updated_at`),
  KEY `idx_chat_conversations_expires` (`expires_at`),
  CONSTRAINT `fk_fha_chat_conversations_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_fha_chat_conversation_owner` CHECK (
    (`user_id` IS NOT NULL AND `guest_token_hash` IS NULL)
    OR (`user_id` IS NULL AND `guest_token_hash` IS NOT NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_messages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conversation_id` BIGINT UNSIGNED NOT NULL,
  `role` ENUM('user', 'assistant') NOT NULL,
  `content` TEXT NOT NULL,
  `status` ENUM('pending', 'complete', 'failed') NOT NULL DEFAULT 'complete',
  `input_tokens` INT UNSIGNED NULL,
  `output_tokens` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_chat_messages_conversation_id` (`conversation_id`, `id`),
  KEY `idx_chat_messages_created_at` (`created_at`),
  CONSTRAINT `fk_fha_chat_messages_conversation` FOREIGN KEY (`conversation_id`) REFERENCES `chat_conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_usage_windows` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_type` ENUM('guest', 'user') NOT NULL,
  `actor_key` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `window_type` ENUM('minute', 'day') NOT NULL,
  `window_start_utc` DATETIME NOT NULL,
  `request_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `input_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
  `output_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_chat_usage_actor_window` (`actor_type`, `actor_key`, `window_type`, `window_start_utc`),
  KEY `idx_chat_usage_expires` (`expires_at`),
  CONSTRAINT `chk_fha_chat_usage_nonnegative` CHECK (`request_count` >= 0 AND `input_tokens` >= 0 AND `output_tokens` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;