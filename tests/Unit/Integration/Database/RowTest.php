<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\Integration\Database;

use KaririCode\AI\Knowledge\Exception\CorruptStorageException;
use KaririCode\AI\Knowledge\Integration\Database\Row;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RowTest extends TestCase
{
    #[Test]
    public function aColumnIsReadAsTheTypeItHas(): void
    {
        $row = new Row(['text' => '4', 'integer' => 4, 'flag' => false, 'float' => 0.5, 'float as text' => '1e-3', 'null' => null]);

        self::assertSame(['4', 4, false], [$row->text('text'), $row->integer('integer'), $row->flag('flag')]);
        self::assertSame([0.5, 0.001, 4.0], [$row->distance('float'), $row->distance('float as text'), $row->distance('integer')]);
        self::assertSame([true, true, false], [$row->isNull('null'), $row->isNull('missing'), $row->isNull('flag')]);
    }

    /** @return iterable<string, array{\Closure(Row): mixed}> */
    public static function wrongReads(): iterable
    {
        yield 'a text from a number' => [static fn(Row $row): mixed => $row->text('integer')];
        yield 'a text from nothing' => [static fn(Row $row): mixed => $row->text('missing')];
        yield 'a number from a text' => [static fn(Row $row): mixed => $row->integer('text')];
        yield 'a flag from a number' => [static fn(Row $row): mixed => $row->flag('integer')];
        yield 'a distance from a word' => [static fn(Row $row): mixed => $row->distance('word')];
        yield 'a distance that is not a number' => [static fn(Row $row): mixed => $row->distance('nan')];
        yield 'an infinite distance' => [static fn(Row $row): mixed => $row->distance('infinite')];
        yield 'an infinite distance as a text' => [static fn(Row $row): mixed => $row->distance('huge')];
        yield 'a distance from nothing' => [static fn(Row $row): mixed => $row->distance('missing')];
    }

    /** @param \Closure(Row): mixed $read */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('wrongReads')]
    public function nothingIsConverted(\Closure $read): void
    {
        $this->expectException(CorruptStorageException::class);

        $read(new Row(['text' => '4', 'integer' => 1, 'word' => 'Infinity', 'nan' => \NAN, 'infinite' => \INF, 'huge' => '1e400']));
    }
}
