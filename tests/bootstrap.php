<?php declare(strict_types=1);

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($autoload)) {
    require $autoload;
    return;
}

require dirname(__DIR__) . '/src/ByondInterface.php';
require dirname(__DIR__) . '/src/ByondTrait.php';
require dirname(__DIR__) . '/src/Byond.php';
