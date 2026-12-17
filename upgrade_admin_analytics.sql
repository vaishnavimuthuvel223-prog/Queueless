-- Run once on existing QueueLess databases to enable historical cost snapshots
-- and the admin profit report. Fresh installs already include these columns.
ALTER TABLE menu_items
  ADD COLUMN unit_cost DECIMAL(10,2) NULL DEFAULT NULL AFTER price;

ALTER TABLE order_items
  ADD COLUMN unit_cost_at_order DECIMAL(10,2) NULL AFTER unit_price;

-- Existing orders have no recorded item cost and are intentionally left NULL.
-- Enter menu-item costs in Admin > Menu to begin recording cost and gross margin.
