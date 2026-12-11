-- Compatibility bridge for staff/admin modules from feature/admin against FlyHigh's normalized schema.
-- Existing normalized columns remain canonical; triggers keep legacy names synchronized.
ALTER TABLE payment_transactions
  ADD COLUMN transaction_reference VARCHAR(150) NULL,
  ADD COLUMN transaction_code VARCHAR(255) NULL,
  ADD COLUMN transaction_status VARCHAR(30) NULL,
  ADD COLUMN amount DECIMAL(12,2) NULL,
  ADD COLUMN created_at DATETIME NULL,
  ADD COLUMN verified_at DATETIME NULL,
  ADD COLUMN staff_note TEXT NULL,
  ADD UNIQUE KEY uq_payment_transactions_legacy_ref (transaction_reference);
UPDATE payment_transactions SET transaction_reference=sepay_transaction_id, transaction_code=transfer_content,
  transaction_status=status, amount=received_amount, created_at=submitted_at, verified_at=received_at,
  staff_note=verify_note;

ALTER TABLE payments
  ADD COLUMN payment_code VARCHAR(30) NULL,
  ADD COLUMN payment_method VARCHAR(50) NULL,
  ADD COLUMN payment_status VARCHAR(30) NULL;
UPDATE payments SET payment_code=payment_type, payment_method=method, payment_status=status;

ALTER TABLE cancellation_requests
  ADD COLUMN request_status VARCHAR(30) NULL,
  ADD COLUMN staff_note TEXT NULL;
UPDATE cancellation_requests SET request_status=status, staff_note=reject_reason;

ALTER TABLE refunds
  ADD COLUMN refund_status VARCHAR(30) NULL,
  ADD COLUMN refund_amount DECIMAL(12,2) NULL,
  ADD COLUMN transaction_reference VARCHAR(150) NULL,
  ADD UNIQUE KEY uq_refunds_legacy_ref (transaction_reference);
UPDATE refunds SET refund_status=status, refund_amount=COALESCE(actual_amount,proposed_amount);

ALTER TABLE review_reports ADD COLUMN report_status VARCHAR(30) NULL;
UPDATE review_reports SET report_status=status;

ALTER TABLE support_requests
  ADD COLUMN request_status VARCHAR(30) NULL,
  ADD COLUMN staff_note TEXT NULL,
  ADD COLUMN resolved_at DATETIME NULL;
UPDATE support_requests SET request_status=status;

ALTER TABLE posts
  ADD COLUMN slug VARCHAR(220) NULL,
  ADD COLUMN published_at DATETIME NULL,
  ADD UNIQUE KEY uq_posts_slug (slug);
UPDATE posts SET slug=CONCAT('post-',id) WHERE slug IS NULL OR slug='';

DELIMITER $$
CREATE TRIGGER compat_payment_transactions_bi BEFORE INSERT ON payment_transactions FOR EACH ROW
BEGIN
  SET NEW.transaction_reference=COALESCE(NEW.transaction_reference,NEW.sepay_transaction_id);
  SET NEW.sepay_transaction_id=COALESCE(NEW.sepay_transaction_id,NEW.transaction_reference);
  SET NEW.transaction_code=COALESCE(NEW.transaction_code,NEW.transfer_content);
  SET NEW.transfer_content=COALESCE(NEW.transfer_content,NEW.transaction_code);
  SET NEW.transaction_status=COALESCE(NEW.transaction_status,NEW.status,'pending');
  SET NEW.status=COALESCE(NEW.status,NEW.transaction_status,'pending');
  SET NEW.amount=COALESCE(NEW.amount,NEW.received_amount);
  SET NEW.received_amount=COALESCE(NEW.received_amount,NEW.amount);
  SET NEW.created_at=COALESCE(NEW.created_at,NEW.submitted_at);
  SET NEW.submitted_at=COALESCE(NEW.submitted_at,NEW.created_at);
  SET NEW.verified_at=COALESCE(NEW.verified_at,NEW.received_at);
  SET NEW.received_at=COALESCE(NEW.received_at,NEW.verified_at);
  SET NEW.staff_note=COALESCE(NEW.staff_note,NEW.verify_note);
  SET NEW.verify_note=COALESCE(NEW.verify_note,NEW.staff_note);
END$$
CREATE TRIGGER compat_payment_transactions_bu BEFORE UPDATE ON payment_transactions FOR EACH ROW
BEGIN
  IF NOT (NEW.transaction_reference <=> OLD.transaction_reference) THEN SET NEW.sepay_transaction_id=NEW.transaction_reference; ELSE SET NEW.transaction_reference=NEW.sepay_transaction_id; END IF;
  IF NOT (NEW.transaction_code <=> OLD.transaction_code) THEN SET NEW.transfer_content=NEW.transaction_code; ELSE SET NEW.transaction_code=NEW.transfer_content; END IF;
  IF NOT (NEW.transaction_status <=> OLD.transaction_status) THEN SET NEW.status=NEW.transaction_status; ELSE SET NEW.transaction_status=NEW.status; END IF;
  IF NOT (NEW.amount <=> OLD.amount) THEN SET NEW.received_amount=NEW.amount; ELSE SET NEW.amount=NEW.received_amount; END IF;
  IF NOT (NEW.created_at <=> OLD.created_at) THEN SET NEW.submitted_at=NEW.created_at; ELSE SET NEW.created_at=NEW.submitted_at; END IF;
  IF NOT (NEW.verified_at <=> OLD.verified_at) THEN SET NEW.received_at=NEW.verified_at; ELSE SET NEW.verified_at=NEW.received_at; END IF;
  IF NOT (NEW.staff_note <=> OLD.staff_note) THEN SET NEW.verify_note=NEW.staff_note; ELSE SET NEW.staff_note=NEW.verify_note; END IF;
