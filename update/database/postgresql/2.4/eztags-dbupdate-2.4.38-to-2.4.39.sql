-- The language columns hold 64 bits: 62 content languages instead of 30.
-- Not needed after ./console exp:upgrade. Can run twice; keeps every value.
ALTER TABLE eztags
  ALTER COLUMN main_language_id TYPE bigint,
  ALTER COLUMN language_mask TYPE bigint;
ALTER TABLE eztags_keyword
  ALTER COLUMN language_id TYPE bigint;
