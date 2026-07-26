<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
App\Core\Auth::logout();
header('Location: login.php');
exit;
