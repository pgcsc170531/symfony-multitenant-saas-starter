-- KYA-HI POS — Gross margin becomes a PER-ROLE permission (additive only).
-- Run ONCE against the DEFAULT database (kyahidbs) on every installation.
-- Safe to re-run (ON DUPLICATE KEY keeps the existing row).
--
-- Why: two screens print the shop's gross margin — the "Today's sales" card on the
-- dashboard and the List Sales page (outlet cards, summary card and table column).
-- Margin is profit, not an operational figure, so it must not follow "whoever can
-- open the page". Each screen now carries its own key:
--
--   dashboard.gross_margin   the margin line under today's sales
--   sales.gross_margin       the margin line / card / column on List Sales
--
-- Both appear as "Gross Margin" checkboxes on Setting > Roles & Permissions, so any
-- active role can be granted or revoked at any time.
--
-- Seeding rule: ONLY Super Admin (role 1) starts with it. Every other role —
-- Admin, Manager, Staff and any role added later — starts WITHOUT it, and both the
-- rendering and the margin SQL are then skipped entirely (nothing leaks in the JSON).
-- To let the Admin role see it too, add (2,'dashboard.gross_margin'),(2,'sales.gross_margin')
-- to the VALUES list below, or simply tick the box on the Roles screen.
--
-- Super Admin bypasses permission checks in Constant_model::can(), so role 1 always
-- sees the margin; its rows below only keep the Roles matrix ticked.

INSERT INTO `role_permissions` (`role_id`, `permission`) VALUES
  (1, 'dashboard.gross_margin'),
  (1, 'sales.gross_margin')
ON DUPLICATE KEY UPDATE `permission` = VALUES(`permission`);

-- Verified afterwards with:
--   SELECT role_id, permission FROM role_permissions
--    WHERE permission IN ('dashboard.gross_margin', 'sales.gross_margin')
--    ORDER BY role_id, permission;
