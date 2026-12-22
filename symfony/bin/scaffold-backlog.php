#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Scaffolds the Symfony port backlog.
 *
 * This is a ONE-OFF (but idempotent) generator, kept in the repo so the shape of
 * every remaining feature is visible before it is built. It never overwrites an
 * existing file unless --force is passed.
 *
 *   php bin/scaffold-backlog.php            # create only what is missing
 *   php bin/scaffold-backlog.php --force    # rewrite the scaffold (keeps real code out of scope)
 *
 * It creates, per feature:
 *   src/Controller/<X>Controller.php          (plain class, NO routes: cannot serve or break a request)
 *   src/Repository/<X>Repository.php          (plain class)
 *   templates/<screen>.html.twig              (Twig comment only)
 *   public/assets/js/pages/<x>.js             (comment only)
 *   tests/e2e/<x>.spec.ts                     (Playwright, every test marked fixme)
 *   config/docs/backlog/<ID>-<slug>.md        (routes, screens, dependency, checklist)
 *
 * The master order is config/docs/04-BACKLOG.md. Do not reorder features: the
 * IDs encode the dependency wave, and each feature lists what must exist first.
 */

$root = dirname(__DIR__);
$force = in_array('--force', $argv, true);

$created = 0;
$skipped = 0;

function put(string $root, string $rel, string $content, bool $force, int &$created, int &$skipped): void
{
    $path = $root . '/' . ltrim($rel, '/');

    if (is_file($path) && !$force) {
        $skipped++;

        return;
    }

    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        fwrite(STDERR, "cannot create {$dir}\n");
        exit(1);
    }

    file_put_contents($path, $content);
    $created++;
}

/**
 * Feature manifest. `wave` + `depends` are the build order; `screens`, `routes`
 * and `tests` are the contract. Keep legacy names/methods verbatim.
 */
