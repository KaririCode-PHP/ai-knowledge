<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3) . '/build/inference';
if (! is_file($root . '/vendor/autoload.php')) {
    throw new RuntimeException('Run bash tools/ci/setup-inference.sh from the Knowledge root first.');
}
require $root . '/vendor/autoload.php';

return $root;
