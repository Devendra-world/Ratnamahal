-- ============================================================================
-- RatnaMahal — Safe Non-Destructive Cleanup Migration (ZIP 24)
-- Purpose:
--   Removes obsolete AI configuration keys from `site_settings` ONLY.
-- Safety guarantees:
--   - Does NOT drop, truncate, or reset any table.
--   - Does NOT delete products, categories, customers, orders, enquiries,
--     admin accounts, uploaded images, or staged `bulk_design_items`.
--   - 100% idempotent and InfinityFree MySQL/MariaDB compatible.
-- ============================================================================

DELETE FROM `site_settings`
WHERE `setting_key` IN (
    'ai_scanning_enabled',
    'ai_auto_scan_uploads',
    'ai_provider',
    'ai_model',
    'ai_vision_model',
    'ai_api_key',
    'ai_key_source_mode'
);
