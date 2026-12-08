-- KYA-HI POS — Feature toggles + per-operation permissions (additive only).
-- Run ONCE against the DEFAULT database (kyahidb). Not re-runnable: the ALTER fails with
-- "Duplicate column name" on a second run. The INSERT blocks below are idempotent.
-- The application reads discount_enabled behind a field_exists() guard, so running this
-- late never breaks a page.
--
-- 1. Business Profile master switch for the POS discount field.
-- 2. Per-operation permission keys (module.action) seeded so that NO role
--    silently loses access when the new checks start being enforced.
--
-- Seeding rule (preserves today's effective behaviour):
--   * when an equivalent legacy action key already exists (add_customer,
--     delete_customer, receive_payment, ...) the new key is copied from it;
--   * otherwise the new key is copied from the role's parent module key
--     (because today, holding the module = being able to do everything in it).

-- 1) Master discount switch. Default 1 = exactly what the software does today.
ALTER TABLE `site_setting`
  ADD COLUMN `discount_enabled` TINYINT(1) NOT NULL DEFAULT '1';

-- 2a) New keys that have an existing legacy action key -> copy from it.
INSERT INTO `role_permissions` (`role_id`, `permission`)
SELECT DISTINCT rp.`role_id`, m.`new_permission`
FROM `role_permissions` rp
JOIN (
              SELECT 'dashboard' AS `legacy`, 'dashboard.view' AS `new_permission`
    UNION ALL SELECT 'add_customer',              'customers.add'
    UNION ALL SELECT 'edit_customer',             'customers.edit'
    UNION ALL SELECT 'delete_customer',           'customers.delete'
    UNION ALL SELECT 'customer_history',          'customers.history'
    UNION ALL SELECT 'receive_payment',           'debit.receive_payment'
    UNION ALL SELECT 'repayment_list',            'debit.deposit_list'
    UNION ALL SELECT 'debit_transaction',         'debit.view'
    UNION ALL SELECT 'opened_bill',               'sales.opened_bill'
    UNION ALL SELECT 'product_category',          'products.category'
    UNION ALL SELECT 'stock_take',                'inventory.stock_take'
    UNION ALL SELECT 'return_purchase_order',     'purchase_order.return'
    UNION ALL SELECT 'collection_sale_manage',    'collection_sale.manage'
    UNION ALL SELECT 'collection_sale',           'collection_sale.use'
    UNION ALL SELECT 'running_cost',              'restaurant.view'
    UNION ALL SELECT 'running_cost_manage',       'restaurant.manage'
) m ON m.`legacy` = rp.`permission`
WHERE NOT EXISTS (
    SELECT 1 FROM `role_permissions` x
    WHERE x.`role_id` = rp.`role_id` AND x.`permission` = m.`new_permission`
);

-- 2b) New keys with no legacy equivalent -> copy from the parent module key.
INSERT INTO `role_permissions` (`role_id`, `permission`)
SELECT DISTINCT rp.`role_id`, m.`new_permission`
FROM `role_permissions` rp
JOIN (
              SELECT 'customers'       AS `parent`, 'customers.view'      AS `new_permission`
    UNION ALL SELECT 'customers',                 'customers.statement'
    UNION ALL SELECT 'sales',                     'sales.view'
    UNION ALL SELECT 'sales',                     'sales.edit'
    UNION ALL SELECT 'pos',                       'pos.use'
    UNION ALL SELECT 'pos',                       'pos.discount'
    UNION ALL SELECT 'pos',                       'pos.price_adjust'
    UNION ALL SELECT 'pos',                       'pos.hold'
    UNION ALL SELECT 'products',                  'products.view'
    UNION ALL SELECT 'products',                  'products.add'
    UNION ALL SELECT 'products',                  'products.edit'
    UNION ALL SELECT 'products',                  'products.delete'
    UNION ALL SELECT 'inventory',                 'inventory.view'
    UNION ALL SELECT 'inventory',                 'inventory.adjust'
    UNION ALL SELECT 'purchase_order',            'purchase_order.view'
    UNION ALL SELECT 'purchase_order',            'purchase_order.add'
    UNION ALL SELECT 'purchase_order',            'purchase_order.edit'
    UNION ALL SELECT 'purchase_order',            'purchase_order.receive'
    UNION ALL SELECT 'expenses',                  'expenses.view'
    UNION ALL SELECT 'expenses',                  'expenses.add'
    UNION ALL SELECT 'expenses',                  'expenses.edit'
    UNION ALL SELECT 'expenses',                  'expenses.delete'
    UNION ALL SELECT 'expense_order',             'expense_order.view'
    UNION ALL SELECT 'expense_order',             'expense_order.add'
    UNION ALL SELECT 'reports',                   'reports.view'
    UNION ALL SELECT 'pnl',                       'pnl.view'
    UNION ALL SELECT 'gift_card',                 'gift_card.view'
    UNION ALL SELECT 'gift_card',                 'gift_card.add'
    UNION ALL SELECT 'return_order',              'return_order.view'
    UNION ALL SELECT 'return_order',              'return_order.create'
    UNION ALL SELECT 'setting',                   'settings.view'
    UNION ALL SELECT 'users',                     'settings.users'
    UNION ALL SELECT 'outlets',                   'settings.outlets'
    UNION ALL SELECT 'suppliers',                 'settings.suppliers'
    UNION ALL SELECT 'payment_methods',           'settings.payment_methods'
    UNION ALL SELECT 'business_profile',          'settings.business_profile'
    UNION ALL SELECT 'system_setting',            'settings.system'
) m ON m.`parent` = rp.`permission`
WHERE NOT EXISTS (
    SELECT 1 FROM `role_permissions` x
    WHERE x.`role_id` = rp.`role_id` AND x.`permission` = m.`new_permission`
);

-- 2c) Super Admin (role 1) also carries the explicit 'settings.roles' key, even
--     though it bypasses checks, so the Roles screen shows the whole matrix ticked.
INSERT INTO `role_permissions` (`role_id`, `permission`) VALUES
  (1, 'settings.roles')
ON DUPLICATE KEY UPDATE `permission` = VALUES(`permission`);
