<?php

declare(strict_types=1);

// Reuse Serializer's canonical form for the already-quantized value.
// This is not an implemented adapter: it tests the proposed transfer format.
use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;

require $argv[1];
while (false !== ($line = fgets(STDIN))) {
    $token = trim($line);
    $read = StrictJsonReader::readObserved(json: $token, maxInputBytes: 512, maxObservationWork: 1);
    if (count($read->numbers) !== 1 || (!is_int($read->value) && !is_float($read->value))) {
        exit(1);
    }
    $number = $read->numbers[0];
    if ($number->compareToInteger(-18_014_398_509_481_984) < 0 || $number->compareToInteger(18_014_398_509_481_984) > 0) {
        exit(1);
    }
    $value = (float) $read->value;
    $bits = pack('g', $value);
    $decoded = unpack('gcoordinate', $bits);
    $quantized = $decoded['coordinate'] ?? null;
    if (!is_float($quantized) || !is_finite($quantized)) {
        exit(1);
    }
    // RFC 8785 canonicalizes either sign of zero to zero. Match that
    // representation explicitly; source bytes remain distinct.
    $storage = $quantized === 0.0 ? 0.0 : $quantized;
    printf("%s\t%s\n", bin2hex(pack('g', $storage)), CanonicalJson::of($storage));
}
