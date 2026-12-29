<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Conformance;

use KaririCode\AI\Knowledge\Tests\Support\SourceTree;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Specification §31, and decision 1 of ADR-004: only the adapter knows a database, and nothing knows a framework. */
final class StructureTest extends TestCase
{
    /** The roles that a folder of src/ may have. */
    private const array ROLES = [
        'Attribute', 'Configuration', 'Contract', 'Core', 'Enum', 'Event', 'Exception', 'Integration', 'Provider', 'ValueObject',
    ];

    /** What the domain may use besides PHP and itself. */
    private const array DOMAIN = ['KaririCode\AI\Knowledge\\', 'KaririCode\Contract\\', 'KaririCode\Exception\\', 'KaririCode\Serializer\\'];

    #[Test]
    public function everyFolderHasARoleOfTheSpecification(): void
    {
        self::assertSame([], array_values(array_diff($this->folders('src'), self::ROLES)));
        self::assertSame(['Conformance', 'Integration', 'Support', 'Unit', 'fixtures'], $this->folders('tests'));
    }

    #[Test]
    public function onlyTheAdapterKnowsADatabase(): void
    {
        $foreign = [];

        foreach (SourceTree::files('src') as $file => $code) {
            $allowed = str_starts_with($file, 'Integration/Database/') ? [...self::DOMAIN, 'KaririCode\Database\\'] : self::DOMAIN;
            foreach ($this->names($code) as $name) {
                $isGlobal = !str_contains($name, '\\');
                if ($isGlobal ? str_starts_with($name, 'PDO') : !array_any($allowed, static fn(string $prefix): bool => str_starts_with($name, $prefix))) {
                    $foreign[] = "{$file}: {$name}";
                }
            }
        }

        self::assertSame([], $foreign);
    }

    #[Test]
    public function theDomainUsesNothingOfTheAdapter(): void
    {
        foreach (SourceTree::files('src') as $file => $code) {
            if (!str_starts_with($file, 'Integration/')) {
                self::assertStringNotContainsString('AI\Knowledge\Integration', $code, $file);
            }
        }
    }

    #[Test]
    public function anApplicationWithoutTheAdapterInstallsNoDatabasePackage(): void
    {
        /** @var array{require: array<string, string>, suggest: array<string, string>} $manifest */
        $manifest = json_decode(SourceTree::read('composer.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame(['php', 'kariricode/contract', 'kariricode/exception', 'kariricode/serializer'], array_keys($manifest['require']));
        self::assertSame(['ext-pdo_pgsql', 'kariricode/database'], array_keys($manifest['suggest']));
    }

    /** @return list<string> the folders directly below this one, sorted */
    private function folders(string $folder): array
    {
        $folders = glob(SourceTree::ROOT . $folder . '/*', \GLOB_ONLYDIR);
        self::assertIsArray($folders);

        return array_map(basename(...), $folders);
    }

    /** @return list<string> every class, function and constant that a file names, in full */
    private function names(string $code): array
    {
        $statements = (new ParserFactory())->createForHostVersion()->parse($code) ?? [];
        $names = (new NodeFinder())->findInstanceOf((new NodeTraverser(new NameResolver()))->traverse($statements), Name\FullyQualified::class);

        return array_values(array_unique(array_map(static fn(Name $name): string => $name->toString(), $names)));
    }
}
