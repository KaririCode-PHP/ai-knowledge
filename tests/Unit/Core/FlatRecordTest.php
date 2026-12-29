<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\Core;

use KaririCode\AI\Knowledge\Core\FlatRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('fail-closed')]
final class FlatRecordTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function notRecords(): iterable
    {
        yield 'no JSON' => ['invoice'];
        yield 'nothing' => [''];
        yield 'a text' => ['"invoice"'];
        yield 'a list' => ['["invoice"]'];
        yield 'an object in the object' => ['{"a":{"b":1}}'];
        yield 'a list in the object' => ['{"a":[]}'];
        yield 'one name twice' => ['{"a":1,"a":1}'];
        yield 'half a surrogate pair' => ['{"a":"\ud800"}'];
    }

    #[Test]
    #[DataProvider('notRecords')]
    public function onlyOneFlatObjectIsARecord(string $json): void
    {
        self::assertNull(FlatRecord::read($json));
    }

    #[Test]
    public function aRecordHasAtMost32KiB(): void
    {
        self::assertNotNull(FlatRecord::read(str_pad('{"a":1}', 32_768)));
        self::assertNull(FlatRecord::read(str_pad('{"a":1}', 32_769)));
    }

    #[Test]
    public function aMemberIsReadAsItsTypeOrNotAtAll(): void
    {
        $record = FlatRecord::read('{"text":"4","integer":4,"float":4.0,"none":null}');

        self::assertNotNull($record);
        self::assertSame(['4', '', '', '', ''], array_map($record->text(...), ['text', 'integer', 'float', 'none', 'missing']));
        self::assertSame([4, -1, -1, -1, -1], array_map($record->integer(...), ['integer', 'text', 'float', 'none', 'missing']));
    }

    #[Test]
    public function theOrderOfTheMembersDoesNotMatter(): void
    {
        self::assertTrue(FlatRecord::read('{"b":true,"a":1}')?->equals(['a' => 1, 'b' => true]));
        self::assertTrue(FlatRecord::read('{"a":1,"b":true}')?->equals(['b' => true, 'a' => 1]));
    }

    /** @return iterable<string, array{string}> */
    public static function otherRecords(): iterable
    {
        yield 'another value' => ['{"a":2,"b":null}'];
        yield 'another type' => ['{"a":"1","b":null}'];
        yield 'a decimal point' => ['{"a":1.0,"b":null}'];
        yield 'a member too few' => ['{"a":1}'];
        yield 'a member too many' => ['{"a":1,"b":null,"c":null}'];
        yield 'another name' => ['{"a":1,"B":null}'];
    }

    #[Test]
    #[DataProvider('otherRecords')]
    public function everyDifferenceMatters(string $json): void
    {
        self::assertFalse(FlatRecord::read($json)?->equals(['a' => 1, 'b' => null]));
    }
}
