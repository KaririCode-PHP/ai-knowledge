<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

/**
 * Expected rejection of an input vector before storage admission.
 *
 * @internal
 */
enum VectorInputFailure
{
    case InvalidLimits;
    case InvalidDimension;
    case MalformedInput;
    case InvalidCoordinate;
}
