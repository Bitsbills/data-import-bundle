<?php

declare(strict_types=1);

// Standalone checkout uses its own vendor; inside a Catlyn project point CATLYN_TEST_AUTOLOAD at the project's
// autoloader. The integration tests also need CATLYN_PROJECT_ROOT (the project) and KERNEL_CLASS (App\Kernel).
$autoload = getenv('CATLYN_TEST_AUTOLOAD') ?: __DIR__.'/../vendor/autoload.php';
$loader = require $autoload;
$loader->addPsr4('Catlyn\\DataImportBundle\\', __DIR__.'/../src/');
$loader->addPsr4('Catlyn\\DataImportBundle\\Tests\\', __DIR__.'/');

if (($root = getenv('CATLYN_PROJECT_ROOT')) && is_dir($root)) {
    if (!defined('CATLYN_PROJECT_ROOT')) {
        define('CATLYN_PROJECT_ROOT', $root);
    }
    if (class_exists(Symfony\Component\Dotenv\Dotenv::class) && is_file($root.'/.env')) {
        (new Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env');
    }
    Catlyn\Bootstrap::setProjectRoot();
    Catlyn\Bootstrap::bootstrap();
}
