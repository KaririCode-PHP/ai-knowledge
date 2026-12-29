<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Unit\ValueObject;

use KaririCode\AI\Knowledge\ValueObject\ChunkLineage;
use KaririCode\AI\Knowledge\ValueObject\EmbeddingSpace;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ChunkLineageTest extends TestCase
{
    private const string MODEL = 'synthetic-embedding-model';
    private const string REVISION = 'synthetic-embedding-revision';

    #[Test]
    public function enforcesConfiguredSpaceLimits(): void
    {
        foreach ([['', 'r', 1], ['m', '', 1], ['m', 'r', 0], ['m', 'r', 16_001], [str_repeat('a', 129), 'r', 1], ['m', "\xff", 1]] as [$model, $revision, $dimensions]) {
            self::assertNull(EmbeddingSpace::l2(model: $model, revision: $revision, dimensions: $dimensions));
        }
        foreach ([1, 16_000] as $dimensions) {
            self::assertNotNull(EmbeddingSpace::l2(model: str_repeat('é', 128), revision: 'r', dimensions: $dimensions));
        }
    }

    #[Test]
    public function bindsFixtureToActualBytesAndConfiguredSpace(): void
    {
        $dir = __DIR__ . '/../../fixtures/';
        $fixture = json_decode((string) file_get_contents($dir . 'evidence.example.json'), true);
        self::assertIsArray($fixture);
        $expected = $fixture['provenance_hash'];
        self::assertIsString($expected);
        $source = (string) file_get_contents($dir . 'source.txt');
        unset($fixture['evidence_id'], $fixture['invocation_id'], $fixture['trust_level'], $fixture['retrieval_scope'], $fixture['captured_at'], $fixture['provenance_hash']);
        $json = json_encode(array_reverse($fixture, true), JSON_THROW_ON_ERROR);
        $space = EmbeddingSpace::l2(model: self::MODEL, revision: self::REVISION, dimensions: 3);
        self::assertNotNull($space);
        $envelope = static fn (string $input, string $digest): string => '{"provenance_hash":"' . $digest . '",' . substr($input, 1);
        $verify = static fn (string $input, string $digest): ?ChunkLineage => ChunkLineage::verify(
            json: $envelope($input, $digest),
            authenticatedTenant: 'tenant_alpha',
            space: $space,
            sourceBytes: $source,
        );
        $lineage = $verify($json, $expected);
        self::assertNotNull($lineage);
        self::assertSame($space, $lineage->space);
        self::assertSame($expected, $lineage->provenanceHash);
        self::assertSame($expected, 'sha256:' . hash('sha256', $lineage->canonicalJson));
        self::assertNull($verify($json, 'sha256:' . str_repeat('0', 64)));
        self::assertNull(ChunkLineage::verify(json: $envelope($json, $expected), authenticatedTenant: 'tenant_alpha', space: $space, sourceBytes: $source . '!'));
        self::assertNull(ChunkLineage::verify(json: $envelope($json, $expected), authenticatedTenant: 'other', space: $space, sourceBytes: $source));
        self::assertNull($verify('{"chunk_index":4,' . substr($json, 1), $expected));
        foreach (['4.00000000000000001', '"4"', '-1', '9007199254740992'] as $token) {
            self::assertNull($verify(str_replace('"chunk_index":4', '"chunk_index":' . $token, $json), $expected));
        }
        self::assertNull($verify(str_replace('"embedding_dimensions":3', '"embedding_dimensions":3.00000000000000001', $json), $expected));
        $padded = str_pad($json, 32_768 - \strlen($envelope($json, $expected)) + \strlen($json));
        self::assertNotNull($verify($padded, $expected));
        self::assertNull($verify($padded . ' ', $expected));
        ksort($fixture);
        foreach ([-1, '4', null] as $badIndex) {
            $invalid = json_encode(array_replace($fixture, ['chunk_index' => $badIndex]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            self::assertNull($verify($invalid, 'sha256:' . hash('sha256', $invalid)));
        }
        self::assertNull($verify(str_replace('"chunk_index"', '"unknown_index"', $json), $expected));
        foreach (['embedding_model' => 'other', 'embedding_revision' => 'other', 'embedding_dimensions' => 2, 'chunk_id' => '', 'extra' => 'x', 'source_ref' => str_repeat('x', 513), 'chunk_index' => 9_007_199_254_740_992] as $key => $value) {
            $changed = array_replace($fixture, [$key => $value]);
            ksort($changed);
            $text = json_encode($changed, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            self::assertNull($verify($text, 'sha256:' . hash('sha256', $text)), $key);
        }
        foreach ([0, 9_007_199_254_740_991] as $index) {
            $fixture['chunk_index'] = $index;
            $fixture['chunk_id'] = "café";
            $text = json_encode($fixture, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $hash = 'sha256:' . hash('sha256', $text);
            self::assertSame($text, $verify($text, $hash)?->canonicalJson);
            self::assertNull($verify(str_replace('é', "e\u{0301}", $text), $hash));
        }
    }
}
