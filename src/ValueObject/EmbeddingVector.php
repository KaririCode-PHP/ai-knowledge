<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

use KaririCode\Serializer\Core\CanonicalJson;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\Exception\MalformedPayloadException;
use KaririCode\Serializer\ValueObject\JsonNumberObservation;
use KaririCode\Serializer\ValueObject\ObservedJson;

/**
 * K1's bounded, explicitly quantized storage coordinates. The source text
 * remains separate from the storage representation; neither implies authority.
 *
 * @internal
 */
final readonly class EmbeddingVector
{
    private const int MAX_DIMENSIONS = 16_000;
    private const int COORDINATE_BOUND = 18_014_398_509_481_984;

    /** @param list<float> $coordinates */
    private function __construct(
        public string $sourceJson,
        public array $coordinates,
    ) {}

    public static function fromJson(
        string $json,
        int $dimensions,
        int $maxInputBytes,
        int $maxObservationWork,
    ): self|VectorInputFailure {
        if ($dimensions < 1 || $dimensions > self::MAX_DIMENSIONS) {
            return VectorInputFailure::InvalidDimension;
        }
        if ($maxInputBytes < 1 || $maxObservationWork < 1) {
            return VectorInputFailure::InvalidLimits;
        }

        try {
            $read = StrictJsonReader::readObserved(
                json: $json,
                maxInputBytes: $maxInputBytes,
                maxObservationWork: $maxObservationWork,
                depth: 1,
            );
        } catch (MalformedPayloadException) {
            return VectorInputFailure::MalformedInput;
        }

        return self::fromObserved(json: $json, dimensions: $dimensions, read: $read);
    }

    private static function fromObserved(string $json, int $dimensions, ObservedJson $read): self|VectorInputFailure
    {
        if (!is_array($read->value) || count($read->value) !== $dimensions) {
            return VectorInputFailure::InvalidDimension;
        }

        if (count($read->numbers) !== $dimensions) {
            return VectorInputFailure::InvalidCoordinate;
        }

        $coordinates = [];
        foreach ($read->numbers as $index => $observation) {
            $coordinate = self::quantize(value: $read->value[$index], observation: $observation, index: $index);
            if (null === $coordinate) {
                return VectorInputFailure::InvalidCoordinate;
            }
            $coordinates[] = $coordinate;
        }

        return new self($json, $coordinates);
    }

    public function sourceDigest(): string
    {
        return hash('sha256', $this->sourceJson);
    }

    public function storageJson(): string
    {
        return CanonicalJson::of($this->coordinates);
    }

    private static function withinBounds(JsonNumberObservation $observation): bool
    {
        return $observation->compareToInteger(-self::COORDINATE_BOUND) >= 0
            && $observation->compareToInteger(self::COORDINATE_BOUND) <= 0;
    }

    private static function quantize(mixed $value, JsonNumberObservation $observation, int $index): ?float
    {
        if ((!is_int($value) && !is_float($value)) || $observation->path !== [$index]) {
            return null;
        }
        if (!self::withinBounds($observation)) {
            return null;
        }

        $coordinate = unpack('gcoordinate', pack('g', (float) $value))['coordinate'] ?? null;
        if (!is_float($coordinate) || !is_finite($coordinate)) {
            return null;
        }

        return 0.0 === $coordinate ? 0.0 : $coordinate;
    }
}
