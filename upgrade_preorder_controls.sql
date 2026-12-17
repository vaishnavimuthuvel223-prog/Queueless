-- Run once on an existing QueueLess database.
-- Keeps the two earliest active future pickup windows and preserves
-- all rows and bookings by disabling (not deleting) the extra windows.
ALTER TABLE canteen_settings
  ADD COLUMN preorders_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER is_open,
  ADD CONSTRAINT chk_settings_preorders_enabled CHECK (preorders_enabled IN (0,1));

UPDATE pickup_slots AS ps
JOIN (
  SELECT id, ROW_NUMBER() OVER (ORDER BY slot_date, start_time, id) AS slot_rank
  FROM pickup_slots
  WHERE is_active = 1
    AND (slot_date > CURDATE() OR (slot_date = CURDATE() AND end_time > CURTIME()))
) AS ranked ON ranked.id = ps.id
SET ps.is_active = 0
WHERE ranked.slot_rank > 2;
