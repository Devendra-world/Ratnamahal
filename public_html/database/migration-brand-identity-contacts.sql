-- ============================================================================
-- RatnaMahal — Safe Idempotent Migration: Premium Brand Identity & Contacts
-- Compatible with MySQL 8.0 / MariaDB 10.x (InfinityFree phpMyAdmin)
-- Does NOT drop or reset products, orders, customers, admins, or enquiries.
-- ============================================================================

INSERT INTO `site_settings` (`setting_key`, `setting_value`) VALUES
('brand_name', 'RATNAMAHAL'),
('brand_descriptor', 'ROYAL JEWELLERY HOUSE'),
('brand_tagline', 'The Art of Timeless Elegance.'),
('online_store_notice', 'RATNAMAHAL currently operates as an online jewellery store.'),
('brand_story_title', 'The Art of Timeless Elegance.'),
('brand_story_body', 'RATNAMAHAL is a Royal Jewellery House operating as a dedicated online store—presenting timeless genuine gold jewellery designs on a made-to-order basis alongside a curated online collection of imitation jewellery for everyday styling, celebrations, and special occasions.'),
('real_gold_division_name', 'RATNAMAHAL – REAL GOLD JEWELLERY'),
('real_gold_phone', '9737988789'),
('real_gold_location', 'Vaghanpole, Ratanpole, Ahmedabad, Gujarat, India'),
('real_gold_description', 'Discover timeless gold jewellery designs crafted to reflect your individuality. Our real gold jewellery is available on a made-to-order basis. Contact us to enquire about a design, discuss customization and receive a personalized quotation.'),
('imitation_division_name', 'RATNAMAHAL – IMITATION JEWELLERY'),
('imitation_description', 'Explore our curated collection of elegant imitation jewellery, featuring beautiful designs for everyday styling, celebrations and special occasions. Discover your favourite designs through our online store.'),
('imitation_contact_1_name', 'Devendra Patadiya'),
('imitation_contact_1_phone', '9106187776'),
('imitation_contact_2_name', 'Devashish Modi'),
('imitation_contact_2_phone', '9265643180'),
('contact_phone', '9737988789'),
('whatsapp_number', '+919737988789'),
('showroom_address', ''),
('show_gold_rates_public', '0')
ON DUPLICATE KEY UPDATE
  `setting_value` = VALUES(`setting_value`);

-- Clear placeholder demo email if untouched
UPDATE `site_settings`
SET `setting_value` = ''
WHERE `setting_key` = 'contact_email'
  AND `setting_value` = 'concierge@ratnamahal.example';

-- Update default hero banner copy only if still using the original seed text
UPDATE `banners`
SET
  `kicker` = 'ROYAL JEWELLERY HOUSE · ONLINE STORE',
  `title` = 'The Art of Timeless Elegance.',
  `subtitle` = 'Discover made-to-order genuine gold jewellery designs alongside our curated online collection of elegant imitation jewellery.',
  `cta_label` = 'Explore Real Gold'
WHERE `placement` = 'hero'
  AND (`kicker` = 'Jaipur Heritage Atelier' OR `title` = 'Heirloom Gold & Royal Imitation Craft');
