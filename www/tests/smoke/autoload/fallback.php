<?php

define('SITE_DIR', __DIR__ . '/fixtures/site');
require dirname(__DIR__, 4) . '/core/libs/Autoload.php';

if (!class_exists('F3CMS\\oPress')) {
    throw new RuntimeException('Core Press outfit did not load.');
}

if (class_exists('PCMS\\oPress') || class_exists('PCMS\\oPress')) {
    throw new RuntimeException('An absent site Press outfit must not resolve.');
}

if (!class_exists('F3CMS\\oPress', false)) {
    throw new RuntimeException('Core Press outfit is unavailable after the fallback lookup.');
}

if (class_exists('PCMS\\oCategory')) {
    throw new RuntimeException('An absent site Category outfit must not resolve.');
}
if (!class_exists('F3CMS\\oCategory')) {
    throw new RuntimeException('Core Category outfit did not load after a PCMS lookup.');
}

echo "Autoload fallback passed.\n";
