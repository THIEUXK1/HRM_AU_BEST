<?php
declare(strict_types=1);

/**
 * Điểm khởi tạo chung cho mọi entry point.
 * Nạp cấu hình + hạ tầng + helper. KHÔNG chứa logic nghiệp vụ, KHÔNG in HTML.
 */

mb_internal_encoding('UTF-8');

define('BASE_PATH', __DIR__);
define('APP_PATH',  __DIR__ . '/app');
define('VIEW_PATH', __DIR__ . '/app/Views');

$GLOBALS['config'] = require BASE_PATH . '/config/config.php';

require APP_PATH . '/Support/Database.php';
require APP_PATH . '/Helpers/functions.php';