$features = [

    /* ---------------------------------------------------------------- WAVE 0 */

    [
        'id' => 'F0.1', 'slug' => 'auth', 'title' => 'Authentication and session', 'wave' => 0, 'depends' => [],
        'legacy' => 'application/controllers/Auth.php',
        'controller' => 'AuthController', 'repository' => 'AuthRepository', 'js' => 'auth', 'kind' => 'ui', 'auth' => 'public',
        'screens' => [
            ['route' => '/auth/login', 'template' => 'auth/login.html.twig', 'legacy' => 'login.php'],
        ],
        'routes' => [
            'GET|POST /auth/login -> login()', 'GET /auth/logout -> logout()', 'GET /auth/admin -> admin()',
            'GET /api/session -> session()',
        ],
        'tests' => ['the sign-in form renders', 'a wrong password is refused with the JSON envelope', 'a correct password lands on /dashboard'],
    ],
    [
        'id' => 'F0.2', 'slug' => 'language-switch', 'title' => 'Language switch URL', 'wave' => 0, 'depends' => ['F0.1'],
        'legacy' => 'application/controllers/LangSwitch.php',
        'controller' => 'LocaleSwitchController', 'repository' => null, 'js' => null, 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [],
        'routes' => ['GET /langSwitch/switchLanguage/{language} -> switchLanguage()'],
        'tests' => ['switching to french keeps the operator signed in', 'switching to arabic renders dir=rtl', 'an unknown language is refused'],
    ],
    [
        'id' => 'F0.3', 'slug' => 'help', 'title' => 'In-app manual and help', 'wave' => 0, 'depends' => ['F0.1'],
        'legacy' => 'application/controllers/Help.php',
        'controller' => 'HelpController', 'repository' => null, 'js' => 'help', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/help', 'template' => 'help/index.html.twig', 'legacy' => 'help.php'],
            ['route' => '/help/{slug}', 'template' => 'help/page.html.twig', 'legacy' => 'help.php'],
        ],
        'routes' => ['GET /help -> index()', 'GET /help/{slug} -> page()', 'GET /help?q= -> index()'],
        'tests' => ['the contents list renders', 'a screen page opens from the rail', 'every documented route resolves'],
    ],
    [
        'id' => 'F0.4', 'slug' => 'export-foundation', 'title' => 'Excel and PDF services', 'wave' => 0, 'depends' => [],
        'legacy' => 'application/libraries + PHPExcel / print windows',
        'controller' => null, 'repository' => null, 'js' => null, 'kind' => 'api', 'auth' => 'shop',
        'services' => ['src/Export/ExcelWriter.php', 'src/Export/PdfWriter.php'],
        'screens' => [], 'routes' => ['Shared services only: no URL of its own'],
        'tests' => ['an expenses export downloads with the right content type', 'a printed document carries the brand footer and page numbers'],
    ],

    /* ---------------------------------------------------------------- WAVE 1 */

    [
        'id' => 'F1.1', 'slug' => 'outlets', 'title' => 'Outlets', 'wave' => 1, 'depends' => ['F0.1'],
        'legacy' => 'application/controllers/Setting.php :: outlets, addoutlet, editoutlet, deleteoutlet',
        'controller' => 'OutletController', 'repository' => 'OutletRepository', 'js' => 'outlets', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/setting/outlets', 'template' => 'setting/outlets.html.twig', 'legacy' => 'outlets_list.php'],
            ['route' => '/setting/addoutlet', 'template' => 'setting/outlet_form.html.twig', 'legacy' => 'outlet_add.php'],
            ['route' => '/setting/editoutlet', 'template' => 'setting/outlet_form.html.twig', 'legacy' => 'outlet_edit.php'],
        ],
        'routes' => ['POST /api/outlets -> create()', 'PUT /api/outlets/{id} -> update()', 'DELETE /api/outlets/{id} -> delete()'],
        'tests' => ['the outlet list renders', 'an outlet is added through the form', 'an outlet with stock cannot be deleted'],
    ],
    [
        'id' => 'F1.2', 'slug' => 'users', 'title' => 'Users and staff', 'wave' => 1, 'depends' => ['F1.1'],
        'legacy' => 'application/controllers/Setting.php :: users, adduser, edituser, deleteuser',
        'controller' => 'UserController', 'repository' => 'UserRepository', 'js' => 'users', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/setting/users', 'template' => 'setting/users.html.twig', 'legacy' => 'users_list.php'],
            ['route' => '/setting/adduser', 'template' => 'setting/user_form.html.twig', 'legacy' => 'add_user.php'],
            ['route' => '/setting/edituser', 'template' => 'setting/user_form.html.twig', 'legacy' => 'edit_user.php'],
        ],
        'routes' => ['POST /api/users -> create()', 'PUT /api/users/{id} -> update()', 'DELETE /api/users/{id} -> delete()'],
        'tests' => ['a cashier can be created with an outlet', 'a duplicate email is refused', 'the last super admin cannot be deleted'],
    ],
    [
        'id' => 'F1.3', 'slug' => 'roles', 'title' => 'Roles and permissions', 'wave' => 1, 'depends' => ['F1.2'],
        'legacy' => 'application/controllers/Setting.php :: roles, save_role, delete_role',
        'controller' => 'RoleController', 'repository' => 'RoleRepository', 'js' => 'roles', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/setting/roles', 'template' => 'setting/roles.html.twig', 'legacy' => 'roles.php'],
        ],
        'routes' => ['POST /api/roles -> save()', 'DELETE /api/roles/{id} -> delete()'],
        'tests' => ['the permission matrix renders', 'saving a role changes what its users may open', 'a role in use cannot be deleted'],
    ],
    [
        'id' => 'F1.4', 'slug' => 'payment-methods', 'title' => 'Payment methods', 'wave' => 1, 'depends' => ['F0.1'],
        'legacy' => 'application/controllers/Setting.php :: payment_methods, addpaymentmethod, editpaymentmethod',
        'controller' => 'PaymentMethodController', 'repository' => 'PaymentMethodRepository', 'js' => 'payment-methods', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/setting/payment_methods', 'template' => 'setting/payment_methods.html.twig', 'legacy' => 'payment_methods_list.php'],
            ['route' => '/setting/addpaymentmethod', 'template' => 'setting/payment_method_form.html.twig', 'legacy' => 'payment_method_add.php'],
            ['route' => '/setting/editpaymentmethod', 'template' => 'setting/payment_method_form.html.twig', 'legacy' => 'payment_method_edit.php'],
        ],
        'routes' => ['POST /api/payment-methods -> create()', 'PUT /api/payment-methods/{id} -> update()', 'DELETE /api/payment-methods/{id} -> delete()'],
        'tests' => ['the method list renders', 'a method is added', 'a method used by a payment cannot be deleted'],
    ],
    [
        'id' => 'F1.5', 'slug' => 'business-profile', 'title' => 'Business profile and system settings', 'wave' => 1, 'depends' => ['F0.1'],
        'legacy' => 'application/controllers/Setting.php :: business_profile, save_business_profile, system_setting',
        'controller' => 'BusinessProfileController', 'repository' => null, 'js' => 'business-profile', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/setting/business_profile', 'template' => 'setting/business_profile.html.twig', 'legacy' => 'business_profile.php'],
        ],
        'routes' => ['GET /setting/system_setting -> legacy redirect to business_profile', 'POST /api/business-profile -> save()'],
        'tests' => ['the first-run wizard blocks the dashboard until completed', 'the accent colour changes the controls', 'the client logo is never overwritten'],
    ],
    [
        'id' => 'F1.6', 'slug' => 'change-password', 'title' => 'Change password', 'wave' => 1, 'depends' => ['F0.1'],
        'legacy' => 'application/controllers/Setting.php :: changepassword, updatepassword',
        'controller' => 'PasswordController', 'repository' => null, 'js' => 'change-password', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/setting/changepassword', 'template' => 'setting/change_password.html.twig', 'legacy' => 'change_password.php'],
        ],
        'routes' => ['POST /api/password -> update()'],
        'tests' => ['a wrong current password is refused', 'the new password signs the operator in', 'the legacy hash scheme is unchanged'],
    ],

    /* ---------------------------------------------------------------- WAVE 2 */

    [
        'id' => 'F2.1', 'slug' => 'ledger-receive-payment', 'title' => 'Customer ledger: receive payment', 'wave' => 2, 'depends' => ['F0.1', 'F1.1', 'F1.4'],
        'legacy' => 'application/controllers/Debit.php',
        'controller' => 'DebitController', 'repository' => null, 'js' => 'debit', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/debit', 'template' => 'debit/index.html.twig', 'legacy' => 'debit.php'],
            ['route' => '/debit/receive_payment', 'template' => 'debit/receive_payment.html.twig', 'legacy' => 'receive_payment.php'],
            ['route' => '/debit/repayment_list', 'template' => 'debit/repayment_list.html.twig', 'legacy' => 'repayment_list.php'],
            ['route' => '/debit/repayment_today', 'template' => 'debit/repayment_today.html.twig', 'legacy' => 'debit_payments.php'],
            ['route' => '/debit/deposit_today', 'template' => 'debit/deposit_today.html.twig', 'legacy' => 'debit_payments.php'],
            ['route' => '/debit/make_payment', 'template' => 'debit/make_payment.html.twig', 'legacy' => 'debit_make_payment.php'],
            ['route' => '/debit/print_receipt', 'template' => 'debit/receipt.html.twig', 'legacy' => 'print_ledger_receipt.php'],
        ],
        'routes' => [
            'POST /api/ledger/payments -> receive()', 'PUT /api/ledger/payments/{id} -> update()',
            'DELETE /api/ledger/payments/{id} -> softDelete()', 'GET /api/customers/{id}/balance -> balance()',
            'GET /api/debit/customers?q= -> search()',
        ],
        'tests' => ['receiving a payment lowers the balance', 'the receipt shows the stored balance after', 'a soft-deleted entry is restored with its audit trail'],
    ],
    [
        'id' => 'F2.2', 'slug' => 'customer-history', 'title' => 'Customer history and statement', 'wave' => 2, 'depends' => ['F2.1'],
        'legacy' => 'application/controllers/Customers.php :: report, customer_history, payment_history, debit_history',
        'controller' => 'CustomerHistoryController', 'repository' => null, 'js' => 'customer-history', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/customers/report', 'template' => 'customers/report.html.twig', 'legacy' => 'customer_statement.php'],
            ['route' => '/customers/customer_history', 'template' => 'customers/history.html.twig', 'legacy' => 'customer_history.php'],
            ['route' => '/customers/payment_history', 'template' => 'customers/payment_history.html.twig', 'legacy' => 'payment_history.php'],
            ['route' => '/customers/debit_history', 'template' => 'customers/debit_history.html.twig', 'legacy' => 'debit_search.php'],
        ],
        'routes' => [
            'GET /api/customers/{id}/history -> sales()', 'GET /api/customers/{id}/ledger -> ledger()',
            'GET /api/customers/{id}/payments -> payments()', 'GET /api/customers/{id}/statement -> statement()',
        ],
        'tests' => ['the statement totals equal the SQL balance', 'history pages with the same page size as legacy', 'the ledger tab shows debits and credits in order'],
    ],
    [
        'id' => 'F2.3', 'slug' => 'customers-closeout', 'title' => 'Customer screens close-out', 'wave' => 2, 'depends' => ['F2.2'],
        'legacy' => 'application/controllers/Customers.php :: addcustomer, edit_customer, searchcustomer, export*',
        'controller' => null, 'repository' => null, 'js' => 'customers', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [],
        'routes' => [
            'GET /customers/addcustomer -> redirect/render existing editor', 'GET /customers/edit_customer?id= -> redirect/render existing editor',
            'GET /api/customers/export -> CSV/XLSX', 'GET /api/customers/{id}/history/export -> CSV/XLSX',
        ],
        'tests' => ['the legacy add URL opens the editor', 'the list exports every customer, not the current page', 'history export matches the filtered rows'],
    ],

    /* ---------------------------------------------------------------- WAVE 3 */

    [
        'id' => 'F3.1', 'slug' => 'pnl', 'title' => 'Profit and loss', 'wave' => 3, 'depends' => ['F0.4'],
        'legacy' => 'application/controllers/Pnl.php',
        'controller' => 'PnlController', 'repository' => 'PnlRepository', 'js' => 'pnl', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/pnl', 'template' => 'pnl/index.html.twig', 'legacy' => 'pnl.php'],
            ['route' => '/pnl/pnl_report', 'template' => 'pnl/report.html.twig', 'legacy' => 'pnl_report.php'],
            ['route' => '/pnl/pnl_graph_view', 'template' => 'pnl/graph.html.twig', 'legacy' => 'pnl.php'],
        ],
        'routes' => ['GET /api/pnl/summary -> summary()', 'GET /api/pnl/report -> report()', 'GET /api/pnl/graph -> graph()', 'GET /api/pnl/export -> export()'],
        'tests' => ['the P and L figures equal the SQL computation', 'the outlet filter changes the figures', 'the export matches the screen'],
    ],
    [
        'id' => 'F3.2', 'slug' => 'sales-reports', 'title' => 'Sales reports', 'wave' => 3, 'depends' => ['F0.4'],
        'legacy' => 'application/controllers/Reports.php :: sold_by_products, retail_sales, sales_report',
        'controller' => 'SalesReportController', 'repository' => 'ReportRepository', 'js' => 'sales-reports', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/reports/sold_by_products', 'template' => 'reports/sold_by_products.html.twig', 'legacy' => 'sold_product_report.php'],
            ['route' => '/reports/retail_sales', 'template' => 'reports/retail_sales.html.twig', 'legacy' => 'retail_sales.php'],
            ['route' => '/reports/sales_report', 'template' => 'reports/sales_report.html.twig', 'legacy' => 'sales_report.php'],
        ],
        'routes' => ['GET /api/reports/sold-by-products -> soldByProducts()', 'GET /api/reports/retail-sales -> retailSales()', 'GET /api/reports/sales -> sales()'],
        'tests' => ['the sold-by-product totals equal the legacy figures', 'the date range is inclusive on both ends', 'the Excel export matches the screen'],
    ],
    [
        'id' => 'F3.3', 'slug' => 'inventory-reports', 'title' => 'Inventory reports and expiry', 'wave' => 3, 'depends' => ['F0.4'],
        'legacy' => 'application/controllers/Reports.php :: product_movement; Inventory.php :: exp_date, exportInventory',
        'controller' => 'InventoryReportController', 'repository' => null, 'js' => 'inventory-reports', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/reports/product_movement', 'template' => 'reports/product_movement.html.twig', 'legacy' => 'product_movement_list.php'],
            ['route' => '/inventory/exp_date', 'template' => 'inventory/expiry.html.twig', 'legacy' => 'inventory_expiry.php'],
        ],
        'routes' => ['GET /api/reports/product-movement -> movement()', 'GET /api/inventory/expiry -> expiry()', 'GET /api/inventory/export -> export()'],
        'tests' => ['movement rows balance to the stock on hand', 'the expiry screen only lists dated batches', 'the inventory export is complete'],
    ],
    [
        'id' => 'F3.4', 'slug' => 'multi-branch', 'title' => 'Multi-branch report', 'wave' => 3, 'depends' => ['F3.2', 'F1.1'],
        'legacy' => 'application/controllers/Reports.php :: multi_branch_sales',
        'controller' => 'MultiBranchController', 'repository' => null, 'js' => 'multi-branch', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/reports/multi_branch_sales', 'template' => 'reports/multi_branch.html.twig', 'legacy' => 'multi_branch_report.php'],
        ],
        'routes' => ['GET /api/reports/multi-branch -> sales()'],
        'tests' => ['every outlet appears exactly once', 'the branch totals sum to the group total', 'an outlet with no sales shows zero, not blank'],
    ],
    [
        'id' => 'F3.5', 'slug' => 'daily-report-pdf', 'title' => 'Daily report PDF', 'wave' => 3, 'depends' => ['F0.4'],
        'legacy' => 'application/controllers/Dailyreport.php :: pdf',
        'controller' => null, 'repository' => null, 'js' => null, 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [['route' => '/dailyreport/pdf', 'template' => 'dailyreport/pdf.html.twig', 'legacy' => 'daily_report_print.php']],
        'routes' => ['GET /dailyreport/pdf -> the print window'],
        'tests' => ['the PDF opens with the same figures as the screen', 'the page footer carries the brand and page count'],
    ],

    /* ---------------------------------------------------------------- WAVE 4 */

    [
        'id' => 'F4.1', 'slug' => 'pos-deposit-a4', 'title' => 'POS deposit and A4 invoice', 'wave' => 4, 'depends' => ['existing /pos'],
        'legacy' => 'application/controllers/Pos.php :: deposit, print_deposit, print_invoice_a4',
        'controller' => null, 'repository' => null, 'js' => 'pos', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/pos/deposit', 'template' => 'pos/deposit.html.twig', 'legacy' => 'print_deposit.php'],
            ['route' => '/pos/print_deposit', 'template' => 'pos/print_deposit.html.twig', 'legacy' => 'print_deposit.php'],
            ['route' => '/pos/print_invoice_a4', 'template' => 'pos/print_invoice_a4.html.twig', 'legacy' => 'print_invoice_a4.php'],
        ],
        'routes' => ['GET /pos/deposit?id= -> deposit()', 'POST /api/pos/deposit -> take()', 'GET /pos/print_invoice_a4?id= -> a4()'],
        'tests' => ['a deposit is clamped to the credit left', 'the deposit slip prints the same figures', 'the A4 invoice prints the stored totals'],
    ],
    [
        'id' => 'F4.2', 'slug' => 'pos-edit-sale', 'title' => 'POS edit sale and audit', 'wave' => 4, 'depends' => ['F4.1'],
        'legacy' => 'application/controllers/Pos.php :: edit_sale, updateSale, sale_edits; Sales.php :: index, sale_edits_list',
        'controller' => 'PosEditSaleController', 'repository' => null, 'js' => 'pos-edit-sale', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/pos/edit_sale', 'template' => 'pos/edit_sale.html.twig', 'legacy' => 'pos_edit_sale.php'],
            ['route' => '/sales/sale_edits_list', 'template' => 'sales/sale_edits.html.twig', 'legacy' => 'sale_edits_list.php'],
        ],
        'routes' => ['PUT /api/sales/{id} -> update()', 'GET /api/sales/{id}/edits -> edits()'],
        'tests' => ['editing a sale rewrites the totals and stock', 'every edit writes a sale_edits row', 'a paid sale cannot be reduced below what was tendered'],
    ],
    [
        'id' => 'F4.3', 'slug' => 'pos-offline', 'title' => 'POS offline queue and devices', 'wave' => 4, 'depends' => ['F4.2'],
        'legacy' => 'application/controllers/Pos.php :: offline_bootstrap, device_ping, offline_sync, offline_queue, offline_imports, offline_conflicts, devices',
        'controller' => 'PosOfflineController', 'repository' => 'OfflineRepository', 'js' => 'pos-offline', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/pos/devices', 'template' => 'pos/devices.html.twig', 'legacy' => 'pos_devices.php'],
            ['route' => '/pos/offline_queue', 'template' => 'pos/offline_queue.html.twig', 'legacy' => 'pos_offline_queue.php'],
            ['route' => '/pos/offline_imports', 'template' => 'pos/offline_imports.html.twig', 'legacy' => 'pos_offline_imports.php'],
            ['route' => '/pos/offline_conflicts', 'template' => 'pos/offline_conflicts.html.twig', 'legacy' => 'pos_offline_conflicts.php'],
        ],
        'routes' => ['POST /api/pos/offline/sync -> sync()', 'GET /api/pos/offline/bootstrap -> bootstrap()', 'POST /api/pos/devices -> save()'],
        'tests' => ['an offline sale replays exactly once', 'a conflicting replay is listed, not silently dropped', 'the existing pos-offline.js still syncs'],
    ],
    [
        'id' => 'F4.4', 'slug' => 'product-print-media', 'title' => 'Product printing and photos', 'wave' => 4, 'depends' => ['F0.4'],
        'legacy' => 'application/controllers/Products.php :: print_label, printBarcode, print_price_list; product image upload',
        'controller' => 'ProductPrintController', 'repository' => null, 'js' => 'products', 'kind' => 'ui', 'auth' => 'shop',
        'services' => ['src/Media/ProductMedia.php'],
        'screens' => [
            ['route' => '/products/print_label', 'template' => 'products/print_label.html.twig', 'legacy' => 'print_label.php'],
            ['route' => '/products/printBarcode', 'template' => 'products/print_barcode.html.twig', 'legacy' => 'print_barcode.php'],
            ['route' => '/products/print_price_list', 'template' => 'products/print_price_list.html.twig', 'legacy' => 'print_price_list.php'],
        ],
        'routes' => ['GET /products/print_label?id= -> label()', 'GET /products/printBarcode?id= -> barcode()', 'POST /api/products/{id}/image -> upload()'],
        'tests' => ['a shelf label prints the retail price', 'a barcode renders for a product code', 'a product photo is stored and never replaces the client logo'],
    ],

    /* ---------------------------------------------------------------- WAVE 5 */

    [
        'id' => 'F5.1', 'slug' => 'gift-cards', 'title' => 'Gift cards', 'wave' => 5, 'depends' => ['F0.1'],
        'legacy' => 'application/controllers/Gift_card.php',
        'controller' => 'GiftCardController', 'repository' => 'GiftCardRepository', 'js' => 'gift-cards', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/gift_card', 'template' => 'gift_card/index.html.twig', 'legacy' => 'gift_card.php'],
            ['route' => '/gift_card/add_gift_card', 'template' => 'gift_card/form.html.twig', 'legacy' => 'add_gift_card.php'],
        ],
        'routes' => ['POST /api/gift-cards -> create()', 'DELETE /api/gift-cards/{id} -> delete()'],
        'tests' => ['a gift card is created with a unique code', 'a used card cannot be deleted', 'the list pages like the legacy screen'],
    ],
    [
        'id' => 'F5.2', 'slug' => 'pos-extras', 'title' => 'POS customer, gift card and invoice actions', 'wave' => 5, 'depends' => ['F5.1', 'F2.1'],
        'legacy' => 'application/controllers/Pos.php :: send_invoice, addNewCustomer, loadCustomer, loadGiftCardValue, updateOwnerOutlet',
        'controller' => 'PosExtrasController', 'repository' => null, 'js' => 'pos', 'kind' => 'api', 'auth' => 'shop',
        'screens' => [],
        'routes' => ['POST /api/pos/customers -> addCustomer()', 'GET /api/pos/gift-cards/{number} -> value()', 'POST /api/pos/send-invoice -> send()', 'PUT /api/pos/owner-outlet -> ownerOutlet()'],
        'tests' => ['a walk-in customer is added from the till', 'a card value is read without exposing other cards', 'an invoice is sent only to the customer on the sale'],
    ],
    [
        'id' => 'F5.3', 'slug' => 'notifications', 'title' => 'Notifications', 'wave' => 5, 'depends' => ['F0.1'],
        'legacy' => 'application/controllers/Notification.php',
        'controller' => 'NotificationController', 'repository' => 'NotificationRepository', 'js' => 'notifications', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/notification', 'template' => 'notification/index.html.twig', 'legacy' => 'notifications_list.php'],
        ],
        'routes' => ['GET /api/notifications -> feed()', 'GET /api/notifications/unread -> count()', 'POST /api/notifications/{id}/read -> read()', 'POST /api/notifications/read-all -> readAll()'],
        'tests' => ['the unread badge reflects the count', 'marking one read leaves the others', 'a non-admin sees only their notifications'],
    ],
    [
        'id' => 'F5.4', 'slug' => 'expense-orders', 'title' => 'Expense orders', 'wave' => 5, 'depends' => ['F0.4', 'F1.1'],
        'legacy' => 'application/controllers/Expenseorder.php',
        'controller' => 'ExpenseOrderController', 'repository' => 'ExpenseOrderRepository', 'js' => 'expense-orders', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/expenseorder', 'template' => 'expenseorder/index.html.twig', 'legacy' => 'expenses_list.php'],
            ['route' => '/expenseorder/create_expense', 'template' => 'expenseorder/create.html.twig', 'legacy' => 'create_expense.php'],
            ['route' => '/expenseorder/confirmation', 'template' => 'expenseorder/confirmation.html.twig', 'legacy' => 'expense_confirmation.php'],
        ],
        'routes' => ['POST /api/expense-orders -> create()', 'POST /api/expense-orders/{id}/return -> return()', 'GET /expenseorder/printReturn -> print()'],
        'tests' => ['an expense order records every line', 'the confirmation shows the same total', 'a returned order prints the refund slip'],
    ],
    [
        'id' => 'F5.5', 'slug' => 'restaurant', 'title' => 'Restaurant running cost', 'wave' => 5, 'depends' => ['F0.1', 'F1.1'],
        'legacy' => 'application/controllers/Restaurant.php',
        'controller' => 'RestaurantController', 'repository' => 'RestaurantRepository', 'js' => 'restaurant', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/restaurant', 'template' => 'restaurant/index.html.twig', 'legacy' => 'restaurant_running_cost.php'],
            ['route' => '/restaurant/report', 'template' => 'restaurant/report.html.twig', 'legacy' => 'restaurant_running_report.php'],
            ['route' => '/restaurant/running_cost', 'template' => 'restaurant/running_cost.html.twig', 'legacy' => 'restaurant_running_cost.php'],
        ],
        'routes' => ['POST /api/restaurant/sheet -> save()', 'GET /api/restaurant/sheet -> sheet()'],
        'tests' => ['the running cost totals by category', 'the sheet saves and reloads the same rows', 'the report only opens for restaurant mode'],
    ],
    [
        'id' => 'F5.6', 'slug' => 'expenses-closeout', 'title' => 'Expenses search and exports', 'wave' => 5, 'depends' => ['F0.4'],
        'legacy' => 'application/controllers/Expenses.php :: searchExpenses, exportExpenses, exportSearchExpenses',
        'controller' => null, 'repository' => null, 'js' => 'expenses', 'kind' => 'api', 'auth' => 'shop',
        'screens' => [],
        'routes' => ['GET /api/expenses/search -> search()', 'GET /api/expenses/export -> export()'],
        'tests' => ['the search filters on every legacy field', 'the export matches the filtered rows', 'an empty range exports the header only'],
    ],
    [
        'id' => 'F5.7', 'slug' => 'sales-closeout', 'title' => 'Sales export and suspended bills', 'wave' => 5, 'depends' => ['F0.4'],
        'legacy' => 'application/controllers/Sales.php :: deleteSuspended, exportSales',
        'controller' => null, 'repository' => null, 'js' => 'sales', 'kind' => 'api', 'auth' => 'shop',
        'screens' => [],
        'routes' => ['GET /api/sales/export -> export()', 'DELETE /api/sales/{id}/suspended -> deleteSuspended()'],
        'tests' => ['the sales export matches the screen', 'a suspended bill is discarded without touching stock', 'the export never includes another outlet'],
    ],

    /* ---------------------------------------------------------------- WAVE 6 */

    [
        'id' => 'F6.1', 'slug' => 'shop', 'title' => 'Customer storefront', 'wave' => 6, 'depends' => ['F0.1'],
        'legacy' => 'application/controllers/Shop.php',
        'controller' => 'ShopController', 'repository' => 'ShopRepository', 'js' => 'shop', 'kind' => 'ui', 'auth' => 'public',
        'screens' => [
            ['route' => '/shop', 'template' => 'shop/home.html.twig', 'legacy' => 'shop/home.php'],
            ['route' => '/shop/login', 'template' => 'shop/login.html.twig', 'legacy' => 'shop/login.php'],
            ['route' => '/shop/order', 'template' => 'shop/order.html.twig', 'legacy' => 'shop/order.php'],
            ['route' => '/shop/my_orders', 'template' => 'shop/orders.html.twig', 'legacy' => 'shop/home.php'],
            ['route' => '/shop/unavailable', 'template' => 'shop/unavailable.html.twig', 'legacy' => 'shop/unavailable.php'],
        ],
        'routes' => ['GET /api/shop/catalog -> catalog()', 'POST /api/shop/checkout -> checkout()', 'POST /api/shop/orders/{id}/proof -> proof()'],
        'tests' => ['a customer signs in with phone and PIN', 'the catalog hides out-of-stock products', 'an order stores the same totals as the till'],
    ],
    [
        'id' => 'F6.2', 'slug' => 'shopadmin', 'title' => 'Store admin', 'wave' => 6, 'depends' => ['F6.1'],
        'legacy' => 'application/controllers/Shopadmin.php',
        'controller' => 'ShopadminController', 'repository' => 'ShopadminRepository', 'js' => 'shopadmin', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/shopadmin', 'template' => 'shopadmin/index.html.twig', 'legacy' => 'shopadmin/orders.php'],
            ['route' => '/shopadmin/orders', 'template' => 'shopadmin/orders.html.twig', 'legacy' => 'shopadmin/orders.php'],
            ['route' => '/shopadmin/order_detail', 'template' => 'shopadmin/order_detail.html.twig', 'legacy' => 'shopadmin/order_detail.php'],
            ['route' => '/shopadmin/access_requests', 'template' => 'shopadmin/access_requests.html.twig', 'legacy' => 'shopadmin/access_requests.php'],
            ['route' => '/shopadmin/customers', 'template' => 'shopadmin/customers.html.twig', 'legacy' => 'shopadmin/customers.php'],
            ['route' => '/shopadmin/payments', 'template' => 'shopadmin/payments.html.twig', 'legacy' => 'shopadmin/payments.php'],
            ['route' => '/shopadmin/shipping', 'template' => 'shopadmin/shipping.html.twig', 'legacy' => 'shopadmin/shipping.php'],
        ],
        'routes' => ['POST /api/shopadmin/orders/{id}/status -> status()', 'POST /api/shopadmin/access/{id}/activate -> activate()', 'POST /api/shopadmin/payments/{id}/confirm -> confirmPayment()'],
        'tests' => ['an order moves through confirm, ship and deliver', 'a payment proof is confirmed once', 'a customer access request is activated or rejected'],
    ],

    /* ---------------------------------------------------------------- WAVE 7 */

    [
        'id' => 'F7.1', 'slug' => 'landlord-auth', 'title' => 'Landlord console: auth and dashboard', 'wave' => 7, 'depends' => [],
        'legacy' => 'application/controllers/Console.php + landlord/Auth.php + landlord/Dashboard.php',
        'controller' => 'LandlordAuthController', 'repository' => 'LandlordOperatorRepository', 'js' => 'landlord-auth', 'kind' => 'ui', 'auth' => 'public',
        'screens' => [
            ['route' => '/console', 'template' => null, 'legacy' => 'Console::index redirects to /landlord/dashboard'],
            ['route' => '/landlord/login', 'template' => 'landlord/login.html.twig', 'legacy' => 'landlord/login.php'],
            ['route' => '/landlord/dashboard', 'template' => 'landlord/dashboard.html.twig', 'legacy' => 'landlord/dashboard.php'],
        ],
        'routes' => ['GET|POST /landlord/login -> login()', 'GET /landlord/logout -> logout()', 'GET /api/landlord/health -> health()'],
        'tests' => ['the operator cookie is separate from the shop session', 'a shop user cannot open the console', 'the dashboard counts tenants and invoices'],
    ],
    [
        'id' => 'F7.2', 'slug' => 'landlord-modules', 'title' => 'Landlord console: tenants, plans, invoices, claims, audit, jobs', 'wave' => 7, 'depends' => ['F7.1'],
        'legacy' => 'application/controllers/landlord/Tenants.php, Plans.php, Invoices.php, Claims.php, Audit.php, Jobs.php, Billing.php',
        'controller' => 'LandlordAdminController', 'repository' => 'LandlordTenantRepository', 'js' => 'landlord', 'kind' => 'ui', 'auth' => 'landlord',
        'screens' => [
            ['route' => '/landlord/tenants', 'template' => 'landlord/tenants.html.twig', 'legacy' => 'landlord/tenants'],
            ['route' => '/landlord/plans', 'template' => 'landlord/plans.html.twig', 'legacy' => 'landlord/plans'],
            ['route' => '/landlord/invoices', 'template' => 'landlord/invoices.html.twig', 'legacy' => 'landlord/invoices'],
            ['route' => '/landlord/claims', 'template' => 'landlord/claims.html.twig', 'legacy' => 'landlord/claims'],
            ['route' => '/landlord/audit', 'template' => 'landlord/audit.html.twig', 'legacy' => 'landlord/audit'],
            ['route' => '/landlord/jobs', 'template' => 'landlord/jobs.html.twig', 'legacy' => 'landlord/jobs'],
        ],
        'routes' => ['POST /api/landlord/tenants -> create()', 'POST /api/landlord/invoices -> issue()', 'POST /api/landlord/claims/{id}/approve -> approve()', 'GET /api/landlord/jobs -> jobs()'],
        'tests' => ['a tenant is suspended and resumed', 'an invoice cannot be settled twice', 'the audit trail shows the operator and user agent'],
    ],
    [
        'id' => 'F7.3', 'slug' => 'platform-worker', 'title' => 'Platform worker commands', 'wave' => 7, 'depends' => ['F7.2'],
        'legacy' => 'application/controllers/Worker.php',
        'controller' => null, 'repository' => null, 'js' => null, 'kind' => 'cli', 'auth' => 'cli',
        'services' => ['src/Command/Platform/ProvisionCommand.php', 'src/Command/Platform/MigrateCommand.php', 'src/Command/Platform/EnforceCommand.php', 'src/Command/Platform/DunningCommand.php'],
        'screens' => [], 'routes' => ['CLI only: platform:provision, platform:migrate, platform:enforce, platform:dunning'],
        'tests' => ['provisioning creates the database and the schema', 'a destructive migration is refused', 'dunning moves a tenant through grace to read-only'],
    ],
    [
        'id' => 'F7.4', 'slug' => 'signup', 'title' => 'Self-service signup', 'wave' => 7, 'depends' => ['F7.3'],
        'legacy' => 'application/controllers/Signup.php',
        'controller' => 'SignupController', 'repository' => 'SignupRepository', 'js' => 'signup', 'kind' => 'ui', 'auth' => 'public',
        'screens' => [
            ['route' => '/signup', 'template' => 'marketing/signup.html.twig', 'legacy' => 'marketing/signup.php'],
            ['route' => '/signup/received', 'template' => 'marketing/signup_received.html.twig', 'legacy' => 'marketing/signup_received.php'],
            ['route' => '/signup/status', 'template' => 'marketing/signup_status.html.twig', 'legacy' => 'marketing/signup.php'],
        ],
        'routes' => ['POST /api/signup -> submit()', 'GET /api/signup/status -> status()'],
        'tests' => ['a signup creates a queue row and a tenant', 'the shop is reachable when provisioning finishes', 'a duplicate domain is refused'],
    ],
    [
        'id' => 'F7.5', 'slug' => 'subscription-billing', 'title' => 'Subscription desk and billing webhook', 'wave' => 7, 'depends' => ['F7.2'],
        'legacy' => 'application/controllers/Subscription.php + Billing.php',
        'controller' => 'SubscriptionController', 'repository' => 'SubscriptionRepository', 'js' => 'subscription', 'kind' => 'ui', 'auth' => 'shop',
        'screens' => [
            ['route' => '/subscription', 'template' => 'subscription/index.html.twig', 'legacy' => 'subscription.php'],
            ['route' => '/subscription/invoice', 'template' => 'subscription/invoice.html.twig', 'legacy' => 'subscription_document.php'],
        ],
        'routes' => ['POST /api/subscription/claim -> claim()', 'POST /api/subscription/pay -> pay()', 'POST /billing/webhook -> webhook()'],
        'tests' => ['a bank-transfer claim is approved once', 'the card path settles the invoice', 'the webhook is idempotent for the same reference'],
    ],

    /* ---------------------------------------------------------------- WAVE 8 */

    [
        'id' => 'F8.1', 'slug' => 'parity-suites', 'title' => 'Golden, printing and isolation suites', 'wave' => 8, 'depends' => ['all'],
        'legacy' => 'the gates of 00-PLAN.md section 7',
        'controller' => null, 'repository' => null, 'js' => null, 'kind' => 'cli', 'auth' => 'cli',
        'placeholders' => ['tests/Golden/.gitkeep', 'tests/Printing/.gitkeep', 'tests/Isolation/.gitkeep'],
        'screens' => [], 'routes' => ['No URL: test suites'],
        'tests' => ['every figure has a golden snapshot', 'every printed document has a PDF hash', 'the isolation sweep reports zero failures'],
    ],
    [
        'id' => 'F8.2', 'slug' => 'retire-ci3', 'title' => 'Flip parity, soak two weeks, delete CI3', 'wave' => 8, 'depends' => ['F8.1'],
        'legacy' => 'application/, system/, root vendor/',
        'controller' => null, 'repository' => null, 'js' => null, 'kind' => 'cli', 'auth' => 'cli',
        'screens' => [], 'routes' => ['No URL: the retirement checklist'],
        'tests' => ['config/parity.yml reports zero ci3 screen routes', 'two weeks pass with no rollback', 'the release package excludes application and system'],
    ],
];

