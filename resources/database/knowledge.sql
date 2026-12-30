-- The tables, the access rules and the roles of kariricode/ai-knowledge.
-- For PostgreSQL 17 with pgvector 1.0.0. The steps around it are explained at
-- https://github.com/KaririCode-PHP/ai-knowledge/blob/main/docs/how-to/postgresql.md
--
-- Run it once, in one transaction, as the role that will own the tables:
--
--   psql --single-transaction --set ON_ERROR_STOP=1 --file knowledge.sql
--
-- Then give the login roles of the application only what each of them needs:
--
--   GRANT kc_ai_knowledge_reader  TO app_web   WITH INHERIT FALSE, SET TRUE;
--   GRANT kc_ai_knowledge_writer  TO app_index WITH INHERIT FALSE, SET TRUE;
--   GRANT kc_ai_knowledge_grantor TO app_admin WITH INHERIT FALSE, SET TRUE;
--
-- No login role of the application may own these tables, be a superuser, have BYPASSRLS or be a member of a role that
-- does. The adapter asks before every call and refuses.

CREATE EXTENSION IF NOT EXISTS vector;

DO $roles$
DECLARE
    role_name text;
BEGIN
    FOREACH role_name IN ARRAY ARRAY['kc_ai_knowledge_reader', 'kc_ai_knowledge_writer', 'kc_ai_knowledge_grantor'] LOOP
        -- Roles belong to the whole server, so another database of it may have created them.
        IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = role_name) THEN
            EXECUTE format('CREATE ROLE %I NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS', role_name);
        END IF;
        EXECUTE format('GRANT USAGE ON SCHEMA %I TO %I', current_schema(), role_name);
    END LOOP;
END
$roles$;

-- Text is compared byte by byte (COLLATE "C"), so that equal distances have one order on every server.

-- A revision of a corpus and its one embedding space.
CREATE TABLE kc_ai_corpus (
    tenant_id            text COLLATE "C" NOT NULL CHECK (char_length(tenant_id) BETWEEN 1 AND 128),
    corpus_id            text COLLATE "C" NOT NULL CHECK (char_length(corpus_id) BETWEEN 1 AND 128),
    corpus_revision      text COLLATE "C" NOT NULL CHECK (char_length(corpus_revision) BETWEEN 1 AND 128),
    embedding_model      text COLLATE "C" NOT NULL CHECK (char_length(embedding_model) BETWEEN 1 AND 128),
    embedding_revision   text COLLATE "C" NOT NULL CHECK (char_length(embedding_revision) BETWEEN 1 AND 128),
    embedding_dimensions integer NOT NULL CHECK (embedding_dimensions BETWEEN 1 AND 16000),
    PRIMARY KEY (tenant_id, corpus_id, corpus_revision)
);

-- Which actor may read or write a corpus. Deleting a row takes the right away.
CREATE TABLE kc_ai_corpus_grant (
    tenant_id  text COLLATE "C" NOT NULL CHECK (char_length(tenant_id) BETWEEN 1 AND 128),
    actor_id   text COLLATE "C" NOT NULL CHECK (char_length(actor_id) BETWEEN 1 AND 128),
    permission text COLLATE "C" NOT NULL CHECK (permission IN ('read', 'write')),
    corpus_id  text COLLATE "C" NOT NULL CHECK (char_length(corpus_id) BETWEEN 1 AND 128),
    -- Never changes. PostgreSQL lets a role lock a row (FOR SHARE) only if it may update one column of the table.
    read_lock  boolean NOT NULL DEFAULT false CHECK (NOT read_lock),
    PRIMARY KEY (tenant_id, actor_id, permission, corpus_id)
);

