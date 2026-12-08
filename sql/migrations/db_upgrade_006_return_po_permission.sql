-- KYA-HI POS — Return Purchase Order permission (additive only).
-- Run ONCE against the DEFAULT database (kyahi). Safe to re-run.

-- Grant the new permission to Admin (2) and Manager (3) who already
-- have the 'purchase_order' permission. Super Admin (1) bypasses checks.
INSERT INTO `role_permissions` (`role_id`, `permission`) VALUES
  (2, 'return_purchase_order'),
  (3, 'return_purchase_order')
ON DUPLICATE KEY UPDATE `permission` = VALUES(`permission`);
