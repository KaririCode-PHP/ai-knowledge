<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

use KaririCode\AI\Knowledge\Enum\VectorFailure;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\Exception\MalformedPayloadException;
use KaririCode\Serializer\ValueObject\JsonNumberObservation;
use KaririCode\Serializer\ValueObject\ObservedJson;

/**
 * The position of one text in an embedding space, as a model computed it.
 *
 * It is read from the JSON list that a model server answers, not from PHP floats, so that a value out of range is seen
 * before it is rounded. Each number is rounded to 64 bits and then to 32 bits, half to even, because that is what the
 * database stores (ADR-003). The coordinates here are the ones the database compares.
 *
 * Preconditions: `fromJson()` returns a VectorFailure unless the text is one flat list of at most 1 MiB, with a number for
 * each dimension of the space and none beyond 2^54 in either direction. A list that was decoded and encoded again gives
 * the same coordinates.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AI\Knowledge\Enum\VectorFailure;
 * use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
 * use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
 *
 * $space = EmbeddingSpace::l2(model: 'bge-m3', revision: '2024-07', dimensions: 3) ?? throw new LogicException();
 * $vector = EmbeddingVector::fromJson('[0.5, -0.0, 0.1]', $space);
 *
 * assert($vector instanceof EmbeddingVector);
 * assert($vector->coordinates === [0.5, 0.0, 0.10000000149011612]);   // what 32 bits can hold
 * assert(EmbeddingVector::fromJson('[0.5, 0.1]', $space) === VectorFailure::InvalidDimension);
 * ```
 *
 * References: KC-AI-012-R03; ADR-003.
 *
 * @experimental
 */
final readonly class EmbeddingVector
{
    /** 2^54. The distance of two vectors within this bound cannot overflow 32 bits (ADR-003). */
    private const int COORDINATE_BOUND = 18_014_398_509_481_984;

    /** 1 MiB: 65 bytes for each of 16,000 numbers. The 17 digits, the sign and the exponent of one need 24. */
    private const int MAX_BYTES = 1_048_576;

    /** One unit for each number that is read and one for its place in the list. */
    private const int MAX_OBSERVATION_WORK = 2 * EmbeddingSpace::MAX_DIMENSIONS;

    /** @param non-empty-list<float> $coordinates */
    private function __construct(
        public EmbeddingSpace $space,
        public array $coordinates,
        /** SHA-256 of the text that the model sent, in lower-case hexadecimal. */
        public string $sourceDigest,
    ) {}

    public static function fromJson(string $json, EmbeddingSpace $space): self|VectorFailure
    {
        try {
            $read = StrictJsonReader::readObserved(
                json: $json,
                maxInputBytes: self::MAX_BYTES,
                maxObservationWork: self::MAX_OBSERVATION_WORK,
                depth: 1,
            );
        } catch (MalformedPayloadException) {
            return VectorFailure::MalformedInput;
        }

        if (!\is_array($read->value) || \count($read->value) !== $space->dimensions) {
            return VectorFailure::InvalidDimension;
        }

        $coordinates = self::coordinates($read->value, $read);

        return [] === $coordinates
            ? VectorFailure::InvalidCoordinate
            : new self(space: $space, coordinates: $coordinates, sourceDigest: hash('sha256', $json));
    }

    /**
     * @param list<mixed> $values
     *
     * @return list<float> empty when one of them is not a coordinate
     */
    private static function coordinates(array $values, ObservedJson $read): array
    {
        if (\count($read->numbers) !== \count($values)) {
            return [];
        }

        $coordinates = [];
        foreach ($read->numbers as $index => $number) {
            $value = $values[$index];
            if ((!\is_int($value) && !\is_float($value)) || !self::isWithinBound($number)) {
                return [];
            }
            $coordinates[] = self::rounded((float) $value);
        }

        return $coordinates;
    }

    private static function isWithinBound(JsonNumberObservation $number): bool
    {
        return $number->compareToInteger(-self::COORDINATE_BOUND) >= 0
            && $number->compareToInteger(self::COORDINATE_BOUND) <= 0;
    }

    /** To 32 bits, half to even; a negative zero becomes a zero. */
    private static function rounded(float $value): float
    {
        /** @var array{1: float} $bits unpack() is typed as an array of anything, and 'g' always gives one float (E-077). */
        $bits = unpack('g', pack('g', $value));

        return $bits[1] + 0.0;
    }
}
