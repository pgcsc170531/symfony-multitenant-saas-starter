-- -----------------------------------------------------------------------------
-- landlord_004 — a proposed invoice is a `draft`, not yet an issued document.
--
-- WHY. A renewal invoice can be raised BEFORE anybody decides to send it: the
-- console proposes it when a period is about to end (or has just ended) and the
-- operator presses "Issue" to send it to the business. Until then the business
-- must not see it, must not be able to pay it, and it must not count as money
-- owed — so it needs a status of its own rather than `issued`.
--
-- ADDITIVE ONLY: widens an ENUM, drops nothing, rewrites no row.
-- -----------------------------------------------------------------------------

ALTER TABLE `invoices`
    MODIFY COLUMN `status` ENUM('draft','issued','paid','void') NOT NULL DEFAULT 'issued';

-- The proposal scan asks "does this business already have something open?".
ALTER TABLE `invoices`
    ADD KEY IF NOT EXISTS `ix_tenant_status` (`tenant_id`, `status`);
