<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| URI ROUTING
| -------------------------------------------------------------------------
| This file lets you re-map URI requests to specific controller functions.
|
| Typically there is a one-to-one relationship between a URL string
| and its corresponding controller class/method. The segments in a
| URL normally follow this pattern:
|
|	example.com/class/method/id/
|
| In some instances, however, you may want to remap this relationship
| so that a different class/function is called than the one
| corresponding to the URL.
|
| Please see the user guide for complete details:
|
|	https://codeigniter.com/user_guide/general/routing.html
|
| -------------------------------------------------------------------------
| RESERVED ROUTES
| -------------------------------------------------------------------------
|
| There are three reserved routes:
|
|	$route['default_controller'] = 'welcome';
|
| This route indicates which controller class should be loaded if the
| URI contains no data. In the above example, the "welcome" class
| would be loaded.
|
|	$route['404_override'] = 'errors/page_missing';
|
| This route will tell the Router which controller/method to use if those
| provided in the URL cannot be matched to a valid route.
|
|	$route['translate_uri_dashes'] = FALSE;
|
| This is not exactly a route, but allows you to automatically route
| controller and method names that contain dashes. '-' isn't a valid
| class or method name character, so it requires translation.
| When you set this option to TRUE, it will replace ALL dashes in the
| controller and method URI segments.
|
| Examples:	my-controller/index	-> my_controller/index
|		my-controller/my-method	-> my_controller/my_method
*/
/*
 * Which application answers depends on the host, decided by the pre_system
 * tenant bootstrap (application/hooks/TenantBoot.php):
 *   - console host  -> the landlord controller (platform tier)
 *   - business host -> the existing POS application (unchanged default: Auth)
 *   - bare/apex host-> the marketing homepage (the product's own site)
 *
 * Note: CI3's default_controller cannot point into a controllers sub-folder;
 * the console therefore lives in the root Landlord controller and dispatches
 * to its own methods/views.
 */
if (defined('SP_IS_LANDLORD') && SP_IS_LANDLORD) {
    $route['default_controller'] = 'Console';
} elseif (defined('SP_IS_DEMO') && SP_IS_DEMO) {
    $route['default_controller'] = 'Home';
} else {
    $route['default_controller'] = 'Auth';
}
$route['404_override'] = '';
$route['translate_uri_dashes'] = false;

/*
 * Marketing homepage. Home::__construct() 404s on a business host, so this
 * route cannot leak the advert into a shop's own domain.
 */
$route['home'] = 'home/index';

/*
 * Public signup (stage S6) — marketing host only, same guard as Home.
 */
$route['signup']          = 'signup/index';
$route['signup/submit']   = 'signup/submit';
$route['signup/received'] = 'signup/received';
$route['signup/status']   = 'signup/status';

/*
 * The shop's own billing desk (stage S9). Business hosts only: the controller
 * redirects a signed-out request to the shop's login.
 */
$route['subscription']                 = 'subscription/index';
$route['subscription/invoice/(:num)']  = 'subscription/invoice/$1';
$route['subscription/claim']           = 'subscription/claim';
$route['subscription/pay']             = 'subscription/pay';
$route['subscription/callback']        = 'subscription/callback';

/*
 * Gateway webhook (apex host only; Billing 404s on a business host).
 */
$route['billing/webhook'] = 'billing/webhook';

/*
 * Platform console (landlord tier). Console is the root entry controller (the
 * door); the screens are directory controllers in application/controllers/landlord/
 * reached at /landlord/<screen> (stage S4). The root class must NOT be called
 * Landlord: CI3 would resolve /landlord/tenants as Landlord::tenants and never
 * reach the directory.
 */
$route['landlord'] = 'console';
$route['landlord/login'] = 'landlord/auth/login';
$route['landlord/logout'] = 'landlord/auth/logout';
$route['landlord/tenant/(:num)'] = 'landlord/tenants/show/$1';

// Online Store: admin login stays reachable at /admin even when the
// storefront toggle switches the base URL to the customer login.
$route['admin'] = 'auth/admin';

$route['setting/outlets/(:num)'] = 'setting/outlets/$1';
$route['setting/users/(:num)'] = 'setting/users/$1';
$route['products/product_category/(:num)'] = 'products/product_category/$1';
$route['products/list_products/(:num)'] = 'products/list_products/$1';
$route['sales/list_sales/(:num)'] = 'sales/list_sales/$1';
$route['sales/opened_bill/(:num)'] = 'sales/opened_bill/$1';
$route['setting/payment_methods/(:num)'] = 'setting/payment_methods/$1';
$route['expenses/view/(:num)'] = 'expenses/view/$1';
$route['products/print_label/(:num)'] = 'products/print_label/$1';
$route['customers/view/(:num)'] = 'customers/view/$1';
$route['setting/suppliers/(:num)'] = 'setting/suppliers/$1';
$route['purchase_order/po_view/(:num)'] = 'purchase_order/po_view/$1';
$route['inventory/view/(:num)'] = 'inventory/view/$1';
$route['debit/view/(:num)'] = 'debit/view/$1';
