<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Conformance;

use KaririCode\AI\Knowledge\Tests\Support\SourceTree;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The specification KC-AI-012, tests/traceability.csv, the security policy and the tests say the same. */
final class TraceabilityTest extends TestCase
{
    private const string SPECIFICATION = 'docs/spec/KC-AI-012.md';
    private const string TABLE = 'tests/traceability.csv';

    #[Test]
    public function everyRequirementHasItsAcceptanceTest(): void
    {
        preg_match_all('/^- \*\*KC-AI-012-R(\d\d), /m', SourceTree::read(self::SPECIFICATION), $requirements);
        preg_match_all('/^\| KC-AI-012-T(\d\d) \| /m', SourceTree::read(self::SPECIFICATION), $tests);

        self::assertCount(5, $requirements[1]);
        self::assertSame($requirements[1], $tests[1]);
        self::assertSame(
            array_map(static fn(string $number): string => "KC-AI-012-R{$number},KC-AI-012-T{$number}", $requirements[1]),
            array_values(array_unique(array_map(static fn(array $row): string => "{$row[0]},{$row[1]}", $this->rows()))),
        );
    }

    #[Test]
    public function everyTestThatTheTableNamesExists(): void
    {
        foreach ($this->rows() as [, , $oracle, $evidence]) {
            foreach (explode(' ', $evidence) as $proof) {
                self::assertMatchesRegularExpression('#^tests/(Unit|Integration|Conformance)/[A-Za-z/]+Test\.php::[a-zA-Z]+$#', $proof, $oracle);
                [$file, $method] = explode('::', $proof);
                self::assertStringContainsString("    public function {$method}(", SourceTree::read($file), $oracle);
            }
        }
    }

    #[Test]
    public function everyTestThatTheSecurityPolicyNamesExists(): void
    {
        preg_match_all('/`([A-Z][A-Za-z]+Test)(?:::([a-zA-Z]+))?`/', SourceTree::read('SECURITY.md'), $named, \PREG_SET_ORDER);
        self::assertNotSame([], $named);
        $classes = [];
        foreach (SourceTree::files('tests') as $file => $code) {
            $classes[basename($file, '.php')] = $code;
        }

        foreach ($named as $proof) {
            self::assertArrayHasKey($proof[1], $classes);
            self::assertStringContainsString(
                isset($proof[2]) ? "    public function {$proof[2]}(" : "class {$proof[1]} ",
                $classes[$proof[1]],
                $proof[0],
            );
        }
    }

    /** @return non-empty-list<array{string, string, string, string}> the requirement, the test, what it shows, and the methods that show it */
    private function rows(): array
    {
        $lines = explode("\n", trim(SourceTree::read(self::TABLE)));
        self::assertSame('requirement,test,oracle,evidence', array_shift($lines));
        $rows = [];

        foreach ($lines as $line) {
            $row = str_getcsv($line, escape: '');
            self::assertCount(4, $row, $line);
            $rows[] = [(string) $row[0], (string) $row[1], (string) $row[2], (string) $row[3]];
        }
        self::assertNotSame([], $rows);

        return $rows;
    }
}
