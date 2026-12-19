<?php

declare(strict_types=1);

$bundle = dirname(__DIR__);
if (is_file($bundle.'/vendor/autoload.php')) {
    require $bundle.'/vendor/autoload.php';

    return;
}

// Load the checkout ahead of mono's optimized class map for the released package.
$mono = dirname($bundle, 2);
require $mono.'/vendor/autoload.php';
$local = new Composer\Autoload\ClassLoader();
$local->addPsr4('Survos\\TuiExtrasBundle\\', $bundle.'/src');
$local->addPsr4('Survos\\A2ui\\', $mono.'/lib/a2ui/src');
$local->register(prepend: true);
