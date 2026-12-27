-- ============================================================================
-- RatnaMahal Jewellery — Optional Safe Cleanup for Demo Seed Data
-- ============================================================================
-- PURPOSE:
--   For existing installations seeded from earlier RatnaMahal builds, this
--   optional script safely removes ONLY the original placeholder testimonials
--   and sample reviews, and clears unverified sample purity/weight/hallmark
--   values on the 5 demo real-gold SKUs (RM-OG-1001 .. RM-OG-1005).
--
-- SAFETY GUARANTEE:
--   - NEVER deletes real customer accounts, orders, enquiries, or admins.
--   - NEVER deletes or modifies products added by your administrators.
--   - Matches exact original seed SKUs and exact original demo reviewer names.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Remove only the 3 original placeholder testimonials
DELETE FROM `testimonials`
WHERE (`customer_name` = 'Ananya Rathore' AND `city` = 'Udaipur')
   OR (`customer_name` = 'Meera Deshmukh' AND `city` = 'Pune')
   OR (`customer_name` = 'Kavita Subramanian' AND `city` = 'Chennai');

-- 2. Remove only the 2 original placeholder product reviews
DELETE FROM `reviews`
WHERE (`reviewer_name` = 'Vasundhara S.' AND `title` = 'Extraordinary Kundan detailing')
   OR (`reviewer_name` = 'Priyanka Nair' AND `title` = 'Indistinguishable from heirloom gold');

-- 3. Clear unverified demo specifications on the 5 original sample real-gold SKUs
UPDATE `products`
SET `gold_purity` = NULL,
    `gross_weight_grams` = NULL,
    `net_gold_weight_grams` = NULL,
    `stone_weight_grams` = NULL,
    `hallmark_huid` = NULL,
    `certification_info` = NULL
WHERE `department` = 'original_gold'
  AND `sku` IN ('RM-OG-1001', 'RM-OG-1002', 'RM-OG-1003', 'RM-OG-1004', 'RM-OG-1005');
