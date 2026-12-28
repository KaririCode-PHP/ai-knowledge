<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;

// The experiment uses real sibling development checkouts, never runtime dependencies.
$provided = getenv('KC_AI_RESEARCH_ROOT');
$root = false === $provided ? dirname(__DIR__, 4) : $provided;
$loader = require $root . '/ai-platform/vendor/autoload.php';
if (!$loader instanceof ClassLoader) {
    throw new RuntimeException('Invalid Platform Composer loader');
}
$loader->addPsr4('KaririCode\\AI\\Agent\\Tests\\', $root . '/ai-agent/tests');
$loader->addPsr4('KaririCode\\AI\\Agent\\', $root . '/ai-agent/src');
require $root . '/mcp/vendor/autoload.php';

return $root;
