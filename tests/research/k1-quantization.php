<?php

declare(strict_types=1);

use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;

$arguments = $_SERVER['argv'] ?? null;
$autoload = is_array($arguments) ? ($arguments[1] ?? null) : null;
if (!is_string($autoload) || '' === $autoload) {
    throw new InvalidArgumentException('Expected Composer autoload path');
}
require $autoload;
while (false !== ($line = fgets(STDIN))) {
    $vector = EmbeddingVector::fromJson(
        json: '[' . rtrim($line, "\r\n") . ']',
        dimensions: 1,
        maxInputBytes: 514,
        maxObservationWork: 2,
    );
    if (!$vector instanceof EmbeddingVector) {
        exit(1);
    }

    // The transfer oracle expects one scalar per row, without the vector brackets.
    printf("%s\t%s\n", bin2hex(pack('g', $vector->coordinates[0])), substr($vector->storageJson(), 1, -1));
}
