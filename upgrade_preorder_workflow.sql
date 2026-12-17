-- Run once on an existing QueueLess database to separate preorders from
-- on-campus OTP orders. Existing orders keep service_fee = 0.
ALTER TABLE orders
  MODIFY ordering_channel ENUM('remote_web','counter','preorder') NOT NULL,
  ADD COLUMN service_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER discount_amount,
  DROP CONSTRAINT chk_orders_total,
  DROP CONSTRAINT chk_orders_channel;

ALTER TABLE orders
  ADD CONSTRAINT chk_orders_total
    CHECK (total_amount = subtotal - discount_amount + service_fee),
  ADD CONSTRAINT chk_orders_channel CHECK (
       (order_type = 'counter' AND ordering_channel = 'counter'
          AND verification_method IN ('staff_verification','not_applicable'))
    OR (order_type = 'online' AND ordering_channel = 'remote_web'
          AND verification_method IN ('otp','qr'))
    OR (order_type = 'online' AND ordering_channel = 'preorder'
          AND verification_method = 'not_applicable')
  );

-- New slots default to 50 preorder places. Existing admin-set capacities
-- are preserved and can be changed from Admin > Pickup slots.
ALTER TABLE pickup_slots
  MODIFY max_capacity SMALLINT UNSIGNED NOT NULL DEFAULT 50;
