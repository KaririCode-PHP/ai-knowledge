<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\Exception;

use KaririCode\AI\Knowledge\Exception\CorruptStorageException;
use KaririCode\AI\Knowledge\Exception\KnowledgeCode;
use KaririCode\AI\Knowledge\Exception\KnowledgeStorageException;
use KaririCode\AI\Knowledge\Exception\UnusableConnectionException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FailureTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): \Throwable, class-string, int, string}> */
    public static function failures(): iterable
    {
        yield 'a statement failed' => [
            static fn(): \Throwable => KnowledgeStorageException::statementFailed('55P03'), Runtime::class, 5900,
            'The database did not answer a statement of the knowledge storage.',
        ];
        yield 'a vector changed' => [
            static fn(): \Throwable => CorruptStorageException::changedVector(), Runtime::class, 5901,
            'The database does not hold the vector that it was given.',
        ];
        yield 'an infinite distance' => [
            static fn(): \Throwable => CorruptStorageException::unusableDistance(), Runtime::class, 5901,
            'A stored vector gives a distance that is not a finite number.',
        ];
        yield 'a value of another type' => [
            static fn(): \Throwable => CorruptStorageException::unexpectedValue(), Runtime::class, 5901,
            'A column of the knowledge storage holds a value of an unexpected type.',
        ];
        yield 'another database' => [
            static fn(): \Throwable => UnusableConnectionException::notPostgreSql(), Configuration::class, 5902,
            'The knowledge storage needs a connection to PostgreSQL.',
        ];
        yield 'an open transaction' => [
            static fn(): \Throwable => UnusableConnectionException::openTransaction(), Configuration::class, 5902,
            'The knowledge storage opens its own transaction, and this connection has one open.',
        ];
        yield 'a role that was not granted' => [
            static fn(): \Throwable => UnusableConnectionException::roleNotGranted('kc_ai_knowledge_reader'), Configuration::class, 5902,
            'The login role of the connection was not granted the role that this call needs.',
        ];
        yield 'a role above the rules' => [
            static fn(): \Throwable => UnusableConnectionException::roleIsAboveTheRules(), Configuration::class, 5902,
            'The login role of the connection is not bound by row-level security, or may take on a role that is not.',
        ];
        yield 'no rules' => [
            static fn(): \Throwable => UnusableConnectionException::rulesAreOff(), Configuration::class, 5902,
            'Row-level security is not enabled and forced on every table of the knowledge storage.',
        ];
    }

    /**
     * @param \Closure(): \Throwable $make
     * @param class-string           $family
     */
    #[Test]
    #[DataProvider('failures')]
    public function everyFailureHasOneCodeOneFamilyAndOneSentence(\Closure $make, string $family, int $code, string $message): void
    {
        $failure = $make();

        self::assertInstanceOf($family, $failure);
        self::assertSame($code, $failure->getCode());
        self::assertSame('[AIK_' . $code . '] ' . $message, $failure->getMessage());
        self::assertNull($failure->getPrevious());
    }

    #[Test]
    public function whatVariesIsDataAndNotText(): void
    {
        self::assertSame('55P03', KnowledgeStorageException::statementFailed('55P03')->sqlState);
        self::assertNull(KnowledgeStorageException::statementFailed(null)->sqlState);
        self::assertSame('kc_ai_knowledge_writer', UnusableConnectionException::roleNotGranted('kc_ai_knowledge_writer')->missingRole);
        self::assertNull(UnusableConnectionException::rulesAreOff()->missingRole);
    }

    #[Test]
    public function theCodesAreInTheBlockOfThisLibrary(): void
    {
        self::assertSame('AIK', KnowledgeCode::prefix());
        self::assertSame([5900, 5999], [KnowledgeCode::block()->first, KnowledgeCode::block()->last]);
    }
}
