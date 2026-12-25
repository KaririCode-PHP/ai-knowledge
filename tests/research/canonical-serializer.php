<?php

declare(strict_types=1);

use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;

require $argv[1];

while (false !== ($line = fgets(STDIN))) {
    try {
        $canonical = CanonicalJson::of(StrictJsonReader::read(trim($line)));
        echo json_encode(['accepted' => true, 'canonical' => $canonical, 'sha256' => hash('sha256', $canonical)], JSON_THROW_ON_ERROR), PHP_EOL;
    } catch (Throwable $error) {
        echo json_encode(['accepted' => false, 'type' => $error::class], JSON_THROW_ON_ERROR), PHP_EOL;
    }
}
