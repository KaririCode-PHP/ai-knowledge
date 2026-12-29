<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\Core;

use KaririCode\AI\Knowledge\Core\Name;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('fail-closed')]
final class NameTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function names(): iterable
    {
        yield 'one character' => ['a'];
        yield '128 characters of two bytes' => [str_repeat('é', 128)];
        yield 'spaces, slashes and a character of four bytes' => ['erp://invoices/42 😀'];
        yield 'a zero' => ['0'];
    }

    #[Test]
    #[DataProvider('names')]
    public function aNameHasOneTo128Characters(string $name): void
    {
        self::assertTrue(Name::isValid($name));
    }

    /** @return iterable<string, array{mixed}> */
    public static function notNames(): iterable
    {
        yield 'empty' => [''];
        yield '129 characters' => [str_repeat('a', 129)];
        yield 'a line break inside' => ["a\nb"];
        yield 'a line break at the end' => ["a\n"];
        yield 'a NUL' => ["a\0"];
        yield 'DEL' => ["a\x7F"];
        yield 'a control character of two bytes' => ["a\u{85}"];
        yield 'not UTF-8' => ["\xFF"];
        yield 'a surrogate as three bytes' => ["\xED\xA0\x80"];
        yield 'a number' => [42];
        yield 'nothing' => [null];
        yield 'a list' => [['a']];
    }

    #[Test]
    #[DataProvider('notNames')]
    public function nothingElseIsAName(mixed $value): void
    {
        self::assertFalse(Name::isValid($value));
        self::assertFalse(Name::areValid('a', $value));
        self::assertFalse(Name::areValid($value, 'a'));
    }

    #[Test]
    public function aReferenceMayBeLonger(): void
    {
        self::assertTrue(Name::isValid(str_repeat('é', 512), Name::MAX_REFERENCE_LENGTH));
        self::assertFalse(Name::isValid(str_repeat('é', 513), Name::MAX_REFERENCE_LENGTH));
        self::assertTrue(Name::areValid('a', 'b'));
    }
}
