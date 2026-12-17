-- Add ten zero-value ready tokens to an existing database for manual testing.
-- Safe to run again: existing TEST TOKEN CALL rows for today prevent duplicates.
START TRANSACTION;

INSERT INTO token_sequences (token_date, last_number)
SELECT CURDATE(), COALESCE(MAX(token_number), 0)
FROM orders
WHERE token_date = CURDATE()
ON DUPLICATE KEY UPDATE last_number = GREATEST(last_number, VALUES(last_number));

UPDATE token_sequences
SET last_number = last_number + 10
WHERE token_date = CURDATE()
  AND NOT EXISTS (
    SELECT 1 FROM orders
    WHERE token_date = CURDATE() AND notes LIKE 'TEST TOKEN CALL%'
  );

INSERT INTO orders
  (token_number, token_date, order_type, ordering_channel, verification_method, verification_status,
   subtotal, discount_amount, service_fee, total_amount, payment_method, payment_status,
   order_status, pickup_grace_minutes, notes, accepted_at, ready_at)
SELECT ts.last_number - 10 + sample.number, CURDATE(), 'counter', 'counter',
       'staff_verification', 'not_required', 0, 0, 0, 0, 'cash', 'pending',
       'ready', 10, CONCAT('TEST TOKEN CALL ', sample.number), NOW(), NOW()
FROM token_sequences ts
CROSS JOIN (
  SELECT 1 AS number UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5
  UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10
) sample
WHERE ts.token_date = CURDATE()
  AND NOT EXISTS (
    SELECT 1 FROM orders
    WHERE token_date = CURDATE() AND notes LIKE 'TEST TOKEN CALL%'
  );

INSERT INTO order_items
  (order_id, menu_item_id, item_name_snapshot, unit_price, unit_cost_at_order, quantity, discount_amount, line_total)
SELECT o.id, m.id, o.notes, 0.00, NULL, 1, 0.00, 0.00
FROM orders o
JOIN (SELECT id FROM menu_items ORDER BY id LIMIT 1) m
WHERE o.token_date = CURDATE() AND o.notes LIKE 'TEST TOKEN CALL%'
  AND NOT EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id);

COMMIT;
