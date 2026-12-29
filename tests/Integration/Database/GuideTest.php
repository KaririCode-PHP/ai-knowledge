<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Integration\Database;

use KaririCode\AI\Knowledge\Tests\Support\KnowledgeDatabase;
use KaririCode\AI\Knowledge\Tests\Support\RequestContext;
use KaririCode\AI\Knowledge\Tests\Support\SourceTree;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Runs the SQL and the PHP of the documents on a real server, in their order and as they are written there. */
final class GuideTest extends TestCase
{
    private const string GUIDE = 'docs/how-to/postgresql.md';

    /** The first line of a block that needs the server. The other ones need a model or a password. */
    private const string MARK = "// illustrative: needs the PostgreSQL server of docs/how-to/postgresql.md\n";

    /** Who works in a block, by the class that it creates: the login role, its password, and the subject of the identity. */
    private const array ACTORS = [
        'new CorpusGrants(' => ['app_admin', 'and-this-one', 'root'],
        'new PgVectorIngestion(' => ['app_index', 'replace-this-one-too', 'indexer'],
        'new PgVectorRetrieval(' => ['app_web', 'replace-this-one', 'ana'],
    ];

    private KnowledgeDatabase $database;

    /** @var array<string, string> the login roles of the guide, with names of their own: roles belong to the whole server */
    private array $logins = [];

    #[\Override]
    protected function setUp(): void
    {
        $this->database = KnowledgeDatabase::create();
        foreach (self::ACTORS as [$login]) {
            $this->logins[$login] = "{$this->database->name}_{$login}";
        }
        foreach ($this->blocks(self::GUIDE, 'sql') as $sql) {
            $this->database->owner->exec(strtr($sql, $this->logins));
        }
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (!isset($this->database)) {
            return;
        }

        foreach ($this->logins as $login) {
            $this->database->owner->exec("DROP ROLE {$login}");
        }
        $this->database->drop();
    }

    #[Test]
    public function theGuideWorksFromItsFirstToItsLastStep(): void
    {
        $steps = $this->steps(self::GUIDE);
        self::assertCount(4, $steps);

        $variables = $this->follow($steps);

        self::assertIsString($variables['record']);
        self::assertStringContainsString('"source_ref":"erp://invoices/42"', $variables['record']);
        self::assertSame(0, $this->database->value('SELECT count(*) FROM kc_ai_chunk'));
    }

    #[Test]
    public function theFirstPageFindsWhatTheGuideStored(): void
    {
        $page = $this->steps('README.md');
        self::assertCount(2, $page);

        $this->follow([...\array_slice($this->steps(self::GUIDE), 0, 2), ...$page]);
    }

    /**
     * @param list<string> $steps
     *
     * @return array<string, mixed> the variables after the last step
     */
    private function follow(array $steps): array
    {
        $variables = ['embed' => $this->embed(...)];

        foreach ($steps as $step) {
            foreach (self::ACTORS as $class => [$login, $password, $subject]) {
                if (str_contains($step, $class)) {
                    $variables['connection'] = $this->database->connect($this->logins[$login], $password);
                    $variables['context'] = RequestContext::of($subject, 'acme');
                }
            }
            $variables = $this->execute($step, $variables);
        }

        return $variables;
    }

    /**
     * @param array<string, mixed> $variables
     *
     * @return array<string, mixed> the variables that the step leaves for the next one
     */
    private function execute(string $step, array $variables): array
    {
        $file = tempnam(sys_get_temp_dir(), 'guide');
        self::assertIsString($file);
        // assert() does nothing where PHP is set up for production.
        file_put_contents($file, "<?php\ndeclare(strict_types=1);\n" . str_replace('assert(', '\\' . self::class . '::assertTrue(', $step));

        try {
            return (static function (string $__file, array $__variables): array {
                extract($__variables);
                include $__file;

                return array_diff_key(get_defined_vars(), ['__file' => true, '__variables' => true]);
            })($file, $variables);
        } finally {
            unlink($file);
        }
    }

    /** A model that gives every text a place of its own. */
    private function embed(string $text): string
    {
        return json_encode(array_map(static fn(int $axis): float => crc32("{$axis} {$text}") / 0xFFFFFFFF, range(1, 1_024)), \JSON_THROW_ON_ERROR);
    }

    /** @return list<string> the blocks of PHP in a document that need the server */
    private function steps(string $document): array
    {
        return array_values(array_filter(
            $this->blocks($document, 'php'),
            static fn(string $block): bool => str_starts_with($block, self::MARK),
        ));
    }

    /** @return list<string> */
    private function blocks(string $document, string $language): array
    {
        preg_match_all("/^```{$language}\n(.*?)^```$/ms", SourceTree::read($document), $matches);

        return $matches[1];
    }
}
