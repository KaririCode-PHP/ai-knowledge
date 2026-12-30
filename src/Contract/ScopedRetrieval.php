<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Contract;

use KaririCode\AI\Knowledge\Enum\MaterializationRefusal;
use KaririCode\AI\Knowledge\Enum\RetrievalRefusal;
use KaririCode\AI\Knowledge\Exception\CorruptStorageException;
use KaririCode\AI\Knowledge\Exception\KnowledgeStorageException;
use KaririCode\AI\Knowledge\Exception\UnusableConnectionException;
use KaririCode\AI\Knowledge\ValueObject\ChunkReference;
use KaririCode\AI\Knowledge\ValueObject\Corpus;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingVector;
use KaririCode\AI\Knowledge\ValueObject\Evidence;
use KaririCode\AI\Knowledge\ValueObject\RetrievalHit;
use KaririCode\AI\Knowledge\ValueObject\SearchBudget;

/**
 * Finds passages for the person who is signed in, and hands out their text.
 *
 * The two steps are apart on purpose. A search returns references and distances, no text. `materialize()` checks the
 * access again and returns the text of one hit, so a right that was taken away in between is taken away.
 *
 * Preconditions: the context of the request holds an `Identity` with a subject and a claim `tenant_id`. Without it both
 * methods refuse.
 *
 * Thread-safety: as an implementation says. One object serves many requests when its context does.
 *
 * Side effects: reads the storage.
 *
 * Example: `$hits = $retrieval->search($corpus, $question, $budget);`
 *
 * References: KC-AI-012-R02, R03, R04; ADR-003; ADR-004.
 *
 * @experimental
 */
interface ScopedRetrieval
{
    /**
     * The nearest chunks, nearest first; equal distances in the order of the document id and the chunk id.
     *
     * An empty list means that the whole corpus revision was compared and holds nothing, or that the right was taken away
     * while the search ran. Everything else that has no hits is a refusal.
     *
     * @return list<RetrievalHit>|RetrievalRefusal
     *
     * @throws KnowledgeStorageException   when the storage did not answer
     * @throws CorruptStorageException     when it holds a value that this library never writes
     * @throws UnusableConnectionException when its set-up does not enforce the access rules
     */
    public function search(Corpus $corpus, EmbeddingVector $question, SearchBudget $budget): array|RetrievalRefusal;

    /**
     * The text behind a hit, if this person may still read it and it is still the one that was found.
     *
     * @param string $invocationId the application's id of the question that the text is for
     *
     * @throws KnowledgeStorageException   when the storage did not answer
     * @throws CorruptStorageException     when it holds a value that this library never writes
     * @throws UnusableConnectionException when its set-up does not enforce the access rules
     */
    public function materialize(ChunkReference $reference, string $invocationId): Evidence|MaterializationRefusal;
}
