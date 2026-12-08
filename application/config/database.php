<?php
 if (!defined('BASEPATH')) {
     exit('No direct script access allowed');
 }
/*
| -------------------------------------------------------------------
| DATABASE CONNECTIVITY SETTINGS
| -------------------------------------------------------------------
| This file will contain the settings needed to access your database.
|
| For complete instructions please consult the "Database Connection"
| page of the User Guide.
|
| -------------------------------------------------------------------
| EXPLANATION OF VARIABLES
| -------------------------------------------------------------------
|
|	['hostname'] The hostname of your database server.
|	['username'] The username used to connect to the database
|	['password'] The password used to connect to the database
|	['database'] The name of the database you want to connect to
|	['dbdriver'] The database type. ie: mysql.  Currently supported:
                 mysql, mysqli, postgre, odbc, mssql, sqlite, oci8
|	['dbprefix'] You can add an optional prefix, which will be added
|				 to the table name when using the  Active Record class
|	['pconnect'] TRUE/FALSE - Whether to use a persistent connection
|	['db_debug'] TRUE/FALSE - Whether database errors should be displayed.
|	['cache_on'] TRUE/FALSE - Enables/disables query caching
|	['cachedir'] The path to the folder where cache files should be stored
|	['char_set'] The character set used in communicating with the database
|	['dbcollat'] The character collation used in communicating with the database
|
| The $active_group variable lets you choose which connection group to
| make active.  By default there is only one group (the "default" group).
|
| The $active_record variables lets you determine whether or not to load
| the active record class
*/

// The following values will probably need to be changed.


/*
| -------------------------------------------------------------------------
| ONLINE EDITION — tenant-aware connection groups (stage S2)
| -------------------------------------------------------------------------
| The business being served is decided by application/hooks/TenantBoot.php
| BEFORE this file is read. CodeIgniter re-includes this file for every
| $this->load->database($group) call, so the same group names the models
| already use (db_kofarguga … db_tumaki) now point at the current business.
| No model or controller query changes.
*/
$sp_env        = getenv('SP_ENV');
$sp_production = ($sp_env === 'production');

$sp_db_host = getenv('SP_DB_HOST');
if ($sp_db_host === false || $sp_db_host === '') {
    $sp_db_host = 'localhost';
}

$sp_db_user = getenv('SP_DB_USER');
if ($sp_db_user === false || $sp_db_user === '') {
    $sp_db_user = 'root';
}

$sp_db_pass = getenv('SP_DB_PASS');
if ($sp_db_pass === false) {
    $sp_db_pass = '';
}

// Query text and parameters are shown while developing; never in production.
$sp_debug = ($sp_env === 'production') ? false : true;

// Current business database. With no tenant (bare domain, CLI, IP) this is the
// single-install database, so local development behaves exactly as before.
$sp_tenant_db = (defined('SP_TENANT_DB') && SP_TENANT_DB !== '')
    ? SP_TENANT_DB
    : (getenv('SP_DEMO_DB') ?: 'dbkyahi');

$db['default']['username'] = $sp_db_user;
$db['default']['password'] = $sp_db_pass;
$db['default']['database'] = $sp_tenant_db;

// The following values can probably stay the same.
$db['default']['hostname'] = $sp_db_host;
$db['default']['dbdriver'] = 'mysqli'; //Updated to latest driver.
$db['default']['dbprefix'] = '';
$db['default']['pconnect'] = false;
$db['default']['db_debug'] = $sp_debug;
$db['default']['cache_on'] = false;
$db['default']['cachedir'] = '';
$db['default']['char_set'] = 'utf8';
$db['default']['dbcollat'] = 'utf8_general_ci';



// 01 Kofar Guga SF Branch 01 jibia branch

$db['db_kofarguga']['username'] = $sp_db_user;
$db['db_kofarguga']['password'] = $sp_db_pass;
$db['db_kofarguga']['database'] = $sp_tenant_db . '_kofarguga';

