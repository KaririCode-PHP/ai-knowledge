<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Conformance;

use KaririCode\AI\Knowledge\Exception\KnowledgeCode;
use KaririCode\AI\Knowledge\Tests\Support\SourceTree;
use KaririCode\Exception\ErrorCodeTable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Specification §8.4: one class and one code for each failure, a fixed sentence for each rule, and data in properties. */
final class ExceptionShapeTest extends TestCase
{
    #[Test]
    public function aFailureIsBuiltByItsNamedConstructorsOnly(): void
    {
        foreach ($this->failures() as $name => $type) {
            self::assertTrue($type->getConstructor()?->isPrivate(), $name);
            self::assertNotSame([], $this->namedConstructors($type), $name);
        }
        self::assertCount(\count(KnowledgeCode::cases()), $this->failures());
    }

    #[Test]
    public function aFailureHasOneCodeAndNoOtherFailureHasIt(): void
    {
        $codes = [];

        foreach ($this->failures() as $name => $type) {
            $own = array_map(fn(\ReflectionMethod $method): int => (int) $this->build($method, 'a')->getCode(), $this->namedConstructors($type));
            self::assertCount(1, array_unique($own), $name);
            $codes = [...$codes, ...array_unique($own)];
        }

        self::assertSame(array_unique($codes), $codes);
        sort($codes);
        self::assertSame(array_map(static fn(KnowledgeCode $code): int => $code->value, KnowledgeCode::cases()), $codes);
    }

    /** A rule states itself. What varies is data, so that no id and no text of a corpus gets into a log. */
    #[Test]
    public function theSentenceOfARuleDoesNotVary(): void
    {
        foreach ($this->failures() as $name => $type) {
            foreach ($this->namedConstructors($type) as $method) {
                self::assertSame($this->build($method, 'a')->getMessage(), $this->build($method, 'b')->getMessage(), "{$name}::{$method->getName()}()");
            }
        }
    }

    #[Test]
    public function aFailureNamesThePlaceThatThrewIt(): void
    {
        foreach ($this->failures() as $name => $type) {
            foreach ($this->namedConstructors($type) as $method) {
                [$failure, $line] = [$method->getClosure()(...array_fill(0, $method->getNumberOfParameters(), 'a')), __LINE__];
                self::assertInstanceOf(\Throwable::class, $failure);
                self::assertSame([__FILE__, $line], [$failure->getFile(), $failure->getLine()], "{$name}::{$method->getName()}()");
            }
        }
    }

    #[Test]
    public function nothingElseBuildsAFailure(): void
    {
        foreach (array_diff_key(SourceTree::types(), $this->failures()) as $name => $type) {
            foreach (SourceTree::methods($type) as $method) {
                self::assertDoesNotMatchRegularExpression('/(Exception|Throwable|Error)(\||$)/', (string) $method->getReturnType(), "{$name}::{$method->getName()}()");
            }
        }
    }

    #[Test]
    public function theCodesAreInTheBlockThatTheRegistryGivesThisPackage(): void
    {
        $table = new ErrorCodeTable(KnowledgeCode::class);
        $rows = array_values(array_filter(
            explode("\n", SourceTree::read('vendor/kariricode/exception/CODE-BLOCKS.md')),
            static fn(string $line): bool => str_contains($line, '| kariricode/ai-knowledge |'),
        ));

        self::assertCount(1, $rows);
        self::assertStringStartsWith(
            "| {$table->block->first}–{$table->block->last} | {$table->prefix} | kariricode/ai-knowledge |",
            $rows[0],
        );
    }

    /** @return array<string, \ReflectionClass<\Throwable>> */
    private function failures(): array
    {
        return array_filter(SourceTree::types(), static fn(\ReflectionClass $type): bool => $type->isSubclassOf(\Throwable::class));
    }

    /**
     * @param \ReflectionClass<\Throwable> $type
     *
     * @return list<\ReflectionMethod>
     */
    private function namedConstructors(\ReflectionClass $type): array
    {
        return array_values(array_filter(
            SourceTree::methods($type),
            static fn(\ReflectionMethod $method): bool => $method->isStatic() && $method->isPublic(),
        ));
    }

    /** Every parameter of a named constructor of this library takes a text. */
    private function build(\ReflectionMethod $method, string $value): \Throwable
    {
        $failure = $method->invoke(null, ...array_fill(0, $method->getNumberOfParameters(), $value));
        self::assertInstanceOf(\Throwable::class, $failure);

        return $failure;
    }
}
