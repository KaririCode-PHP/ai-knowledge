<?php

declare(strict_types=1);

use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;

$arguments = $_SERVER['argv'] ?? null;
$autoload = is_array($arguments) ? ($arguments[1] ?? null) : null;
if (!is_string($autoload) || '' === $autoload) {
    throw new InvalidArgumentException('Expected Composer autoload path');
}
require $autoload;

while (false !== ($line = fgets(STDIN))) {
    try {
        $canonical = CanonicalJson::of(StrictJsonReader::read(trim($line)));
        echo json_encode(['accepted' => true, 'canonical' => $canonical, 'sha256' => hash('sha256', $canonical)], JSON_THROW_ON_ERROR), PHP_EOL;
    } catch (Throwable $error) {
        echo json_encode(['accepted' => false, 'type' => $error::class], JSON_THROW_ON_ERROR), PHP_EOL;
    }
}