// The following values can probably stay the same.
$db['db_kofarguga']['hostname'] = $sp_db_host;
$db['db_kofarguga']['dbdriver'] = 'mysqli'; //Updated to latest driver.
$db['db_kofarguga']['dbprefix'] = '';
$db['db_kofarguga']['pconnect'] = false;
$db['db_kofarguga']['db_debug'] = $sp_debug;
$db['db_kofarguga']['cache_on'] = false;
$db['db_kofarguga']['cachedir'] = '';
$db['db_kofarguga']['char_set'] = 'utf8';
$db['db_kofarguga']['dbcollat'] = 'utf8_general_ci';

// 02 Daura SF Branch 02 salefoen_drinks_goruba

$db['db_duara']['username'] = $sp_db_user;
$db['db_duara']['password'] = $sp_db_pass;
$db['db_duara']['database'] = $sp_tenant_db . '_duara';

// The following values can probably stay the same.
$db['db_duara']['hostname'] = $sp_db_host;
$db['db_duara']['dbdriver'] = 'mysqli'; //Updated to latest driver.
$db['db_duara']['dbprefix'] = '';
$db['db_duara']['pconnect'] = false;
$db['db_duara']['db_debug'] = $sp_debug;
$db['db_duara']['cache_on'] = false;
$db['db_duara']['cachedir'] = '';
$db['db_duara']['char_set'] = 'utf8';
$db['db_duara']['dbcollat'] = 'utf8_general_ci';


// 03 Jibia SF Branch 03 salefoen_drinks_malunfashidb

$db['db_jibia']['username'] = $sp_db_user;
$db['db_jibia']['password'] = $sp_db_pass;
$db['db_jibia']['database'] = $sp_tenant_db . '_jibia';

// The following values can probably stay the same.
$db['db_jibia']['hostname'] = $sp_db_host;
$db['db_jibia']['dbdriver'] = 'mysqli'; //Updated to latest driver.
$db['db_jibia']['dbprefix'] = '';
$db['db_jibia']['pconnect'] = false;
$db['db_jibia']['db_debug'] = $sp_debug;
$db['db_jibia']['cache_on'] = false;
$db['db_jibia']['cachedir'] = '';
$db['db_jibia']['char_set'] = 'utf8';
$db['db_jibia']['dbcollat'] = 'utf8_general_ci';



// 04 DutsinMa SF Main Branch 04 salefoen_headoffice_drink_db

$db['db_dutsinma']['username'] = $sp_db_user;
$db['db_dutsinma']['password'] = $sp_db_pass;
$db['db_dutsinma']['database'] = $sp_tenant_db . '_dutsinma';

// The following values can probably stay the same.
$db['db_dutsinma']['hostname'] = $sp_db_host;
$db['db_dutsinma']['dbdriver'] = 'mysqli'; //Updated to latest driver.
$db['db_dutsinma']['dbprefix'] = '';
$db['db_dutsinma']['pconnect'] = false;
$db['db_dutsinma']['db_debug'] = $sp_debug;
$db['db_dutsinma']['cache_on'] = false;
$db['db_dutsinma']['cachedir'] = '';
$db['db_dutsinma']['char_set'] = 'utf8';
$db['db_dutsinma']['dbcollat'] = 'utf8_general_ci';






// Groups the legacy helpers reference but the historical config never defined.
// They follow the same tenant suffix rule, so a single-database business simply
// has no such database and Reports::_connect_branch() reports it as unavailable.
foreach (array('db_uba', 'db_dandume', 'db_tumaki') as $sp_group) {
    $db[$sp_group] = $db['default'];
    $db[$sp_group]['database'] = $sp_tenant_db . '_' . str_replace('db_', '', $sp_group);
}

// Landlord registry (platform tier). A tenant request never loads this group.
$db['landlord'] = $db['default'];
$db['landlord']['database'] = getenv('SP_LANDLORD_DB') ?: 'sp_landlord';

$sp_ll_user = getenv('SP_LANDLORD_DB_USER');
if ($sp_ll_user !== false && $sp_ll_user !== '') {
    $db['landlord']['username'] = $sp_ll_user;
}

$sp_ll_pass = getenv('SP_LANDLORD_DB_PASS');
if ($sp_ll_pass !== false) {
    $db['landlord']['password'] = $sp_ll_pass;
}

$active_group = 'default';
$active_record = true;

/* End of file database.php */
/* Location: ./application/config/database.php */






