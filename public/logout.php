<?php
declare(strict_types=1);

/** Entry point: đăng xuất. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AuthRepository.php';
require APP_PATH . '/Repositories/AccessLogRepository.php';
require APP_PATH . '/Services/AuthService.php';

logoutCurrentUser();

header('Location: login.php');
