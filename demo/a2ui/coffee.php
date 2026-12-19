<?php

declare(strict_types=1);

use Survos\TuiExtrasBundle\Command\BrowseA2uiCommand;
use Symfony\Component\Console\Application;

$bundle = dirname(__DIR__, 2);
if (is_file($bundle.'/vendor/autoload.php')) {
    require $bundle.'/vendor/autoload.php';
} elseif (is_file(dirname($bundle, 2).'/vendor/autoload.php')) {
    require $bundle.'/tests/bootstrap.php';
} elseif (is_file(dirname($bundle, 2).'/autoload.php')) {
    require dirname($bundle, 2).'/autoload.php';
} else {
    fwrite(STDERR, "Install the TUI Extras dependencies and optional survos/a2ui library first.\n");
    exit(1);
}

$app = new Application();
$app->addCommand(new BrowseA2uiCommand());
$app->setDefaultCommand('browse:a2ui', true);
$app->run();