$legacyRoot = $root . '/../application';
if (!is_dir($legacyRoot)) {
    fwrite(STDERR, "note: ../application not found; legacy view names are recorded from the manifest only\n");
}

foreach ($features as $f) {
    $id = $f['id'];
    $slug = $f['slug'];
    $title = $f['title'];
    $depends = $f['depends'] === [] ? 'none' : implode(', ', $f['depends']);
    $routesText = '';

    foreach ($f['routes'] as $r) {
        $routesText .= " *   {$r}\n";
    }

    /* ---- controller ------------------------------------------------------ */
    if (!empty($f['controller'])) {
        $class = $f['controller'];
        $screenList = '';
        foreach ($f['screens'] as $s) {
            $screenList .= " *   GET {$s['route']}  ({$s['legacy']})\n";
        }
        $screenList = $screenList === '' ? " *   (no page of its own)\n" : $screenList;

        $controller = <<<PHP
<?php

declare(strict_types=1);

namespace App\\Controller;

/**
 * {$id} — {$title}  (wave {$f['wave']})
 *
 * Legacy: {$f['legacy']}
 * Depends on: {$depends}
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/{$slug}.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
{$routesText} *
 * Target screens:
{$screenList} *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class {$class}
{
}
PHP;

        put($root, "src/Controller/{$class}.php", $controller, $force, $created, $skipped);
    }

    /* ---- repository ------------------------------------------------------ */
    if (!empty($f['repository'])) {
        $repo = $f['repository'];
        $repository = <<<PHP
<?php

declare(strict_types=1);

namespace App\\Repository;

/**
 * {$id} — {$title}: data access.
 *
 * Port the queries from the legacy model VERBATIM. Tenancy comes from
 * App\\Tenancy\\TenantContext only; never name a database.
 *
 * STATUS: scaffold only.
 */
final class {$repo}
{
}
PHP;

        put($root, "src/Repository/{$repo}.php", $repository, $force, $created, $skipped);
    }

    /* ---- services -------------------------------------------------------- */
    foreach ($f['services'] ?? [] as $servicePath) {
        $base = basename($servicePath, '.php');
        $ns = 'App\\' . str_replace('/', '\\', trim(dirname(substr($servicePath, 4)), '/'));
        $ns = rtrim($ns, '\\');

        $service = <<<PHP
<?php

declare(strict_types=1);

namespace {$ns};

/**
 * {$id} — {$title}.
 *
 * STATUS: scaffold only. Keep this free of request globals so it can be
 * unit-tested and reused by the worker.
 */
final class {$base}
{
}
PHP;

        put($root, $servicePath, $service, $force, $created, $skipped);
    }

    /* ---- templates ------------------------------------------------------- */
    foreach ($f['screens'] as $s) {
        $twig = <<<TWIG
{# {$id} — {$title} · {$s['route']} · legacy view: {$s['legacy']} #}
{# STATUS: scaffold only. Extend layout.html.twig, render the first page in Twig,
   then wire the Alpine component in assets/js/pages/{$f['js']}.js. #}
TWIG;

        put($root, 'templates/' . $s['template'], $twig, $force, $created, $skipped);
    }

    /* ---- Alpine page ----------------------------------------------------- */
    if (!empty($f['js'])) {
        $js = <<<JS
// {$id} — {$title}  (wave {$f['wave']})
// STATUS: scaffold only. Declare Alpine.data('{$slug}Page', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.
JS;

        put($root, "public/assets/js/pages/{$f['js']}.js", $js, $force, $created, $skipped);
    }

    /* ---- placeholders ---------------------------------------------------- */
    foreach ($f['placeholders'] ?? [] as $placeholder) {
        put($root, $placeholder, '', $force, $created, $skipped);
    }

    /* ---- Playwright spec ------------------------------------------------- */
    $firstPath = $f['screens'][0]['route'] ?? '/dashboard';

    // A feature with no page of its own still has a first endpoint to visit.
    if ($f['screens'] === [] && $f['kind'] !== 'cli') {
        foreach ($f['routes'] as $r) {
            if (preg_match('~\b(?:GET|POST|PUT|DELETE)\s+(/[^\s]+)~', $r, $m) === 1) {
                $firstPath = $m[1];
                break;
            }
        }
    }

    $cases = '';

    foreach ($f['tests'] as $testTitle) {
        $t = json_encode($testTitle, JSON_UNESCAPED_SLASHES);
        $p = json_encode($firstPath, JSON_UNESCAPED_SLASHES);

        if ($f['kind'] === 'cli') {
            $cases .= <<<TS

  test.fixme({$t}, async () => {
    // TODO: drive the command once the feature exists.
  });
TS;
        } elseif ($f['kind'] === 'api') {
            $cases .= <<<TS

  test.fixme({$t}, async ({ request }) => {
    const response = await request.get({$p});
    // TODO: assert the JSON envelope once the endpoint exists.
    expect([200, 201, 400, 401, 403, 404, 409, 422]).toContain(response.status());
  });
TS;
        } else {
            $auth = $f['auth'] === 'public' ? '' : ($f['auth'] === 'landlord' ? '    await landlordLogin(page);' . "\n" : '    await login(page);' . "\n");
            $cases .= <<<TS

  test.fixme({$t}, async ({ page }) => {
{$auth}    await goto(page, {$p});
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
TS;
        }
    }

    $spec = <<<TS
import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * {$id} — {$title}  (wave {$f['wave']})
 * Depends on: {$depends}
 * Legacy: {$f['legacy']}
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('{$id} {$title}', () => {{$cases}
});
TS;

    put($root, "tests/e2e/{$slug}.spec.ts", $spec, $force, $created, $skipped);

    /* ---- feature page ---------------------------------------------------- */
    $screenRows = '';
    foreach ($f['screens'] as $s) {
        $template = empty($s['template']) ? '—' : '`templates/' . $s['template'] . '`';
        $screenRows .= "| `{$s['route']}` | {$template} | `{$s['legacy']}` |\n";
    }
    $screenRows = $screenRows === '' ? "| — | — | — |\n" : $screenRows;

    $routeRows = '';
    foreach ($f['routes'] as $r) {
        $routeRows .= "- [ ] {$r}\n";
    }

    $testRows = '';
    foreach ($f['tests'] as $t) {
        $testRows .= "- [ ] {$t}\n";
    }

    $artefacts = [];
    if (!empty($f['controller'])) {
        $artefacts[] = "`src/Controller/{$f['controller']}.php`";
    }
    if (!empty($f['repository'])) {
        $artefacts[] = "`src/Repository/{$f['repository']}.php`";
    }
    foreach ($f['services'] ?? [] as $servicePath) {
        $artefacts[] = "`{$servicePath}`";
    }
    if (!empty($f['js'])) {
        $artefacts[] = "`public/assets/js/pages/{$f['js']}.js`";
    }
    $artefacts[] = "`tests/e2e/{$slug}.spec.ts`";

    $md = <<<MD
# {$id} — {$title}

| Field | Value |
|---|---|
| Wave | {$f['wave']} |
| Depends on | {$depends} |
| Legacy | `{$f['legacy']}` |
| Scaffolded files | @ARTEFACTS@ |

## Routes to build

{$routeRows}
## Screens

| Symfony path | Template | Legacy view |
|---|---|---|
{$screenRows}
## Playwright cases

{$testRows}
## Done when

- [ ] Every route answers the JSON envelope (`01-CONVENTIONS.md` section 2), including failures.
- [ ] Permissions checked server-side with the legacy permission keys.
- [ ] Strings come from the translation packs; `app:i18n:check --strict` is clean.
- [ ] 390 px and 360 px: no horizontal page scroll.
- [ ] The CI3 route is moved in `config/parity.moves.yml` and `app:parity:scan --check` passes.
- [ ] The Playwright spec has no `fixme` left for this feature.
- [ ] A manual page exists under `docs/manual/{en,fr,ar}/screens/`.
MD;

    $md = str_replace('@ARTEFACTS@', implode(', ', $artefacts), $md);

    put($root, "config/docs/backlog/{$id}-{$slug}.md", $md, $force, $created, $skipped);
}

fwrite(STDOUT, "scaffold: {$created} created, {$skipped} kept (existing)\n");
fwrite(STDOUT, "master order: config/docs/04-BACKLOG.md\n");