-- One row for each document: its visible revision, or the mark that it was withdrawn.
CREATE TABLE kc_ai_document (
    tenant_id        text COLLATE "C" NOT NULL CHECK (char_length(tenant_id) BETWEEN 1 AND 128),
    corpus_id        text COLLATE "C" NOT NULL CHECK (char_length(corpus_id) BETWEEN 1 AND 128),
    document_id      text COLLATE "C" NOT NULL CHECK (char_length(document_id) BETWEEN 1 AND 128),
    source_ref       text COLLATE "C" CHECK (char_length(source_ref) BETWEEN 1 AND 512),
    corpus_revision  text COLLATE "C",
    source_revision  text COLLATE "C" CHECK (char_length(source_revision) BETWEEN 1 AND 128),
    -- SHA-256 over the revisions, the reference and the provenance hashes of the chunks: is a second attempt the same?
    content_manifest text COLLATE "C" CHECK (content_manifest ~ '^[0-9a-f]{64}$'),
    withdrawn_at     timestamptz,
    read_lock        boolean NOT NULL DEFAULT false CHECK (NOT read_lock),
    PRIMARY KEY (tenant_id, corpus_id, document_id),
    FOREIGN KEY (tenant_id, corpus_id, corpus_revision) REFERENCES kc_ai_corpus,
    -- A withdrawn document keeps its id and nothing else.
    CHECK (num_nulls(source_ref, corpus_revision, source_revision, content_manifest)
           = CASE WHEN withdrawn_at IS NULL THEN 0 ELSE 4 END)
);

CREATE TABLE kc_ai_chunk (
    tenant_id       text COLLATE "C" NOT NULL,
    corpus_id       text COLLATE "C" NOT NULL,
    document_id     text COLLATE "C" NOT NULL,
    chunk_id        text COLLATE "C" NOT NULL CHECK (char_length(chunk_id) BETWEEN 1 AND 128),
    corpus_revision text COLLATE "C" NOT NULL,
    source_revision text COLLATE "C" NOT NULL,
    chunk_index     bigint NOT NULL CHECK (chunk_index BETWEEN 0 AND 9007199254740991),
    content         text NOT NULL CHECK (octet_length(content) BETWEEN 1 AND 65536),
    content_digest  text COLLATE "C" NOT NULL CHECK (content_digest ~ '^[0-9a-f]{64}$'),
    provenance_hash text COLLATE "C" NOT NULL CHECK (provenance_hash ~ '^sha256:[0-9a-f]{64}$'),
    -- SHA-256 of the vector as the model sent it, before it was rounded to 32 bits.
    vector_digest   text COLLATE "C" NOT NULL CHECK (vector_digest ~ '^[0-9a-f]{64}$'),
    embedding       vector NOT NULL,
    PRIMARY KEY (tenant_id, corpus_id, document_id, chunk_id),
    FOREIGN KEY (tenant_id, corpus_id, document_id) REFERENCES kc_ai_document ON DELETE CASCADE
);

-- What each role may do at all. The writer cannot read a text, and nobody can change a chunk or delete a document.
GRANT SELECT ON kc_ai_corpus, kc_ai_corpus_grant, kc_ai_document, kc_ai_chunk TO kc_ai_knowledge_reader;
GRANT UPDATE (read_lock) ON kc_ai_corpus_grant, kc_ai_document TO kc_ai_knowledge_reader;

GRANT SELECT, INSERT ON kc_ai_corpus TO kc_ai_knowledge_writer;
GRANT SELECT, UPDATE (read_lock) ON kc_ai_corpus_grant TO kc_ai_knowledge_writer;
GRANT SELECT, INSERT, UPDATE (source_ref, corpus_revision, source_revision, content_manifest, withdrawn_at)
    ON kc_ai_document TO kc_ai_knowledge_writer;
GRANT SELECT (tenant_id, corpus_id, document_id, chunk_id, embedding), INSERT, DELETE
    ON kc_ai_chunk TO kc_ai_knowledge_writer;

GRANT SELECT, INSERT, DELETE ON kc_ai_corpus_grant TO kc_ai_knowledge_grantor;

-- Which rows. The adapter sets app.tenant_id and app.actor_id for one transaction. Where they are not set, they are
-- NULL or empty, and no row matches. FORCE binds the owner of the tables too.
ALTER TABLE kc_ai_corpus ENABLE ROW LEVEL SECURITY, FORCE ROW LEVEL SECURITY;
ALTER TABLE kc_ai_corpus_grant ENABLE ROW LEVEL SECURITY, FORCE ROW LEVEL SECURITY;
ALTER TABLE kc_ai_document ENABLE ROW LEVEL SECURITY, FORCE ROW LEVEL SECURITY;
ALTER TABLE kc_ai_chunk ENABLE ROW LEVEL SECURITY, FORCE ROW LEVEL SECURITY;

