# Feature, path template and actor on usage rows — Http Log Bundle

**Package:** `nowo-tech/http-log-bundle`  
**Namespace:** `Nowo\HttpLogBundle`  
**Config alias:** `nowo_http_log.row_keys`, `nowo_http_log.outbound.actor`, `nowo_http_log.channels.<name>.actor`  
**Status:** Implemented (1.30.0; FR-ROWK-007 and FR-ROWK-008 in 1.31.0)  
**Origin:** symfony-beacon spec 223 block E, item HL-2; owner decision 2026-12-19: the actor is the real user id, opt-in
per channel, covered by erasure, export and retention

## Overview

A host groups its outbound calls and API requests by the feature that made them, by its own path template, and by the
user they were made for. Three optional, nullable keys on the usage rows carry them. Nothing is mapped or stored until
the host opts in; the actor (personal data) needs a second opt-in per channel.

## User scenarios (`US-*`)

### US-01 — Usage per feature (Priority: P1)

As a host operator, I see which feature of my application makes which calls.

**Acceptance:** With `row_keys.columns: true`, an outbound call made with `extra.nowo_http_log.feature`, or inside
`HttpLogRowKeysContextInterface::runWithRowKeys()`, or during a named-channel request whose resolver returned a feature,
stores it in `feature`; the admin list filters on it exactly; `CallQuery::withFeatures()` reads it inside the tenant
scope.

### US-02 — The host's own path template (Priority: P2)

As a host operator, I see the path template my application knows (`/api/v1/boards/{id}`), never a raw path.

**Acceptance:** `path_template` holds only a value that passes the template rule (words and `{name}` placeholders);
ids, UUIDs, hashes, e-mail addresses, encoded characters and query strings are dropped, never truncated.

### US-03 — Usage per user, with GDPR rights (Priority: P1)

As a host operator, I see the calls made for one user, and that user's erasure and export requests cover them.

**Acceptance:** With `outbound.actor: true` / `channels.<name>.actor: true` (default `false`; either without the
columns fails the build), per-call rows store the actor; `HttpLogPersonalDataSubject::fromActor()` erases (exact,
batched, LY-L2 skip list) and exports its rows (no client IP); the UserKit bridge's default resolver adds the user's
`getId()` while the columns are mapped; the actor must be unique across tenants;
retention purges them like every row. Count-only rollup events never carry the actor.

## Functional requirements (`FR-*`)

| ID | Requirement |
| --- | --- |
| FR-ROWK-001 | `row_keys.columns` (default `false`, literal boolean): `Doctrine\RowKeysColumnsListener` maps nullable `feature` (`VARCHAR(64)`), `path_template` (`VARCHAR(255)`), `actor` (`VARCHAR(64)`) and the indexes `idx_http_log_feature` / `idx_http_log_actor` (`… , created_at`), only while a usage channel is enabled; exact-match collation on MySQL / MariaDB. Every reader / writer checks `hasField`. |
| FR-ROWK-002 | `UsageFieldGuard::feature()`, `pathTemplate()`, `actor()` define the rules (credential shapes rejected, ZND-L3); invalid values become `NULL` (never truncated); `UsageCapture::fromArray()` re-validates the Messenger payload. |
| FR-ROWK-003 | Sources: `extra.nowo_http_log.{feature,path_template,actor}` per call (removed before the inner client), `HttpLogRowKeysContextInterface::runWithRowKeys()` per scope (frame copied from the current one, popped in `finally`, emptied by `kernel.reset`), `HttpLogRequestContext::$feature/$pathTemplate/$actor` per named-channel request (checked by the credential guard; feature and actor propagate to the request's outbound calls). Per-call keys win key by key. |
| FR-ROWK-004 | The actor is written only with the channel's opt-in, only on per-call rows. |
| FR-ROWK-005 | GDPR: `HttpLogPersonalDataSubject::TYPE_ACTOR`, `HttpLogActorEraserInterface` (default eraser), `HttpLogPersonalDataErasure` (a host eraser without the port fails with `LogicException`), `ActorEraserPass` (before the removing passes: a host eraser or decorator without the port fails the build while the columns are mapped), the exporter (by actor without client IP; `actor` only in an actor export), `HttpLogErasedSubjects` (actors), `UserIdentifierSubjectResolver` (`getId()` while the columns are mapped). |
| FR-ROWK-007 | 1.31 (ZND-I2): `HttpLogContext::run()` for a tenant other than the enclosing frame's (non-null) tenant keeps `feature` / `path_template` and drops the actor; the host re-scopes it with `runWithRowKeys()`. |
| FR-ROWK-008 | 1.31: `messenger.propagate_row_keys` (default `false`, literal boolean, needs the columns): `HttpLogContextMiddleware` adds one `HttpLogRowKeysStamp` with the first `HttpLogContextStamp` (feature, path template, actor only with `outbound.actor`), re-validates it on handle and puts the keys on the handler's frame (actor again only with `outbound.actor`); off, a stamp is ignored. |
| FR-ROWK-006 | Admin: exact `feature` / `actor` filters (form option `row_keys`), the three keys on the entry page, export columns `feature`, `pathTemplate`, `actor` appended last. Read API: `UsageCall` fields, `CallQuery::withFeatures()` / `withActor()` (`LogicException` while unmapped). |

## Non-goals

- Keys on web or mailer rows, or in the daily rollup.
- Propagating the keys through a Messenger transport by default (opt-in since 1.31, FR-ROWK-008).

## Success criteria

| ID | Criterion |
| --- | --- |
| SC-01 | Unit tests: `HttpLogRowKeysTest`, `OutboundRowKeysTest`, `InboundRowKeysTest`, `ActorSubjectTest`, `RowKeysExtensionTest`, `MessengerRowKeysTest`, capture / buffer tests; injection-ish input (CR/LF, NUL, over-long values, query strings, e-mail addresses, credential-equal values); 100 % line coverage |
| SC-02 | Integration: `RowKeysColumnsTest` (mapping, writes, filters, tenant scope, erasure, export, purge), documented DDL leaves no schema diff on SQLite / MySQL / MariaDB / PostgreSQL (`UsageSchemaTest`), exact collation (`ExactCollationTest`), admin pages and export |
| SC-03 | No change for a host with `row_keys.columns: false` (existing suites unchanged) |
