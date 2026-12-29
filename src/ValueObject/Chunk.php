<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\ValueObject;

use KaririCode\AI\Knowledge\Core\Name;

/**
 * A piece of the text of one document revision, as a person or a model will read it.
 *
 * The application cuts the text. The index is the position of the piece in the document, and the id is its name there.
 *
 * Preconditions: `of()` returns null unless the id has 1 to 128 characters without control characters, the index is
 * between 0 and 2^53 - 1, and the content is valid UTF-8 of 1 to 65,536 bytes without a NUL.
 *
 * Thread-safety: immutable, so safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\AI\Knowledge\ValueObject\Chunk;
 *
 * $chunk = Chunk::of(id: 'body', index: 0, content: 'Invoice 42 was paid on 2026-12-01.');
 *
 * assert($chunk?->contentDigest === hash('sha256', 'Invoice 42 was paid on 2026-12-01.'));
 * assert(Chunk::of(id: 'body', index: 0, content: '') === null);
 * ```
 *
 * References: KC-AI-012-R01; ADR-003.
 *
 * @experimental
 */
final readonly class Chunk
{
    public const int MAX_BYTES = 65_536;

    /** The largest integer that every JSON reader gives back unchanged. */
    public const int MAX_INDEX = 9_007_199_254_740_991;

    /** SHA-256 of the content, in lower-case hexadecimal. */
    public string $contentDigest;

    private function __construct(
        public string $id,
        public int $index,
        public string $content,
    ) {
        $this->contentDigest = hash('sha256', $content);
    }

    public static function of(string $id, int $index, string $content): ?self
    {
        return Name::isValid($id) && $index >= 0 && $index <= self::MAX_INDEX && self::isContent($content)
            ? new self(id: $id, index: $index, content: $content)
            : null;
    }

    private static function isContent(string $content): bool
    {
        return '' !== $content
            && \strlen($content) <= self::MAX_BYTES
            && !str_contains($content, "\0")
            && 1 === preg_match('//u', $content);
    }
}
