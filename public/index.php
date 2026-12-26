<?php
declare(strict_types=1);

if (PHP_VERSION_ID < 80500) {
    http_response_code(500);
    exit('DjevelLama needs PHP 8.5 or newer. This server runs ' . PHP_VERSION . '. You can usually change the PHP version in your web host\'s control panel.');
}
$root = dirname(__DIR__);
@mkdir("$root/data/logs", 0775, true);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', "$root/data/logs/error.log");
require "$root/vendor/autoload.php";
(new DjevelLama\App($root))->run();
