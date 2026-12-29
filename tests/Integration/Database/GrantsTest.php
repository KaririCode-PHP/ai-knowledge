<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Integration\Database;

use KaririCode\AI\Knowledge\Enum\CorpusPermission;
use KaririCode\AI\Knowledge\Integration\Database\CorpusGrants;
use KaririCode\AI\Knowledge\Tests\Support\DatabaseTestCase;
use KaririCode\AI\Knowledge\Tests\Support\RequestContext;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

final class GrantsTest extends DatabaseTestCase
{
    private const string ROWS = <<<'SQL'
        SELECT string_agg(concat_ws(' ', tenant_id, actor_id, permission, corpus_id), ', ' ORDER BY tenant_id, actor_id, permission, corpus_id)
        FROM kc_ai_corpus_grant WHERE actor_id = 'eva'
        SQL;

    #[Test]
    public function aRightIsGivenAndTakenAway(): void
    {
        $grants = $this->grants();

        self::assertTrue($grants->allow('contracts', 'eva', CorpusPermission::Read));
        self::assertTrue($grants->allow('contracts', 'eva', CorpusPermission::Read));
        self::assertTrue($grants->allow('contracts', 'eva', CorpusPermission::Write));
        self::assertSame('acme eva read contracts, acme eva write contracts', self::$database->value(self::ROWS));

        self::assertTrue($grants->revoke('contracts', 'eva', CorpusPermission::Read));
        self::assertTrue($grants->revoke('contracts', 'eva', CorpusPermission::Read));
        self::assertSame('acme eva write contracts', self::$database->value(self::ROWS));
    }

    #[Test]
    #[Group('fail-closed')]
    public function theRightsOfOtherTenantsStayAsTheyAre(): void
    {
        self::assertTrue($this->grants('acme')->allow('contracts', 'eva', CorpusPermission::Read));
        self::assertTrue($this->grants('globex')->allow('contracts', 'eva', CorpusPermission::Read));

        self::assertTrue($this->grants('globex')->revoke('contracts', 'eva', CorpusPermission::Read));

        self::assertSame('acme eva read contracts', self::$database->value(self::ROWS));
    }

    #[Test]
    #[Group('fail-closed')]
    public function nobodyChangesARight(): void
    {
        $grants = new CorpusGrants($this->connection, RequestContext::signedOut());

        self::assertFalse($grants->allow('contracts', 'eva', CorpusPermission::Read));
        self::assertFalse($grants->revoke('invoices', 'ana', CorpusPermission::Read));
        self::assertNull(self::$database->value(self::ROWS));
        self::assertSame(4, self::$database->value('SELECT count(*) FROM kc_ai_corpus_grant'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aNameThatCannotExistIsRefused(): void
    {
        self::assertFalse($this->grants()->allow('', 'eva', CorpusPermission::Read));
        self::assertFalse($this->grants()->allow('contracts', "eva\n", CorpusPermission::Read));
        self::assertFalse($this->grants()->revoke("contracts\0", 'eva', CorpusPermission::Read));
    }
}
