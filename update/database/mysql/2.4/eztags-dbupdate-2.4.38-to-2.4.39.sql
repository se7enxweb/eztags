-- The language columns hold 64 bits: 62 content languages instead of 30.
-- Not needed after ./console exp:upgrade. Can run twice; keeps every value.
ALTER TABLE `eztags`
  MODIFY COLUMN `main_language_id` bigint(20) NOT NULL default '0',
  MODIFY COLUMN `language_mask` bigint(20) NOT NULL default '0';
ALTER TABLE `eztags_keyword`
  MODIFY COLUMN `language_id` bigint(20) NOT NULL default '0';
