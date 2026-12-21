<?php
// โหลดทุกอย่างที่แอปต้องใช้ (ใช้ร่วมกันทั้ง index.php, install.php, tools/ และ tests/)

define('APP_DIR', __DIR__);
define('ROOT_DIR', dirname(__DIR__));
if (!defined('STORAGE_DIR')) define('STORAGE_DIR', ROOT_DIR . '/storage');
define('APP_VERSION', '2.15.0');
define('APP_NAME', 'AMN SURE');
define('MIN_PHP', '7.4.0');

mb_internal_encoding('UTF-8');

$cfgFile = APP_DIR . '/config.php';
$GLOBALS['APP_CONFIG'] = is_file($cfgFile) ? (require $cfgFile) : [];
date_default_timezone_set($GLOBALS['APP_CONFIG']['timezone'] ?? 'Asia/Bangkok');

// exception ไม่เก็บค่า argument (รหัสผ่านฐานข้อมูล/อีเมลจะไม่ไปโผล่ใน trace หรือ log)
@ini_set('zend.exception_ignore_args', '1');
require APP_DIR . '/lib/support.php';
require APP_DIR . '/lib/db.php';
require APP_DIR . '/lib/perm.php';
require APP_DIR . '/lib/auth.php';
require APP_DIR . '/lib/view.php';
require APP_DIR . '/lib/fields.php';
require APP_DIR . '/lib/compute.php';
require APP_DIR . '/lib/records.php';
require APP_DIR . '/lib/present.php';
require APP_DIR . '/lib/seed.php';
require APP_DIR . '/lib/users.php';
require APP_DIR . '/lib/options.php';
require APP_DIR . '/lib/mailer.php';
require APP_DIR . '/lib/twofactor.php';
require APP_DIR . '/lib/sessions.php';
require APP_DIR . '/lib/notify.php';
require APP_DIR . '/lib/push.php';
require APP_DIR . '/lib/live.php';
require APP_DIR . '/lib/line.php';
require APP_DIR . '/lib/files.php';
require APP_DIR . '/lib/inspect.php';
require APP_DIR . '/lib/cost.php';
require APP_DIR . '/lib/hr.php';
require APP_DIR . '/lib/avatar.php';
require APP_DIR . '/lib/demand.php';
require APP_DIR . '/lib/secost.php';
require APP_DIR . '/lib/sure_roles.php';
require APP_DIR . '/lib/ma.php';

function app_installed(): bool
{
    return (bool) config('db');
}
