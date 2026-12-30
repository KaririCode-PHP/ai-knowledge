<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

/**
 * The link from an answer to the evidence that it names.
 *
 * It says that the text exists, is intact and was readable for this person. It does not say that the text supports the
 * answer: every citation of this version is `unverified`, because nobody independent of the model has looked at it.
 * `CitationJson` writes the record that goes with an answer, and reads it back.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example: `CitationJson::write(Citation::of($evidence))`
 *
 * References: KC-AI-012-R05.
 *
 * @experimental
 */
final readonly class Citation
{
    /** `cit_` and the part of the evidence id that follows `ev_`. An answer cites one evidence once. */
    public string $id;

    private function __construct(public Evidence $evidence)
    {
        $this->id = 'cit_' . substr($evidence->id, 3);
    }

    public static function of(Evidence $evidence): self
    {
        return new self($evidence);
    }
}