END$$
CREATE TRIGGER compat_payments_bi BEFORE INSERT ON payments FOR EACH ROW
BEGIN
  SET NEW.payment_code=COALESCE(NEW.payment_code,NEW.payment_type);
  SET NEW.payment_type=COALESCE(NEW.payment_type,NEW.payment_code);
  SET NEW.payment_method=COALESCE(NEW.payment_method,NEW.method);
  SET NEW.method=COALESCE(NEW.method,NEW.payment_method);
  SET NEW.payment_status=COALESCE(NEW.payment_status,NEW.status,'pending');
  SET NEW.status=COALESCE(NEW.status,NEW.payment_status,'pending');
END$$
CREATE TRIGGER compat_payments_bu BEFORE UPDATE ON payments FOR EACH ROW
BEGIN
  IF NOT (NEW.payment_code <=> OLD.payment_code) THEN SET NEW.payment_type=NEW.payment_code; ELSE SET NEW.payment_code=NEW.payment_type; END IF;
  IF NOT (NEW.payment_method <=> OLD.payment_method) THEN SET NEW.method=NEW.payment_method; ELSE SET NEW.payment_method=NEW.method; END IF;
  IF NOT (NEW.payment_status <=> OLD.payment_status) THEN SET NEW.status=NEW.payment_status; ELSE SET NEW.payment_status=NEW.status; END IF;
END$$
CREATE TRIGGER compat_cancellation_requests_bi BEFORE INSERT ON cancellation_requests FOR EACH ROW
BEGIN
  SET NEW.request_status=COALESCE(NEW.request_status,NEW.status,'pending'); SET NEW.status=COALESCE(NEW.status,NEW.request_status,'pending');
  SET NEW.staff_note=COALESCE(NEW.staff_note,NEW.reject_reason); SET NEW.reject_reason=COALESCE(NEW.reject_reason,NEW.staff_note);
END$$
CREATE TRIGGER compat_cancellation_requests_bu BEFORE UPDATE ON cancellation_requests FOR EACH ROW
BEGIN
  IF NOT (NEW.request_status <=> OLD.request_status) THEN SET NEW.status=NEW.request_status; ELSE SET NEW.request_status=NEW.status; END IF;
  IF NOT (NEW.staff_note <=> OLD.staff_note) THEN SET NEW.reject_reason=NEW.staff_note; ELSE SET NEW.staff_note=NEW.reject_reason; END IF;
END$$
CREATE TRIGGER compat_refunds_bi BEFORE INSERT ON refunds FOR EACH ROW
BEGIN
  SET NEW.refund_status=COALESCE(NEW.refund_status,NEW.status,'pending'); SET NEW.status=COALESCE(NEW.status,NEW.refund_status,'pending');
  SET NEW.refund_amount=COALESCE(NEW.refund_amount,NEW.actual_amount,NEW.proposed_amount);
  SET NEW.actual_amount=COALESCE(NEW.actual_amount,NEW.refund_amount);
END$$
CREATE TRIGGER compat_refunds_bu BEFORE UPDATE ON refunds FOR EACH ROW
BEGIN
  IF NOT (NEW.refund_status <=> OLD.refund_status) THEN SET NEW.status=NEW.refund_status; ELSE SET NEW.refund_status=NEW.status; END IF;
  IF NOT (NEW.refund_amount <=> OLD.refund_amount) THEN SET NEW.actual_amount=NEW.refund_amount; ELSE SET NEW.refund_amount=COALESCE(NEW.actual_amount,NEW.proposed_amount); END IF;
END$$
CREATE TRIGGER compat_review_reports_bi BEFORE INSERT ON review_reports FOR EACH ROW
BEGIN SET NEW.report_status=COALESCE(NEW.report_status,NEW.status,'pending'); SET NEW.status=COALESCE(NEW.status,NEW.report_status,'pending'); END$$
CREATE TRIGGER compat_review_reports_bu BEFORE UPDATE ON review_reports FOR EACH ROW
BEGIN IF NOT (NEW.report_status <=> OLD.report_status) THEN SET NEW.status=NEW.report_status; ELSE SET NEW.report_status=NEW.status; END IF; END$$
CREATE TRIGGER compat_support_requests_bi BEFORE INSERT ON support_requests FOR EACH ROW
BEGIN SET NEW.request_status=COALESCE(NEW.request_status,NEW.status,'pending'); SET NEW.status=COALESCE(NEW.status,NEW.request_status,'pending'); END$$
CREATE TRIGGER compat_support_requests_bu BEFORE UPDATE ON support_requests FOR EACH ROW
BEGIN IF NOT (NEW.request_status <=> OLD.request_status) THEN SET NEW.status=NEW.request_status; ELSE SET NEW.request_status=NEW.status; END IF; END$$
DELIMITER ;
