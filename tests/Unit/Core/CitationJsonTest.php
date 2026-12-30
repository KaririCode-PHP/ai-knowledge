<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\Core;

use KaririCode\AI\Knowledge\Core\CitationJson;
use KaririCode\AI\Knowledge\Tests\Support\ExampleRecords;
use KaririCode\AI\Knowledge\ValueObject\Citation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CitationJsonTest extends TestCase
{
    #[Test]
    public function theRecordIsTheOneThatAnotherProgramComputes(): void
    {
        self::assertSame(ExampleRecords::citationJson(), CitationJson::write(Citation::of(ExampleRecords::evidence())));
    }

    #[Test]
    public function aRecordResolvesToTheEvidenceItNames(): void
    {
        $evidence = ExampleRecords::evidence();

        self::assertEquals(Citation::of($evidence), CitationJson::read(ExampleRecords::citationJson(), $evidence));
    }

    /** @return iterable<string, array{string, string|int|bool|null}> */
    public static function changes(): iterable
    {
        yield 'a claim that nobody checked' => ['support_status', 'verified'];
        yield 'a method' => ['verification_method', 'human'];
        yield 'a review' => ['verification_ref', 'review-1'];
        yield 'no caveat' => ['faithfulness_caveat', false];
        yield 'another tenant' => ['tenant_id', 'globex'];
        yield 'another corpus' => ['corpus_id', 'contracts'];
        yield 'another corpus revision' => ['corpus_revision', '1'];
        yield 'another revision' => ['source_revision', '8'];
        yield 'another chunk' => ['chunk_id', 'note'];
        yield 'another text' => ['content_digest', str_repeat('0', 64)];
        yield 'another space' => ['embedding_dimensions', 3];
        yield 'another id' => ['citation_id', 'cit_1'];
        yield 'a score' => ['score', 1];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('changes')]
    public function aChangedRecordIsRefused(string $member, string|int|bool|null $value): void
    {
        /** @var array<string, mixed> $record */
        $record = json_decode(ExampleRecords::citationJson(), true, flags: \JSON_THROW_ON_ERROR);

        self::assertNull(CitationJson::read(json_encode([$member => $value] + $record, \JSON_THROW_ON_ERROR), ExampleRecords::evidence()));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCitationOfOtherEvidenceIsRefused(): void
    {
        self::assertNull(CitationJson::read(ExampleRecords::citationJson(), ExampleRecords::evidence(invocationId: 'question-2')));
        self::assertNull(CitationJson::read('{"citation_id":', ExampleRecords::evidence()));
    }
}
