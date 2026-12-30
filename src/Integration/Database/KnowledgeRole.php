<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Integration\Database;

/**
 * The roles of resources/database/knowledge.sql. A transaction works as one of them.
 *
 * @internal
 */
enum KnowledgeRole: string
{
    case Reader = 'kc_ai_knowledge_reader';
    case Writer = 'kc_ai_knowledge_writer';
    case Grantor = 'kc_ai_knowledge_grantor';
}
