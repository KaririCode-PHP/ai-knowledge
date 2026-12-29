<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Conformance;

use KaririCode\AI\Knowledge\Tests\Support\SourceTree;
use KaririCode\Contract\Security\Identity;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Specification §17.1 and §32.3: what a version promises for each type, and what its documentation says. */
final class ApiSurfaceTest extends TestCase
{
    /** A change here is a change of what a version promises, and not a detail. */
    private const array INTERNAL = [
        'Core\Caller',
        'Core\FlatRecord',
        'Core\LineageFields',
        'Core\Name',
        'Integration\Database\IncomingRevision',
        'Integration\Database\KnowledgeRole',
        'Integration\Database\Observer',
        'Integration\Database\Row',
        'Integration\Database\ScopedTransaction',
        'Integration\Database\StoredVector',
    ];

    private const array DOCUMENTED = ['Preconditions:', 'Thread-safety:', 'Side effects:', 'Example:', 'References:'];

    /** The first stable type is a decision of its own. 0.1 has none. */
    #[Test]
    public function everyTypeIsExperimentalOrInternal(): void
    {
        $tiers = array_map($this->tier(...), SourceTree::types());

        self::assertSame(self::INTERNAL, array_keys($tiers, 'internal', true));
        self::assertSame([], array_keys(array_diff_key($tiers, array_flip(self::INTERNAL)), '', true));
        self::assertNotContains('api', $tiers);
    }

    #[Test]
    public function everyPublicTypeSaysWhatItNeedsAndWhatItDoes(): void
    {
        foreach ($this->publicTypes() as $name => $type) {
            $documentation = (string) $type->getDocComment();
            foreach (self::DOCUMENTED as $part) {
                self::assertStringContainsString("\n * {$part}", $documentation, $name);
            }
        }
    }

    #[Test]
    public function aPublicMemberNamesNoInternalType(): void
    {
        $internal = [];

        foreach ($this->publicTypes() as $name => $type) {
            foreach ($this->declarations($type) as $place => $declared) {
                foreach (self::INTERNAL as $hidden) {
                    if (str_contains($declared, 'KaririCode\AI\Knowledge\\' . $hidden)) {
                        $internal[] = "{$name}{$place}: {$hidden}";
                    }
                }
            }
        }

        self::assertSame([], $internal);
    }

    /** ADR-004, decision 2. A parameter could be filled from a request, a model or a document. */
    #[Test]
    #[Group('fail-closed')]
    public function nobodyTellsTheStorageWhoIsAsking(): void
    {
        $methods = 0;

        foreach ($this->publicTypes() as $name => $type) {
            if (!str_starts_with($name, 'Contract\\') && !str_starts_with($name, 'Integration\\')) {
                continue;
            }
            foreach (SourceTree::methods($type) as $method) {
                foreach ($method->isPublic() ? $method->getParameters() : [] as $parameter) {
                    ++$methods;
                    self::assertDoesNotMatchRegularExpression('/tenant|identity|caller/i', $parameter->getName(), "{$name}::{$method->getName()}()");
                    self::assertStringNotContainsString(Identity::class, (string) $parameter->getType(), "{$name}::{$method->getName()}()");
                }
            }
        }

        self::assertGreaterThan(10, $methods, 'the parameters were found');
    }

    /** @return array<string, \ReflectionClass<object>> */
    private function publicTypes(): array
    {
        return array_diff_key(SourceTree::types(), array_flip(self::INTERNAL));
    }

    /**
     * @param \ReflectionClass<object> $type
     *
     * @return string the one tier in the documentation of a type, or an empty text when it has none or two
     */
    private function tier(\ReflectionClass $type): string
    {
        return 1 === preg_match_all('/^ \* @(api|experimental|internal)$/m', (string) $type->getDocComment(), $tags) ? $tags[1][0] : '';
    }

    /**
     * @param \ReflectionClass<object> $type
     *
     * @return iterable<string, string> the types in what this one declares for others, by their place; a member marked as internal is left out
     */
    private function declarations(\ReflectionClass $type): iterable
    {
        foreach (SourceTree::methods($type) as $method) {
            if (!$method->isPublic() || str_contains((string) $method->getDocComment(), '@internal')) {
                continue;
            }
            yield "::{$method->getName()}()" => (string) $method->getReturnType();
            foreach ($method->getParameters() as $parameter) {
                yield "::{$method->getName()}(\${$parameter->getName()})" => (string) $parameter->getType();
            }
        }
        foreach ($type->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            yield "::\${$property->getName()}" => (string) $property->getType();
        }
    }
}