-- Grants: an actor sees their own, and can lock them but not change them. The grantor manages those of the tenant.
CREATE POLICY own ON kc_ai_corpus_grant FOR SELECT TO kc_ai_knowledge_reader, kc_ai_knowledge_writer
    USING (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND actor_id = (SELECT NULLIF(current_setting('app.actor_id', true), '')));
CREATE POLICY own_lock ON kc_ai_corpus_grant FOR UPDATE TO kc_ai_knowledge_reader, kc_ai_knowledge_writer
    USING (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND actor_id = (SELECT NULLIF(current_setting('app.actor_id', true), '')))
    WITH CHECK (false);
CREATE POLICY tenant_grants ON kc_ai_corpus_grant FOR ALL TO kc_ai_knowledge_grantor
    USING (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), '')))
    WITH CHECK (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), '')));

-- Reading: what the grants of the actor allow, and no withdrawn document. The grants seen here are the actor's own.
CREATE POLICY read ON kc_ai_corpus FOR SELECT TO kc_ai_knowledge_reader
    USING (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND corpus_id IN (SELECT g.corpus_id FROM kc_ai_corpus_grant g WHERE g.permission = 'read'));
CREATE POLICY read ON kc_ai_document FOR SELECT TO kc_ai_knowledge_reader
    USING (withdrawn_at IS NULL
       AND tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND corpus_id IN (SELECT g.corpus_id FROM kc_ai_corpus_grant g WHERE g.permission = 'read'));
CREATE POLICY read_lock ON kc_ai_document FOR UPDATE TO kc_ai_knowledge_reader
    USING (withdrawn_at IS NULL
       AND tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND corpus_id IN (SELECT g.corpus_id FROM kc_ai_corpus_grant g WHERE g.permission = 'read'))
    WITH CHECK (false);
CREATE POLICY read ON kc_ai_chunk FOR SELECT TO kc_ai_knowledge_reader
    USING (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND corpus_id IN (SELECT g.corpus_id FROM kc_ai_corpus_grant g WHERE g.permission = 'read'));

-- Writing: the same with the other permission. A row that is withdrawn cannot be updated any more.
CREATE POLICY write ON kc_ai_corpus FOR SELECT TO kc_ai_knowledge_writer
    USING (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND corpus_id IN (SELECT g.corpus_id FROM kc_ai_corpus_grant g WHERE g.permission = 'write'));
CREATE POLICY write_new ON kc_ai_corpus FOR INSERT TO kc_ai_knowledge_writer
    WITH CHECK (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND corpus_id IN (SELECT g.corpus_id FROM kc_ai_corpus_grant g WHERE g.permission = 'write'));
CREATE POLICY write ON kc_ai_document FOR SELECT TO kc_ai_knowledge_writer
    USING (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND corpus_id IN (SELECT g.corpus_id FROM kc_ai_corpus_grant g WHERE g.permission = 'write'));
CREATE POLICY write_new ON kc_ai_document FOR INSERT TO kc_ai_knowledge_writer
    WITH CHECK (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND corpus_id IN (SELECT g.corpus_id FROM kc_ai_corpus_grant g WHERE g.permission = 'write'));
CREATE POLICY write_change ON kc_ai_document FOR UPDATE TO kc_ai_knowledge_writer
    USING (withdrawn_at IS NULL
       AND tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND corpus_id IN (SELECT g.corpus_id FROM kc_ai_corpus_grant g WHERE g.permission = 'write'))
    WITH CHECK (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND corpus_id IN (SELECT g.corpus_id FROM kc_ai_corpus_grant g WHERE g.permission = 'write'));
CREATE POLICY write ON kc_ai_chunk FOR ALL TO kc_ai_knowledge_writer
    USING (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND corpus_id IN (SELECT g.corpus_id FROM kc_ai_corpus_grant g WHERE g.permission = 'write'))
    WITH CHECK (tenant_id = (SELECT NULLIF(current_setting('app.tenant_id', true), ''))
       AND corpus_id IN (SELECT g.corpus_id FROM kc_ai_corpus_grant g WHERE g.permission = 'write'));
