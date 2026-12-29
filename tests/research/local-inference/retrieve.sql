-- Run only in a fresh PostgreSQL 17 test database with pgvector 1.0.0.
BEGIN;
SELECT extversion FROM pg_extension WHERE extname='vector' AND current_setting('server_version_num')::int / 10000 = 17;
SET LOCAL statement_timeout = '2s';
\ir fixture.sql
SET LOCAL ROLE k1_reader;
SELECT count(*) AS unset_hits FROM k1_docs;
SET LOCAL k1.tenant = 'tenant-a';
SET LOCAL k1.actor = 'actor-a';
SELECT count(*) AS foreign_hits FROM k1_docs WHERE tenant='tenant-b';
PREPARE nearest(text,text,text,text,vector,int) AS WITH candidates AS MATERIALIZED (SELECT d.chunk,d.revision,d.embedding FROM k1_docs d JOIN k1_grants g USING(tenant,corpus) WHERE d.tenant=$1 AND d.corpus=$2 AND g.actor=$3 AND g.allowed AND NOT d.deleted AND d.space=$4 LIMIT ($6+1)) SELECT chunk AS winner FROM candidates WHERE (SELECT count(*) FROM candidates) <= $6 ORDER BY embedding <-> $5,chunk LIMIT 1;
EXECUTE nearest('tenant-a','books','actor-a','fixture-v1','[1,0]',1);
SELECT 'after-incomplete';
EXECUTE nearest('tenant-a','books','actor-a','fixture-v1','[1,0]',2);
PREPARE materialize(text,text,text,text,int,int) AS SELECT d.body AS evidence FROM k1_docs d JOIN k1_grants g USING(tenant,corpus) WHERE d.tenant=$1 AND d.corpus=$2 AND g.actor=$3 AND g.allowed AND NOT d.deleted AND d.space=$4 AND d.chunk=$5 AND d.revision=$6;
EXECUTE materialize('tenant-a','books','actor-a','fixture-v1',1,2);
SELECT 'after-stale';
EXECUTE materialize('tenant-a','books','actor-a','fixture-v1',1,1);
SELECT 'after-read';
-- Same tenant, different authenticated actor. Even a supplied actor-a
-- predicate must not recover actor-a's grant through either query.
SET LOCAL k1.actor = 'actor-b';
EXECUTE nearest('tenant-a','books','actor-a','fixture-v1','[1,0]',2);
EXECUTE materialize('tenant-a','books','actor-a','fixture-v1',1,1);
SELECT 'after-actor-switch';
SET LOCAL k1.actor = 'actor-a';
EXECUTE materialize('tenant-a','books','actor-a','fixture-v1',1,1);
SELECT 'after-actor-restore';
RESET ROLE;
UPDATE k1_grants SET allowed=false WHERE tenant='tenant-a' AND corpus='books' AND actor='actor-a';
SET LOCAL ROLE k1_reader;
EXECUTE materialize('tenant-a','books','actor-a','fixture-v1',1,1);
RESET ROLE;
SELECT 'after-revocation';
UPDATE k1_grants SET allowed=true WHERE tenant='tenant-a' AND corpus='books' AND actor='actor-a';
UPDATE k1_docs SET deleted=true WHERE tenant='tenant-a' AND corpus='books' AND chunk=1;
SET LOCAL ROLE k1_reader;
EXECUTE materialize('tenant-a','books','actor-a','fixture-v1',1,1);
SELECT 'after-tombstone';
ROLLBACK;
