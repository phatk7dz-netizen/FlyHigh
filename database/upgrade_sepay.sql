-- Run once against the existing FlyHigh database.
ALTER TABLE payment_transactions
  ADD COLUMN sepay_transaction_id VARCHAR(80) NULL,
  ADD COLUMN expected_amount DECIMAL(12,2) NULL,
  ADD UNIQUE KEY uq_payment_transactions_sepay (sepay_transaction_id),
  ADD UNIQUE KEY uq_payment_transfer_reference (transfer_content);

CREATE TABLE IF NOT EXISTS sepay_webhook_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sepay_transaction_id VARCHAR(80) NOT NULL,
  payload JSON NOT NULL,
  processing_status VARCHAR(50) NOT NULL DEFAULT 'received',
  received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sepay_event_transaction (sepay_transaction_id)
) ENGINE=InnoDB;
