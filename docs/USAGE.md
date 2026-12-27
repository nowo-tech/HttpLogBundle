# Usage

How to capture HTTP traffic, use the admin UI, export, purge, and exclude routes.

## Table of contents

- [Automatic capture](#automatic-capture)
- [Body storage policy](#body-storage-policy)
- [Redaction](#redaction)
- [Admin UI](#admin-ui)
  - [Header actions and filter actions (1.25, opt-in)](#header-actions-and-filter-actions-125-opt-in)
- [Twig template overrides](#twig-template-overrides)
- [Customising the admin pages](#customising-the-admin-pages)
  - [Example: Symfony Beacon](#example-symfony-beacon)
- [Translation overrides](#translation-overrides)
- [Export](#export)
  - [Export storage](#export-storage)
- [Purge and retention](#purge-and-retention)
- [Personal-data erasure (GDPR)](#personal-data-erasure-gdpr)
  - [GDPR erasure and export](#gdpr-erasure-and-export)
  - [UserKit bridge](#userkit-bridge)
- [Outbound and mailer usage](#outbound-and-mailer-usage)
  - [Outbound HttpClient calls](#outbound-httpclient-calls)
  - [Outbound error code](#outbound-error-code)
  - [Mails](#mails)
  - [Tenant and project context](#tenant-and-project-context)
  - [Feature, path template and actor (1.30)](#feature-path-template-and-actor-130)
- [Named inbound channels](#named-inbound-channels)
  - [Credential and tenant resolver](#credential-and-tenant-resolver)
- [Daily rollup and read API](#daily-rollup-and-read-api)
  - [Usage by feature (1.32)](#usage-by-feature-132)
  - [Backfill](#backfill)
- [Standard Symfony host](#standard-symfony-host)
- [DDD / hexagonal host](#ddd--hexagonal-host)
  - [Keeping the log table off your domain manager (1.24)](#keeping-the-log-table-off-your-domain-manager-124)
  - [Keeping your domain free of the bundle](#keeping-your-domain-free-of-the-bundle)
  - [Entry-recorded event](#entry-recorded-event)
  - [Known limitations](#known-limitations)
- [Usage erasure (credentials, tenants)](#usage-erasure-credentials-tenants)
- [Ignoring routes and paths](#ignoring-routes-and-paths)
- [CLI commands](#cli-commands)
- [Async processing](#async-processing)
- [FrankenPHP worker mode](#frankenphp-worker-mode)

## Automatic capture

Once installed and enabled, the bundle registers `HttpLogSubscriber` on:

- `kernel.request` — records start time and a bundle-generated request id (random hex, the row's dedupe key; a client `X-Request-Id` is never used for it and stays only in the captured request headers).
- `kernel.terminate` — builds the log entry and persists (sync or async).

Each stored row includes method, path, route name, status code, duration (ms), client IP, user identifier, headers, and optional bodies.

Disable globally:

```yaml
nowo_http_log:
    enabled: false
```

Restrict to specific environments:

```yaml
nowo_http_log:
    environments: [prod, staging]
```

Sample traffic:

```yaml
nowo_http_log:
    sampling_rate: 0.25
```

## Body storage policy

Request bodies are **off by default**. Enable explicitly:

```yaml
nowo_http_log:
    capture:
        request_body: true
        max_body_bytes: 32768
```

Response bodies are stored per content type:

```yaml
nowo_http_log:
    capture:
        response_body_by_type:
            json: true
            html: false
            binary: false
```

Classification uses the `Content-Type` header and body sniffing for SOAP, JSON, HTML, and XML when the header is missing.

## Redaction

Sensitive data is redacted before storage. Customize lists in [CONFIGURATION.md](CONFIGURATION.md#redaction).

Example — redact `Authorization` and JSON `*.secret`:

```yaml
nowo_http_log:
    redaction:
        headers:
            - Authorization
        json_paths:
            - '*.secret'
```

Redacted values appear as `[REDACTED]`.

## Admin UI

Default URL: **`/admin/http-log`** (configurable via `web_ui.path_prefix`).

Features:

- Paginated list with filters (method, status, route, date range, free text) — UiKit list scaffold
- The list reads only the columns it shows (never headers, bodies or the query string) and pages by keyset in
  `(created_at, id)` order: the page links carry `?cursor=` (the position of the page they were rendered on) next to
  `?page=`, so the next and previous pages seek through the `created_at` index and stay stable while new entries
  arrive. A `?page=` link without a cursor still opens that page (by offset). When many entries arrived while you
  paged, the count can announce more pages than remain after your position; those last pages are read by offset and
  may repeat rows already shown (no row is skipped): go back to page 1 for the newest entries. At most 10 000 matching entries are
  paginated and counted ("10000+": narrow the filters). Filters on status, client IP, route, channel, tenant, project
  and date use indexes that end with `created_at`; the text filters `q` / `path` / `routeName` match anywhere by default
  and the start of the value through indexes with `web_ui.filter_match: prefix` (`q` checks three columns at once:
  prefer `path` or `routeName` on a large log)
  ([CONFIGURATION](CONFIGURATION.md#web_ui), [UPGRADING 1.17](UPGRADING.md#to-1170)).
- Detail view with headers and bodies — UiKit show scaffold
- Export and purge actions (subject to access checker; hidden from users who may not use them); purge and delete
  confirm in the UiKit dialog

| List | Entry |
| --- | --- |
| ![HTTP log list](images/demo/admin-list.webp) | ![HTTP log entry](images/demo/admin-show.webp) |

More: [delete confirm](images/demo/admin-delete-confirm.webp).

Access requires Symfony Security unless `security.allow_unauthenticated: true`. Default roles: `ROLE_ADMIN` (REQ-UI-002).

Custom access logic — implement `HttpLogAccessCheckerInterface` and set:

```yaml
nowo_http_log:
    security:
        access_checker: App\Security\MyHttpLogAccessChecker
```

### Header actions and filter actions (1.25, opt-in)

```yaml
nowo_http_log:
    web_ui:
        header_actions: split        # toolbar (default) | split
        filter_actions: filter_bar   # scaffold (default) | filter_bar
```

- `split`: UiKit split header (needs UiKit >= 2.21): Export and *Purge old entries* go in the square more menu, Purge last, with its confirmation dialog.
- The header actions are always `page.header.actions` (`View\Action`, Purge last, with its confirmation). With the UiKit compact header and `compact_actions: bar` the host takes them into its top bar and the page header leaves them out; the bundle renders no menu of its own.
- `filter_bar`: the filters render as a UiKit filter bar and Filter + Clear come from `_filter_actions` (Clear is always shown). A host `web_ui.templates.filter` partial is not used in this mode.

The method, body type and channel selects show a named empty option (*Any method*, *Any body type*, *Any channel*) and every field keeps its label.

## Twig template overrides

Since **1.8** the admin pages follow the UiKit 2.1 page contract (REQ-UI-003): `admin/index.html.twig` extends the
UiKit **list** scaffold and `admin/show.html.twig` the **show** scaffold. Header, breadcrumbs, flashes, filter row,
table frame, row actions, confirm dialogs, pagination and empty state come from UiKit; the bundle templates fill only
data blocks. Full list: [TEMPLATES.md](TEMPLATES.md).

Application templates under `templates/bundles/NowoHttpLogBundle/` **always win** over the bundle copy for the same
relative path (REQ-TWIG-001), and the originals stay reachable as `@!NowoHttpLogBundle/…`. **Freeze rule:** once you
copy a template into your app, that path is frozen — vendor updates to the same file will not apply until you delete
or merge your override. Prefer, in this order:

1. **Theme** — `nowo_ui_kit.theme` (once for every bundle) or `nowo_ui_kit.theme.bundles.NowoHttpLogBundle`
   (classes, attributes, partials, tokens for this bundle only). See UiKit `docs/THEME_SLOTS.md`.
2. **Layout** — `nowo_ui_kit.layouts.admin` (every bundle) or `nowo_http_log.web_ui.layout_template` (this bundle).
3. **Thin page override** — `web_ui.templates.index|show` pointing at a template that extends
   `@!NowoHttpLogBundle/admin/<page>.html.twig` and overrides one data block.
4. **Scaffold override** — `templates/bundles/NowoUiKitBundle/page/list.html.twig` re-skins every bundle list.

| Subpath | Purpose |
| --- | --- |
| `admin/index.html.twig` | Log list (`page/list`, data block `nowo_ui_list_row`) |
| `admin/show.html.twig` | Entry detail (`page/show`, payload blocks `nowo_http_log_section_*` in `nowo_ui_show_after`) |
| `admin/_filter.html.twig` | **Deprecated** (removed in 2.0): BC partial for `web_ui.templates.filter` overrides |

Export, purge and delete are `FormView`-backed UiKit actions: they post the flat `_token` field with the CSRF token
ids `http_log_export`, `http_log_purge` and `http_log_delete`; export also posts `format` and the active criteria as
hidden fields (UiKit 2.1 prints them on every render, also through a host `page_header` override). Every admin form
(filter and the three actions) is a FormKit Type bound to the `http_log` profile (REQ-TWIG-005 rule 11, see
[CONFIGURATION](CONFIGURATION.md#form-profile-formkit)).

## Customising the admin pages

**Row cells.** Override `nowo_ui_list_row` (context: `row` = `HttpLogEntry`, `row_key`, `loop`, `page`). Cells use
`nowo_ui_class('table_cell', page.bundle)` and keep `data-label` (card mode of responsive lists):

```twig
{# templates/admin/http_log/index.html.twig — nowo_http_log.web_ui.templates.index #}
{% extends '@!NowoHttpLogBundle/admin/index.html.twig' %}

{% block nowo_ui_list_after %}
    <p class="{{ nowo_ui_class('muted', page.bundle) }}">{{ 'admin.index.total'|trans({'%count%': page.pagination.total}, 'NowoHttpLogBundle') }}</p>
{% endblock %}
```

**Payload sections.** `admin/show.html.twig` renders query parameters, headers and bodies as cards in
`nowo_ui_show_after`, one block each: `nowo_http_log_section_query_params`, `_request_headers`, `_response_headers`,
`_request_body`, `_response_body` (context: `entry`, `page`). Override one with an empty block to hide it. The `<pre>`
blocks use the UiKit `code_block` slot (restyle with `nowo_ui_kit.theme.bundles.NowoHttpLogBundle.classes.code_block`
or the `--nowo-ui-code-*` tokens) and keep the class `nowo-http-log-code`.

**Filter row.** Field widths come from `ListPage::filterFields`; restyle through the `filters`, `filters_field` and
`filters_actions` slots, or override the `nowo_ui_list_filters` block in a page override. The 1.x hooks still work
until 2.0: `web_ui.templates.filter` is bridged to the bundle theme partial `list_filters`, and its template may extend
`@!NowoHttpLogBundle/admin/_filter.html.twig` and override `nowo_http_log_filter_panel` (whole region, `filterForm` =
`page.filters`) or `nowo_http_log_filter_fields` / `nowo_http_log_filter_actions` (form with the UiKit filter slots;
remaining fields render through `form_end`).

**Pagination.** The UiKit pagination keeps the filters (`http_log_filter[...]`) and sort of the current query across
pages. `web_ui.templates.pagination` (deprecated) is bridged to the bundle theme partial `pagination` and receives the
UiKit input (`pagination` = `{page, per_page, total, total_pages, …}`, `pagination_model`, `item_count`, `route`,
`route_params`, `query`); the 1.x extras `pages`, `page_size`, `nav_label`, `nav_trans_domain` and `framework` are no
longer passed.

### Example: Symfony Beacon

With 1.8 Beacon deletes its HttpLog page forks and the chrome block of `nowo_http_log.yaml`: its UiKit layout bridge
(`nowo_ui_kit.layouts.admin`) and theme (`nowo_ui_kit.theme`, Tailwind classes per slot) already style every
scaffold. Keys it no longer needs: `ui_kit_stylesheet`, `header_actions_in_layout` (header actions are in the page
header), `confirm_attributes` (UiKit confirm dialog), `ui_kit_row_actions`, `css_classes`, `attributes` (use
`theme.bundles.NowoHttpLogBundle` for the few HttpLog-only differences, e.g. `classes.table`), `templates.pagination`
(its `kit/_pagination.html.twig` becomes `theme.partials.pagination` for every bundle). Its product filter partial can
stay as `theme.bundles.NowoHttpLogBundle.partials.list_filters` (or `web_ui.templates.filter` until 2.0).

## Translation overrides

Symfony loads application catalogues **before** bundle fallbacks (REQ-I18N-001).

- **Domain:** `NowoHttpLogBundle` (use this in PHP `->trans(..., domain: 'NowoHttpLogBundle')` and Twig `|trans({}, 'NowoHttpLogBundle')`).
- **Override path:** `translations/NowoHttpLogBundle.<locale>.yaml` in your app (e.g. `translations/NowoHttpLogBundle.en.yaml`).
- **Behaviour:** keys defined in the app file replace bundle strings; missing keys fall back to the bundle catalogue.

**Shipped locales:** `en`, `es`, `fr`, `de`, `it`, `nl`, `pt`.

Example — customise the admin title in English:

```yaml
# translations/NowoHttpLogBundle.en.yaml
admin.title: Request audit log
```

## Export

**Admin UI:** use the export button on the filtered list (CSV or JSON). Up to `export.max_sync_rows` rows the file is downloaded at once; larger exports are queued on Messenger, written to `export.directory` and offered as **Download … export** buttons in the list header (users allowed to export only) until `export.ttl_hours` expires.

**CLI:**

```bash
php bin/console nowo:http-log:export --format=csv --output=/tmp/http-log.csv
php bin/console nowo:http-log:export --format=json
```

Large exports can be dispatched asynchronously via `ExportHttpLogMessage` when Messenger is configured.

### Export storage

Background exports are written by a Messenger worker and downloaded from a web process. With one host and one disk the default store (`ExportFileStore`, a private directory) is enough. With several web pods, or a worker on another host or container without a shared volume, the download fails because the file is not there: give the bundle a store both sides reach.

`Nowo\HttpLogBundle\Export\ExportStoreInterface` is the port (no framework types). Implement it on any object store (an S3-compatible bucket through your storage service, Flysystem, a database blob table) and select it with `export.store: <service id>` or by aliasing the interface in your own services. The bundle keeps no adapter for a particular storage product; your adapter is a thin class over your storage service.

| Method | Contract |
|---|---|
| `reserve(ExportFormat, ?array $channels)` | A new name `<32 hex>.<csv\|json>` (`ExportStoreInterface::NAME_PATTERN`); records the channels the export is restricted to. |
| `write(string $name, callable $writer)` | Gives the writer a writable stream and publishes what it wrote (for a bucket: write to a temporary stream, then upload from it). Returns the writer's row count. When the writer throws, publish nothing and rethrow. |
| `openRead(string $name, ?array $viewerChannels)` | A readable stream, or `null` when the name is invalid, not finished, expired, deleted, restricted to channels the viewer lacks, or the object is missing. The controller streams it; never load it whole. |
| `size()` | The size in bytes, or `null` in the same cases (so it also answers "does it exist"). |
| `ready(int $limit, ?array $viewerChannels)` | Finished, not expired exports the viewer may see, newest first (`name`, `format`, `size`, `createdAt`). |
| `delete(string $name)` / `deleteAll()` | Remove one export / every export, with their metadata. `deleteAll()` runs after a GDPR erasure of entries. |
| `purgeExpired()` | Remove exports older than `export.ttl_hours`; a store whose backend expires objects itself (a lifecycle rule) may return `0`. It runs after every export job and when the admin list opens, so keep it cheap or let the backend do it. |

Rules every implementation keeps: exports hold request logs, so the object must be private (no public URL, server-side encryption where your storage offers it) and reachable only through the controller; reject any name that does not match the pattern (never build a key from other input); an export without channels is unrestricted and hidden from a viewer limited to some channels; keep no state on the service between calls (FrankenPHP worker mode). The download sends at most `size()` bytes of the stream you return and flushes after each chunk; with `size()` null it sends no `Content-Length` and reads to the end, so report the real size and keep `size()` and `openRead()` consistent. `deleteAll()` treats an already-missing object as deleted and throws when an object is still there after the attempt. Names are matched with an end-anchored pattern (`NAME_PATTERN`, `D` modifier); use it as is. Downloads still go through the admin access check (`canExport`) and the channel check; the response is streamed with `Cache-Control: private, no-store`. CSV formula neutralisation happens when the rows are written, before the store sees the bytes, so it applies to every store. The tenant, if your storage is segregated by tenant, is the store's own concern: resolve it in the adapter from your request or Messenger context (see `messenger.propagate_tenant`).

## Purge and retention

**Retention** (`retention.days`) defines how old entries may be when purging. `null` keeps all rows until manual purge.

**CLI:**

```bash
php bin/console nowo:http-log:purge
php bin/console nowo:http-log:purge --dry-run
```

**Admin UI:** purge action on the index page (requires purge permission from access checker).

Async purge uses `PurgeHttpLogMessage`.

With outbound or mailer capture enabled, the retention runs **per scope**: `web` rows (no channel) by
`retention.days`, `outbound` and `mailer` rows by their own `retention_days`, one output line per scope:

```bash
php bin/console nowo:http-log:purge                       # every scope, its own retention
php bin/console nowo:http-log:purge --channel=outbound    # one scope (repeatable)
php bin/console nowo:http-log:purge --channel=web --days=7
php bin/console nowo:http-log:purge --days=7              # 1.14 meaning: every row of every channel
```

Named channels are scopes too (`--channel=api`, their `retention_days`). With the [rollup](#daily-rollup-and-read-api)
enabled, the command (and `PurgeHttpLogMessage` without arguments) also purges the `rollup` buckets older than
`rollup.retention_months` calendar months (13 keeps the same month last year) and the `ledger` older than
`rollup.dedupe_days`; `--channel=rollup --days=90` keeps the last 90 days of buckets (never fewer than the current
month). A bare `--days` never touches
the rollup, and neither does the admin purge form.

Every purge deletes in batches of `retention.purge_batch_size` rows (default `1000`, keyset on the id), so purging
a large table does not hold one long lock or write one huge binlog event. The returned / printed count is the total
number of rows deleted.

## Personal-data erasure (GDPR)

Do not run SQL on the bundle table: its name depends on `doctrine.table_name_prefix` / `doctrine.table_prefix`. Inject
the public service `Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataEraserInterface` (since 1.14.0):

| Method | Matches |
|---|---|
| `countByUserIdentifier(string $userIdentifier): int` / `deleteByUserIdentifier(...)` | `user_identifier` (exact; `UserInterface::getUserIdentifier()` at request time) |
| `countByClientIp(string $clientIp): int` / `deleteByClientIp(...)` | `client_ip` (exact) |
| `countByActor(string $actor): int` / `deleteByActor(...)` | `actor` (exact; 1.30, `HttpLogActorEraserInterface`, 0 while the column is not mapped). See [Personal data: the actor](#personal-data-the-actor). |

Matching is **exact, byte for byte**, whatever the database collation: the SQL `=` only pre-filters (a MySQL utf8mb4
`*_ci` collation would also return `ANA`, `Ana`, `ána` for `ana`, or `ß` for `ss`) and every candidate is compared with
`===` in PHP, so erasing one user never deletes another user's entries. IP addresses are compared **as logged, without
normalisation**: pass the textual form `Request::getClientIp()` returned (`fe80::a` does not match `FE80::A` or
`fe80:0:0:0:0:0:0:a`). Deletes run in keyset batches of `retention.purge_batch_size` rows and return the number of
entries deleted; an empty value or one containing a NUL byte (PDO would cut it there) throws
`InvalidArgumentException`. Only these two identifier columns are matched: personal data a third
party sent in a body, header or query string of their own entries is not searched (redaction keeps most of it out).

```php
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataEraserInterface;

final class RequestLogsEraser
{
    public function __construct(private HttpLogPersonalDataEraserInterface $httpLog) {}

    public function erase(string $userIdentifier): int
    {
        return $this->httpLog->deleteByUserIdentifier($userIdentifier);
    }
}
```

If a host still needs SQL (reports), take the physical name from the container parameter
`%nowo_http_log.doctrine.entry_table%`.

### GDPR erasure and export

Since Unreleased the bundle ships one erasure port and one export port per subject, on top of the count / delete
methods above (unchanged; the new erasure port delegates to them, so matching and batching are identical). All of them
are public services, plain PHP (no Doctrine, Symfony or HTTP types in their signatures) and covered by SemVer.

| Type | Role |
|---|---|
| `Privacy\HttpLogPersonalDataSubject` | Whose entries: `fromUserIdentifier(string)` (`user_identifier`, max 255) or `fromClientIp(string)` (`client_ip`, max 45) or, 1.30, `fromActor(int\|string)` (`actor`, max 64). Value kept exactly as given: no trimming, no case folding, no IP normalisation. Empty, NUL byte or too long throws `InvalidArgumentException`. |
| `Privacy\HttpLogPersonalDataErasureInterface` | `erase(HttpLogPersonalDataSubject): HttpLogErasureResult`. |
| `Privacy\HttpLogErasureResult` | `entries` deleted; `toArray()` (`['entries' => n]`), `total()`. |
| `Privacy\HttpLogPersonalDataErasedEvent` | `subjectType`, `subjectValue`, `counts` (no entities). |
| `Privacy\HttpLogPersonalDataExporterInterface` | `export(HttpLogPersonalDataSubject): array` and `clientIpWindows(string $userIdentifier): list<HttpLogClientIpWindow>`. |
| `Privacy\HttpLogPersonalDataSubjectResolverInterface` | SPI of the UserKit bridge (see below). |

```php
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataErasureInterface;
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataExporterInterface;
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataSubject;

$subject = HttpLogPersonalDataSubject::fromUserIdentifier($user->getUserIdentifier());
$data    = $exporter->export($subject);         // GDPR art. 15 / 20
$result  = $erasure->erase($subject);           // GDPR art. 17
$result->entries;                               // rows deleted; 0 on a second run
```

**Erasure semantics.**

- Idempotent: a second run deletes nothing and returns zero counts.
- Exact matching: the SQL `=` only pre-filters; every candidate is re-checked with `===` and deleted by primary key in
  keyset batches of `retention.purge_batch_size`. On a MySQL `*_ci` collation `UserA` and `josé` are never erased for
  `usera` / `jose` (tested on MySQL 8.4 and PostgreSQL 17 in CI).
- Transactions: with no transaction open on the connection of the bundle's entity manager, `erase()` opens one, commits
  it and only then dispatches `HttpLogPersonalDataErasedEvent`; a failure rolls back and dispatches nothing. Inside
  your own open transaction (UserKit runs every eraser in one) the deletes join it and **no event is dispatched**: the
  returned result is the outcome. The event is never dispatched before a commit. The host's entity manager is never
  flushed.
- What is erased: every entry (inbound, named channels, outbound, mailer rows) whose `user_identifier` (or `client_ip`)
  is the subject's. Daily rollup buckets hold neither value and keep their counters. Personal data a third party sent
  in the body, headers or query string of their own entries is not searched.
- A client IP may be shared (NAT, offices, carrier-grade NAT): erasing or exporting by IP reaches every person behind
  it. The UserKit bridge never erases by IP.
- Captures written later in the same request are dropped: the erasing request itself is recorded at `kernel.terminate`
  and outbound / mailer captures wait in a buffer until then, i.e. after the erasure. Every erased user identifier and
  client IP goes into a request-scoped skip list (`HttpLogErasedSubjects`, internal), and a capture of the same
  request, command or message with one of those values is not written (a named-channel request keeps only its anonymous
  rollup count). After a self-service erasure through the UserKit bridge (`ErasureRequest::isSelfService()`) the
  current request is dropped as well, even when an earlier eraser already anonymised the identifier the recorder would
  log. The list is cleared at the next main request and after each boundary (`kernel.terminate`, `console.terminate`, a
  worker message), and on `kernel.reset`, so it never reaches the next request of a kept-alive worker. Captures already
  dispatched to an async transport before the erasure are written by the consumer (rerun the erasure, or let retention
  purge them).
- Separate entity manager: with `entity_manager` pointing at an entity manager on another connection than UserKit's,
  `erase()` commits its own transaction; if a later UserKit eraser fails and UserKit rolls back, the HTTP log part stays
  erased. Re-running the erasure is safe (idempotent).

**Export shape** (JSON-serialisable; ATOM dates):

```php
[
    'subject'           => ['type' => 'user_identifier', 'value' => 'ana'],
    'total'             => 1234,      // every matching entry
    'limit'             => 1000,      // personal_data.export_limit
    'truncated'         => true,      // entries were left out (newest first are kept)
    'client_ip_windows' => [['client_ip' => '203.0.113.7', 'first_seen_at' => '…', 'last_seen_at' => '…']],
    'entries'           => [[
        'created_at' => '2026-03-01T12:00:00+00:00', 'method' => 'GET', 'scheme' => 'https', 'host' => 'app.example.com',
        'path' => '/account', 'route_name' => 'account', 'status_code' => 200, 'duration_ms' => 12.5,
        'client_ip' => '203.0.113.7', 'channel' => 'web',  // channel: null without the usage columns
    ]],
]
```

Only request metadata is exported: never query parameters, headers, bodies, credential ids, tenant keys or other
users' entries. `client_ip_windows` covers every matching entry (not only the exported ones): other bundles
(CookieConsent) use `clientIpWindows()` to find that person's IP-keyed rows without reading this table.

### UserKit bridge

The bridge is **opt-in**: with `nowo-tech/user-kit-bundle` installed and `personal_data.enabled: true` (default `false`:
access logs are often kept on purpose, GDPR art. 17(3)), the bundle registers:

| Service | UserKit tag | Key | Priority |
|---|---|---|---|
| `Privacy\UserKit\HttpLogUserKitPersonalDataEraser` | `nowo_user_kit.personal_data.eraser` | `http_log` | `100` |
| `Privacy\UserKit\HttpLogUserKitExportProvider` | `nowo_user_kit.personal_data.export_provider` | section `http_requests` | `-50` |

The eraser runs before the host's identity erasers (priority below 100, REQ-DATA-002) and after CookieConsent's (110),
which reads this table's client IP windows first. It erases the user's **original identifier**
(`ErasureRequest::$originalIdentifier`, UserKit >= 1.12; else the current `getUserIdentifier()`), plus
`$request->context['previous_email']` when the host passes a non-empty string; each distinct subject once. The export
section holds one export document per subject.

When the identifier logged for a user differs from `getUserIdentifier()` (several historical identifiers, an id instead
of the e-mail), implement `HttpLogPersonalDataSubjectResolverInterface::subjectsFor(object $user, ?string
$originalIdentifier): list<HttpLogPersonalDataSubject>` (`$originalIdentifier` is null on export) and point
`personal_data.subject_resolver` at the service. Without UserKit, or with `personal_data.enabled: false` (the default),
nothing is registered; the ports stay available.

The section key `http_requests` and the eraser key `http_log` must be unique: UserKit's exporter throws a
`LogicException` ("Duplicate personal data export section") when two providers use the same section key, so remove
your own provider of that key before enabling the bridge (two erasers with the same key both run; the second finds
nothing).

Worker mode: the ports and adapters are stateless readonly services (a kept-alive worker test runs two users 1,000 times
in one instance with flat memory).

## Outbound and mailer usage

Opt-in (`outbound.enabled`, `mailer.enabled`): one row per outbound HttpClient call (channel `outbound`) or per mail
send attempt (channel `mailer`), next to the web rows (channel NULL). Usage rows are an **allowlist**: method, scheme,
host, a path template, provider, status, error kind, duration, response size, retries, content type, tenant,
project, Messenger message id and the mail Message-ID. Never headers, bodies, query strings, user info, addresses,
subjects or exception messages.

Rows are buffered and written after the response is sent, after a command and after each worker message, so logging
adds no query to a request and a host transaction that rolls back keeps the log of its failed call. A logging failure
logs one warning (exception class only) on the `nowo_http_log` channel and drops that capture: it never breaks the
call, the mail or the request.

With a block enabled the admin list gains channel / provider columns and filters (channel, provider, tenant, project,
credential kind), and an access checker that also implements `HttpLogChannelAccessCheckerInterface` can hide
channels:

```php
final class AppHttpLogAccessChecker implements HttpLogAccessCheckerInterface, HttpLogChannelAccessCheckerInterface
{
    // canAccessAdmin(), canExport(), canPurge() …

    public function canViewChannel(?object $user, string $channel): bool
    {
        return $channel !== 'mailer' || $this->security->isGranted('ROLE_SUPPORT');
    }
}
```

### Outbound HttpClient calls

`outbound.enabled` decorates `http_client` and every scoped client (`outbound.clients`) as the **outermost**
decorator: a call retried by `RetryableHttpClient` is one row with its `retry_count`; tracing decorators are not
affected. The decorator returns the inner client's response unchanged (same status, headers, body, chunks, exceptions;
still lazy) and never reads or buffers the body (see the [error code](#outbound-error-code) for the one bounded exception). The row is recorded once, when the response completes, fails, is
cancelled or destroyed (the body is read only for the [error code](#outbound-error-code) of a failed call of a provider that configures one):

| Column | Outbound value |
| --- | --- |
| `host` | lower-cased host (IDN as punycode), port only when not the default; never user info |
| `host` | stored as is: when the host name itself is the secret (per-endpoint request-bin style hosts), list it in `outbound.exclude_hosts` |
| `path` | path template: a provider template, else up to `path_depth` segments, each kept only when it is a version (`v2`) or a known path word (built-in REST words such as `api`, `users`, `files`, plus `outbound.path_words`), else `{uuid}`, `{id}`, `{seg}` (any other word: it may be a webhook key or a topic name) or `{x}`; the rest `/{…}`. Query string and fragment are dropped. Webhook hosts should use `path_depth: 0` |
| `status_code` / `error_kind` | final status; `timeout`, `dns`, `connect`, `tls`, `transport`, `redirect_limit`, `cancelled`, `http_4xx`, `http_5xx`, `exception` (no status for transport errors). Exception messages are never stored: they contain the full URL |
| `error_code` | the provider's machine code of a failed call, only for a provider that configures `error_code` (see below); otherwise `NULL` |
| `retry_count`, `response_bytes`, `content_type`, `duration_ms` | from the response info |
| `tenant_key`, `project_key`, `messenger_message_id` | from `HttpLogContext` at request time, or the request option below |

### Outbound error code

A status alone ("401") often hides the reason, which the provider puts in a short machine code in the response body.
A provider with `outbound.providers.<key>.error_code` keeps that code, and nothing else of the body:

```yaml
nowo_http_log:
    outbound:
        providers:
            login:
                hosts: [login.example.com]
                error_code:
                    paths: [error, error_codes]
                    prefix: ERR
```

For a response with status >= 400 and a JSON body of at most 16 KiB the values at `paths` are read in order. A string
value, or an integer (at most 5 per array, with the `prefix`), is kept when it is 1–64 characters of `A-Z a-z 0-9 _ . : -`
and does not have the shape of an identifier or a credential: a run of 10 or more digits, a run of 16 or more hex
digits, a run of 20 or more letters and digits that mixes upper case, lower case and digits, an IP address, a value
with two or more dots (host names, tokens), a UUID, or a well-known secret prefix (`eyJ`, `AIza`, the Slack `xox?-` and `xapp-` families, `AKIA` / `ASIA` followed by 16 upper-case letters or digits, and in any case `sk_`, `rk_`, `pk_live`,
`pk_test`, `whsec_`, `ghp_`, `gho_`, `ghs_`, `ghu_`, `ghr_`, `github_pat_`, `glpat-`). Any other value (a sentence, an e-mail address, an object, a boolean) is
stored as `unknown`. Values are joined by `,` (at most 8 values, 128 bytes), so
`{"error":"invalid_client","error_codes":[7000215]}` is stored as `invalid_client,ERR7000215`. `error_description`,
`message` and everything else that is not at a configured path have no way to travel in, and the body itself is never
stored. The shape filter lowers the risk, it does not prove a value is a code: point `paths` only at fields the
provider documents as machine codes, never at a field that can echo user input. A non-JSON body, a body over the cap, a status below 400, a transport error and a provider without
`error_code` give `NULL`. The code has the retention of its row (`outbound.retention_days`).

The code is read from the body the application (or Symfony's HTTP exception) consumes: a response that is cancelled
or destroyed unread has no code.

Only failed calls of a provider with `error_code` buffer their response body (at most 16 KiB, in the memory of that
call, cleared when the call is recorded); chunks are forwarded untouched, and the body the caller reads is the
bare client's.

The column exists only while a provider configures `error_code` (no migration otherwise, see
[UPGRADING](UPGRADING.md#to-1260)): `error_code`, nullable, 128 characters, indexed with `created_at`, exact
match. It is a filter and a
field in the admin list, a detail field, an export column (`errorCode`) and `CallQuery::withErrorCode()` /
`UsageCall::$errorCode` for the usage API. No change for rows without a code.

Per-request options (removed before the inner client sees the request):

```php
$client->request('GET', $url, ['extra' => ['nowo_http_log' => [
    'tenant_key'  => $organization->getUuid(),
    'project_key' => $project->getUuid(),
    'provider'    => 'clickup',   // only a configured provider
    'skip'        => true,        // no row for this call
]]]);
```

Clients built in code (not container services) are wrapped explicitly; with outbound disabled `wrap()` returns the
client unchanged, and a wrapped client is never wrapped twice:

```php
use Nowo\HttpLogBundle\HttpClient\HttpLogHttpClientWrapper;

$s3 = new S3Client($config, httpClient: $this->httpLogWrapper->wrap(HttpClient::create(), 's3'));
```

Outbound capture is suspended while the bundle itself dispatches or writes (usage rows and the web channel's own
`PersistHttpLogMessage`), so a Messenger transport or database driver that uses a decorated client cannot loop on a
write. A transport that **receives** (polls, acks) through a decorated client is not covered: list its host in
`outbound.exclude_hosts` (or `exclude_clients`), otherwise every poll becomes a row and the worker feeds itself one
message per cycle.

One `stream()` call may mix responses of several decorated clients (a scoped client and `http_client`): they are
streamed one client after the other, as the bare clients allow.

### Mails

`mailer.enabled` records one row per send attempt the Mailer transport events report (`MessageEvent`, then
`SentMessageEvent` or `FailedMessageEvent`): `method` `SEND`, `path` `/`, the transport scheme and host (never its
credentials), the provider (`mailer.providers`, else the scheme), the duration, `error_kind` (`http_4xx` / `http_5xx`
with the provider status for an `HttpTransportException`, `transport`, `exception`) and, for a sent mail, the
Message-ID without its angle brackets (`external_message_id`). Recipients, sender, subject, headers, bodies,
attachments and exception messages are never read into a row.

- A mail queued through Messenger (`SendEmailMessage`) is recorded once, when the worker sends it; with the context
  middleware on the bus it carries the tenant / project of the code that sent it and the message id.
- A failover or round-robin transport reports each attempt: one row per attempt.
- An API transport over `http_client` (Resend, Postmark…) also produces an outbound row for its HTTP call.

### Tenant and project context

Rows carry the tenant (e.g. organization UUID) and, when known, the project of the work in progress. Wrap the work
in `HttpLogContext::run()`; frames nest and are always popped:

```php
use Nowo\HttpLogBundle\Context\HttpLogContext;

$this->httpLogContext->run($organization->getUuid(), fn () => $this->sync->pull($board), $project->getUuid());
```

Add `nowo_http_log.messenger.context_middleware` to your buses ([CONFIGURATION](CONFIGURATION.md#messenger)) so a
message dispatched inside `run()` is handled inside the same tenant / project, with a stable message id stored on the
rows of its calls and mails. Tenant and project keys are opaque ids (`[A-Za-z0-9._:@-]`, at most 64 characters);
anything else is stored as NULL.

Background exports (more rows than `export.max_sync_rows`) land in one private store shared by every user allowed to
export, as in 1.14 (no per-user store). With an access checker that implements `HttpLogChannelAccessCheckerInterface`
each export remembers the channels it was built for and is listed and downloadable only by users allowed all of
them; an export made by an unrestricted user is hidden from restricted users.

### Feature, path template and actor (1.30)

Opt-in (`row_keys.columns: true`, [CONFIGURATION](CONFIGURATION.md#row_keys), migration in
[UPGRADING](UPGRADING.md#feature-path_template-and-actor-columns-opt-in)). Usage rows (outbound calls and named inbound
channels; never web or mailer rows) can carry three keys the host gives:

| Key | Column | Rule (anything else is dropped, never truncated) |
|---|---|---|
| `feature` | `feature` | A label of the host feature that made the call: `^[A-Za-z][A-Za-z0-9_.:-]{0,63}$` (`tasks.sync`, `billing:charge`). Credential shapes are rejected: a known key or JWT prefix at the start or after `-` `_` `.` `:` `/` (`eyJ`, `AIza`, the Slack `xox?-` and `xapp-` families, `AKIA`/`ASIA` + 16 upper-case letters or digits, and in any case `sk_`, `rk_`, `pk_live`, `pk_test`, `whsec_`, `ghp_`, `github_pat_`, `glpat-`…), 10+ digits, 16+ hex characters with a digit, or a run of 16+ letters and digits that looks random (4+ upper- and 4+ lower-case letters with a digit; letters only when at least two lower-case chunks are a single letter or have no vowel, or capitals in runs of 3+ add up to 5+ (8+ counts twice, so a long acronym run such as `getXMLHTTPRequestBody` is dropped); or 4+ digits among letters). Ordinary words and camelCase (`asia.sync`, `ImportBoardsFromClickUp`) pass. A label with a key-prefix chunk after a separator is dropped too (`desk_sk_items`, `export_rk_live`, `bugs_ghs_count`): pick other names. |
| `path_template` | `path_template` | The host's own template of the path: starts with `/`, at most 255 characters and 16 segments, each a word (letters, `_ . -`, at most two trailing digits: `v1`, `oauth2`) or a `{name}` placeholder. Rejected: numeric ids, UUIDs, hashes, e-mail addresses, encoded characters, query strings, fragments and segments with the credential shapes of `feature`. This is a heuristic guard, not a proof: random-looking path segments of letters only may still pass. Pass route templates, never tokens or the requested path. `path` keeps the bundle's template. |
| `actor` | `actor` | The id of the user the call was made by or for: a positive integer, or 1 to 64 of `A-Z a-z 0-9 . _ : -` (a UUID, a ULID). E-mail addresses do not fit and values starting like a known key or a JWT are rejected; other random ids are accepted, so pass the user's id, never a credential. Stored **only** on a channel with `actor: true`: see [Personal data: the actor](#personal-data-the-actor). |

Give them per call, per scope, or per named-channel request:

```php
use Nowo\HttpLogBundle\Context\HttpLogRowKeys;
use Nowo\HttpLogBundle\Context\HttpLogRowKeysContextInterface;

// one call
$client->request('GET', 'https://api.example.com/v1/boards/42', ['extra' => ['nowo_http_log' => [
    'feature'       => 'tasks.sync',
    'path_template' => '/v1/boards/{id}',
    'actor'         => $user->getId(),       // only stored with outbound.actor: true
]]]);

// every call of a unit of work (a handler, a command); nests, popped in finally, emptied by kernel.reset
$rowKeys->runWithRowKeys(new HttpLogRowKeys('tasks.sync', actor: $user->getId()), fn () => $this->sync->pull($board));
```

`HttpLogRowKeysContextInterface` is a public alias of `HttpLogContext`: a scope keeps the current tenant, project and
correlation id, and the per-call option wins over the scope key by key. `HttpLogContext::run()` keeps the scope's keys,
except that a `run()` for **another tenant** than the enclosing scope's drops the actor (1.31): cross-tenant work done
on behalf of a user is not tagged with them unless you scope the actor again inside
(`run($other, fn () => $rowKeys->runWithRowKeys(new HttpLogRowKeys(actor: $id), $fn))`). Entering a tenant from a
scope without one, or the same tenant, keeps the actor. A named channel takes the keys its
[resolver](#credential-and-tenant-resolver) returns (`new HttpLogRequestContext(..., feature: 'tasks.sync',
pathTemplate: '/api/v1/boards/{id}', actor: (string) $user->getId())`); its feature and actor also apply to the outbound
calls of the request (the request's path template does not). The resolver's values pass the same guard as the
credential id: a value equal to, containing or prefixing a credential of the request is dropped with a warning that
never holds it. A count-only rollup event never carries the actor.

Keys do not cross a Messenger transport unless you opt in: wrap the handler in `runWithRowKeys()`, or (1.31) set
`messenger.propagate_row_keys: true` ([CONFIGURATION](CONFIGURATION.md#messenger)). The context middleware then adds an
`HttpLogRowKeysStamp` with the `feature` and `path_template` in scope at the first dispatch, and the actor only while
`outbound.actor` is on, and restores them around the handler. Each value is checked again when the message is handled,
and an actor on a message is restored only while `outbound.actor` is on. With the actor on, the user id sits in your
transport (and failure transport) until the message is handled, and a message queued before that user's erasure still
writes rows with it when handled: erase again once the queue has drained, or leave `outbound.actor` (or this option)
off.
With `messenger.propagate_tenant: false` the handler runs without a tenant, so a `run($tenant)` inside it keeps the
restored actor (entering a tenant from a scope without one keeps every key): scope the actor again inside, or leave the
actor off for those messages.

Once mapped: `UsageCall::$feature` / `$pathTemplate` / `$actor`, `CallQuery::withFeatures('tasks.sync')` and
`withActor(42)` (byte-exact, inside the query's tenant scope), exact `feature` / `actor` filters in the admin list, the
three keys on the entry page and as the last export columns.

#### Personal data: the actor

The `actor` column holds a user id, i.e. **personal data** (GDPR art. 4(1)) linking a person to the calls of their
work. It is off by default and stored only by a channel that opts in (`outbound.actor`, `channels.<name>.actor`);
`channels.<name>.user: false` keeps meaning "no user identifier", and the actor stays off unless enabled too.

- **What is stored**: the id the host gives (or that its resolver returns), nothing derived from it, on per-call rows of
  the opted-in channels. Never in the rollup buckets.
- **Unique across tenants**: erasure and export match the actor value on every row, whatever the tenant. Use an id that
  names one person in the whole installation (a global row id or a UUID), never a per-tenant number, or one person's
  erasure would delete another tenant's user's rows.
- **Lawful basis**: the host is the controller. Document why it stores it (typically legitimate interest in per-user
  usage and abuse analysis, or the performance of a contract for usage billing), in its records of processing and in
  the privacy notice, and keep the channel's `retention_days` as short as that purpose allows.
- **Erasure**: `HttpLogPersonalDataSubject::fromActor($id)` with `HttpLogPersonalDataErasureInterface::erase()`, or
  `HttpLogActorEraserInterface::countByActor()` / `deleteByActor()` (public, implemented by the default eraser): exact
  match, keyset batches, the same transaction and event rules as the other subjects, and captures of the same request
  with the erased actor are dropped. With the UserKit bridge, the default subject resolver adds the user's `getId()`
  while the row-key columns are mapped (also after the `actor` options are switched off, so earlier rows stay
  erasable); a custom resolver must return `fromActor()` itself. A host eraser aliased to
  `HttpLogPersonalDataEraserInterface` (or a decorator of it) must also implement `HttpLogActorEraserInterface` while
  the row-key columns are mapped, even with every `actor` option off: the build fails otherwise.
- **Export**: `HttpLogPersonalDataExporterInterface::export(HttpLogPersonalDataSubject::fromActor($id))` returns the
  rows of that actor, each with its own `actor`, `feature` and `path_template`, and **without client IP** (`client_ip`
  is null, no `client_ip_windows`): the actor tags calls a person caused, which another person's address may have made.
  Exports by user identifier or client IP carry `feature` and `path_template` but never an `actor`, so an export by a
  shared IP does not reveal other people's ids.
- **Retention**: rows with an actor are purged by their channel's `retention_days` like every row.

## Named inbound channels

`nowo_http_log.channels` ([CONFIGURATION](CONFIGURATION.md#channels)) records requests under path prefixes or routes
as their own channel (`api`, `mcp`, `webhooks`…), with their own sampling and retention, **before** the web channel's
ignores: a host that ignores `/api` for web logging (and samples web at 25 %) still records every API error and,
with the rollup, counts every API call.

- Errors are always stored: a status >= `error_status_min` (400 by default) or an exception the kernel handled
  (`error_kind` `exception`, also for routing 404s). Successes by the channel's `sampling_rate`.
- The row stores the **route path template** (`/api/tasks/{id}`), never the raw path: a share token or an e-mail
  address in the path never reaches the table. Without a route (a 404) the path is `{unrouted}`. The map is written
  by a cache warmer to `var/cache/<env>/nowo_http_log/route_templates.php` and rebuilt in debug when a routing file
  changes; it holds the routes whose name or path template a channel selects (a route matched through a prefix its
  template does not start with, such as `/{_locale}/api/…`, needs the channel's `routes`).
- Never headers, the query string or bodies; the client IP truncated (`client_ip: truncated`, IPv4 /24, IPv6 /48);
  the server event id as `request_id` (the client's `X-Request-Id` cannot collapse or suppress rows).
- Admin list, entry page, export and purge show named channels like `outbound` / `mailer`; the channel access checker
  gets their names (`canViewChannel($user, 'api')`).

### Credential and tenant resolver

Implement `Nowo\HttpLogBundle\Inbound\HttpRequestContextResolverInterface` (autoconfigured; tag
`nowo_http_log.request_context_resolver`, `priority` orders several, the first non-null answer wins) to name the
credential and tenant of a request. It receives an `HttpRequestContext` value object, not the Symfony `Request` or
security token:

```php
use Nowo\HttpLogBundle\Inbound\HttpLogRequestContext;
use Nowo\HttpLogBundle\Inbound\HttpRequestContext;
use Nowo\HttpLogBundle\Inbound\HttpRequestContextResolverInterface;

final class ApiTokenUsageResolver implements HttpRequestContextResolverInterface
{
    public function __construct(private PersonalAccessTokens $tokens) {}

    public function resolveContext(HttpRequestContext $request, string $channel): ?HttpLogRequestContext
    {
        $tokenId = $request->tokenAttribute('credential_id'); // the row id your authenticator stored on the token
        if (!is_string($tokenId)) {
            return null;
        }
        $token = $this->tokens->find($tokenId);              // your own read model / repository

        return $token === null ? null : new HttpLogRequestContext(
            credentialKind: 'personal_token',
            credentialId: $tokenId,                           // the database id, NEVER the token or its prefix
            tenantKey: $token->organizationId(),
            projectKey: $token->projectId(),
        );
    }
}
```

`HttpRequestContext` holds scalars only: `method`, `path`, `routeName`, `routeParams` (`routeParam()`), the request
`attributes` whose name does not start with `_` (`attribute()`), the allowlisted `headers` (`header()`), and, only
when a firewall with security enabled handled the request, the guarded `userIdentifier`, the token's `roles` and its
scalar `tokenAttributes` (`tokenAttribute()`).

- **Headers are an allowlist**, `redaction.context_headers` ([CONFIGURATION](CONFIGURATION.md#redaction)): by default
  `Accept`, `Accept-Language`, `Content-Type`, `User-Agent` and `X-Request-Id`. Add your tenant header there
  (`X-Tenant`) if your resolver reads one.
- **Never given, even when listed:** `Authorization`, `Proxy-Authorization`, `Cookie`, `Referer` (it carries the
  previous page's query), `Forwarded`, `X-Original-URL`, `X-Rewrite-URL`, `PHP_AUTH_*`, every header in
  `redaction.credential_headers` / `redaction.headers`, and any header whose name contains `token`, `secret`, `key`,
  `auth`, `session`, `signature`, `passw` or `cookie` (`X-Auth-Token`, `X-Forwarded-Access-Token`…). The query string is
  never part of the context.
- **Attributes:** request, route and token attributes are copied only when their value is a scalar and their name does
  not match the same secret-name rule (`api_token`, `session_id` and `refresh_secret` are dropped).
- **Values that reach the context must be ids, never secrets.** Have your authenticator store the credential's
  **database id** under a plain name (`credential_id`) and read that; the filters are a safety net.
- **Allowlisted raw attributes (opt-in, 1.20):** name request attributes in `redaction.context_attributes`
  (default: none; exact names) to receive their raw value, **objects included**, through
  `allowlistedAttribute(string $name): mixed` (and `hasAllowlistedAttribute()`). Your explicit list wins over the
  secret-name and `_` prefix rules above: name only what your resolvers need, and keep secrets out of those values
  (your responsibility). They are kept outside the context's properties, so dumps, `var_export()`, `(array)`,
  `json_encode()` and `serialize()` never show them (a clone or unserialized copy has none), and the bundle never logs
  or persists them; they are only handed to the resolvers.

  ```yaml
  nowo_http_log:
      redaction:
          context_attributes: ['_app_api_credential']   # what your authenticator stamps on $request->attributes
  ```

  ```php
  public function resolveContext(HttpRequestContext $request, string $channel): ?HttpLogRequestContext
  {
      $credential = $request->allowlistedAttribute('_app_api_credential');
      if (!$credential instanceof ApiCredential) {
          return null;
      }

      return new HttpLogRequestContext(credentialKind: $credential->kind, credentialId: $credential->id);
  }
  ```

The 1.18 port, `HttpLogRequestContextResolverInterface::resolve(Request, ?TokenInterface, string)`, is **deprecated
since 1.19 and removed in 2.0** ([UPGRADING](UPGRADING.md#to-1211)). Resolvers that implement only it keep working
unchanged (same tag, same priority chain, same guard); the container build reports a deprecation for each. A class
that implements both interfaces is called through the new one.

- It runs at most once per request: just before the controller (then the tenant / project become the request's
  `HttpLogContext` frame, so outbound calls and mails made by the controller inherit them), or at `kernel.terminate`
  when no controller ran (a 401 from the firewall) or when running earlier could start a **lazy firewall**'s
  authentication (then outbound calls do not inherit the tenant: wrap them in `HttpLogContext::run()`).
- The user identifier, roles and token attributes (the `$token` argument of the deprecated port) are set only when a
  firewall with security enabled handled the request.
- **Guard:** a returned value that fails the opaque-key rule (`^[A-Za-z0-9._:@-]+$`, kind <= 32, others <= 64
  characters), or that equals, contains or starts (6+ characters) the request's credential (the `Authorization`
  value, and each header listed in `redaction.credential_headers`), is stored as NULL, with one warning naming the
  resolver and the field (never the value). The credential id is also dropped when it equals any other redacted
  header, query parameter or cookie value (exact match only: the client controls those, so it cannot blank its own
  tenant by sending it as `?token=`). List a custom credential header (`X-Beacon-Token`) in
  `redaction.credential_headers` and in `redaction.headers`. The same guard drops a user identifier that is the
  request's credential.
- A resolver that throws is skipped (one warning, exception class only); the request is never affected.
- A null (or empty) answer before the controller is not kept: the resolver is asked again at terminate, so a
  controller that authenticates the request itself (`security: false` surfaces) can set what the resolver reads.
- Resolve the tenant and credential **only from the authenticated credential** (never from a header or route
  parameter) and return null when authentication failed; failed-auth requests are then counted without a tenant.
  Never derive the credential id from the token (except as a one-way hash): the guard catches equality, containment
  and prefixes only. Values a client controls (redacted params, cookies, unlisted headers) are compared by equality only.

Use a separate channel for inbound webhooks (`webhooks`, credential kind `signature`, the endpoint's database id): it
keeps signature traffic out of token usage and gets its own retention.

## Daily rollup and read API

`nowo_http_log.rollup.enabled` ([CONFIGURATION](CONFIGURATION.md#rollup)) counts every call of the named channels,
outbound providers and mailer (web with `rollup.web`) in a daily table per **UTC day**, channel, provider,
credential and tenant, whether or not the call has a per-call row: unsampled successes and `per_call: false`
providers (uptime probes) are count-only events. Each event is counted **exactly once**: its row (unique
`request_id`) or its ledger entry (`event_seen`) and the bucket upsert share one transaction, so a Messenger
redelivery or a crash between commit and ack counts nothing twice. The day comes from the capture time (a message
consumed after midnight lands on its own day), whatever `date.timezone` says; an event older than the rollup cutoff is
not counted.

Host pages read it through `Nowo\HttpLogBundle\Usage\HttpLogUsageReaderInterface` (public alias). Every query has
an **explicit tenant scope**, `forTenant()` or `platform()`; a tenant query never returns another tenant's bucket or
row (keys are compared case-sensitively on every platform). Authorisation stays with the host.

```php
use Nowo\HttpLogBundle\Usage\CallQuery;
use Nowo\HttpLogBundle\Usage\HttpLogUsageReaderInterface;
use Nowo\HttpLogBundle\Usage\UsageQuery;

$days = $reader->daily(UsageQuery::forTenant($org->getUuid())
    ->withChannels('api')
    ->between(new DateTimeImmutable('-29 days'), new DateTimeImmutable())
    ->groupBy('day', 'credential_id'));                 // any of day, channel, provider, credential_kind, credential_id, tenant_key (feature: 1.32)
foreach ($days as $d) {
    $d->day; $d->calls; $d->errors; $d->status4xx; $d->p95UpperBoundMs(); $d->averageMs(); $d->lastSeenAt;
}

$lastUsed = $reader->lastUsed(UsageQuery::forTenant($org->getUuid()), 'personal_token', $tokenIds); // id => lastSeenAt, calls30d, errors30d
$page     = $reader->calls(CallQuery::forTenant($org->getUuid())->withChannels('api')->withStatusClass(4), $cursor, 50);
foreach ($reader->iterateDaily(UsageQuery::platform()->groupBy('day', 'tenant_key')) as $row) { /* CSV */ }
```

- `p95UpperBoundMs()` is the upper bound of the histogram bucket holding the 95th percentile (exact percentiles are
  not stored); beyond 10 000 ms it is the slowest call.
- `calls()` returns the allowlisted fields of the usage channels' rows only (never web rows), newest first, keyset
  paginated (`nextCursor`); its time filter compares the stored wall-clock time (PHP default time zone).
- Days are `DateTimeImmutable` in UTC; label them as UTC on your pages.

### Usage by feature (1.32)

With `rollup.feature: true` ([CONFIGURATION](CONFIGURATION.md#rollup), migration in
[UPGRADING](UPGRADING.md#rollup-feature-key-opt-in)) each bucket is also keyed by the **feature** of the call: the same
label as the `feature` row key ([above](#feature-path-template-and-actor-130)), set per call or per scope. Two features
calling one provider are then summed apart, for example a board sync and a complete import that both call ClickUp:

```php
use Nowo\HttpLogBundle\Context\HttpLogRowKeys;
use Nowo\HttpLogBundle\Context\HttpLogRowKeysContextInterface;

// the caller: every outbound call of the unit of work (the innermost scope wins, popped in finally)
$rowKeys->runWithRowKeys(new HttpLogRowKeys('clickup_import'), fn () => $this->importer->run($job));

// or one call, without depending on the bundle's classes (the option is removed before the request is sent)
$client->request('GET', $url, ['extra' => ['nowo_http_log' => ['feature' => 'clickup_import']]]);

// the report: calls, errors, bytes… per provider and feature
foreach ($reader->daily(UsageQuery::platform()->between($from, $to)->groupBy('provider', 'feature')) as $row) {
    $row->provider; $row->feature; $row->calls;          // feature null: calls made without one
}
$imports = $reader->daily(UsageQuery::forTenant($org->getUuid())->withFeatures('clickup_import')->groupBy('day'));
```

- A call without a feature keeps its bucket with an empty feature (`DailyUsage::$feature` is `null`), so totals and
  every query that neither groups nor filters by feature are unchanged. Buckets counted before the migration have no
  feature.
- `withFeatures()` takes exact labels (byte-exact on every platform) and refuses a value the guard would drop. It
  cannot select the calls without a feature: group by `feature` and read the row whose `feature` is `null`.
- `UsageQuery::GROUP_KEYS` lists `feature` whether or not the option is on; grouping or filtering by `feature` without
  `rollup.feature` throws a `LogicException` when the query runs.
- **Cardinality:** use a small, fixed set of labels from your own code. Every distinct label is one more bucket per
  day / channel / provider / credential / tenant. On a named inbound channel the feature your resolver returns also keys
  unauthenticated requests: return a constant per route, never a value taken from the request.
- The key does not need `row_keys.columns`: count-only events and unsampled calls carry their feature too. The backfill
  reads the rows' `feature` only when that column is mapped (otherwise its buckets have none).
- The feature is a label of your own code, not data from the request: never put ids, names or secrets in it (the guard
  drops credential-shaped values).

### Backfill

On a host that already logged named-channel / outbound / mailer rows, build the buckets of the past days once after
enabling the rollup:

```bash
php bin/console nowo:http-log:rollup:backfill --from=2026-10-01 --to=2026-11-08 --dry-run
php bin/console nowo:http-log:rollup:backfill            # from the rollup cutoff to yesterday
```

Only days on which a channel has **no bucket** are built (a day with live buckets is never rewritten), never today and
never before the cutoff. Counts of a sampled channel are lower bounds (its unsampled successes had no row): the
output says so. Stored times are read in the PHP default time zone they were written in.

## Standard Symfony host

Nothing to configure: install the bundle, run the migration, and the web channel captures requests. The entity is
bundle-owned (its own table, attribute mapping registered for the bundle's namespace only); it never references your
entities (the user is stored as `getUserIdentifier()`, tenant / project / credential as opaque string keys). Optional
hooks are autoconfigured services: the request-context resolver
([Credential and tenant resolver](#credential-and-tenant-resolver)), the access checkers
([Admin UI](#admin-ui)), and listeners of `HttpLogEntryRecordedEvent` ([below](#entry-recorded-event)).

## DDD / hexagonal host

The same bundle, with the domain kept free of Symfony and Doctrine types (REQ-ARCH-001). Nothing is forced: no base
class, no trait, no `resolve_target_entities`, no XML mapping to write (the bundle owns its table and never maps your
entities). Every port a host implements or calls takes scalars or bundle value objects:

| Need | Port (no framework type) | Value objects |
|---|---|---|
| Name the credential / tenant of a request | `Inbound\HttpRequestContextResolverInterface` (implement) | `HttpRequestContext` in, `HttpLogRequestContext` out |
| Tenant context for outbound calls and mails | `Context\HttpLogContextInterface` (call; public alias) | `HttpLogFrame` |
| React to recorded traffic | listen to `Event\HttpLogEntryRecordedEvent` | ids and scalars only |
| Read usage | `Usage\HttpLogUsageReaderInterface` (call) | `UsageQuery`, `CallQuery`, `DailyUsage`, `CallPage` |
| Erase / export personal data | `Privacy\HttpLogPersonalDataErasureInterface`, `HttpLogPersonalDataExporterInterface` | `HttpLogPersonalDataSubject`, `HttpLogErasureResult` |
| Erase usage of a credential or tenant | `Privacy\HttpLogUsageEraserInterface` | scalars |

### Keeping the log table off your domain manager (1.24)

By default the bundle maps `HttpLogEntry` (attributes) on the default entity manager. A host whose default manager holds
only its domain moves the table to a manager of its own ([CONFIGURATION](CONFIGURATION.md#doctrine)):

```yaml
doctrine:
    dbal:
        connections:
            default: { url: '%env(resolve:DATABASE_URL)%' }
            http_log: { url: '%env(resolve:HTTP_LOG_DATABASE_URL)%' } # or the same URL: a separate manager is enough
    orm:
        default_entity_manager: default
        entity_managers:
            default: { connection: default, mappings: { App: { type: xml, dir: '%kernel.project_dir%/config/doctrine', prefix: 'App\Domain' } } }
            http_log: { connection: http_log }

nowo_http_log:
    doctrine:
        mapping_type: xml          # the shipped src/Resources/config/doctrine/HttpLogEntry.orm.xml
        entity_manager: http_log   # mapped there only; the build fails if another manager maps it too
```

Or map it yourself (`register_mapping: false`) from the shipped XML, under any mapping name; the bundle then keeps
Doctrine `auto_mapping` from mapping it on the auto-mapped manager:

```yaml
doctrine:
    orm:
        entity_managers:
            http_log:
                connection: http_log
                mappings:
                    HttpLog: { type: xml, is_bundle: false, prefix: 'Nowo\HttpLogBundle\Entity', dir: '%kernel.project_dir%/vendor/nowo-tech/http-log-bundle/src/Resources/config/doctrine' }

nowo_http_log:
    doctrine:
        register_mapping: false
        entity_manager: http_log   # optional: checks that this manager, and only it, maps the entries
```

The bundle writes entries by DBAL on that manager's connection and never flushes, clears or resets a host manager (it
resets the manager only when it is closed and maps the bundle's entities alone). Give the dedicated manager the bundle's
entities only: none of your entities ever reach it.

### Keeping your domain free of the bundle

- **Feeding context in.** Implement `HttpRequestContextResolverInterface` in your infrastructure layer and return an
  `HttpLogRequestContext` built from ids your domain already exposes (tenant UUID, credential id). It receives an
  `HttpRequestContext`, never the `Request` or the security token. Never return secrets: values that look like the
  request credential are stored as NULL.
- **Tenant context for outbound work.** Depend on `HttpLogContextInterface` and wrap application use cases that call
  external APIs in `run($tenantKey, $fn, $projectKey)`. Keep that call in an application/infrastructure decorator,
  not in domain services:

```php
// Application port
interface TenantScope
{
    /** @template T @param callable(): T $fn @return T */
    public function run(string $tenantId, callable $fn, ?string $projectId = null): mixed;
}

// Infrastructure
final readonly class HttpLogTenantScope implements TenantScope
{
    public function __construct(private \Nowo\HttpLogBundle\Context\HttpLogContextInterface $context) {}

    public function run(string $tenantId, callable $fn, ?string $projectId = null): mixed
    {
        return $this->context->run($tenantId, $fn, $projectId);
    }
}
```

- Add the Messenger middleware (`nowo_http_log.messenger.context_middleware`) so async handlers keep the tenant.
- **Reading usage.** Depend on `HttpLogUsageReaderInterface` (`daily()`, `calls()`, `lastUsed()`) with the
  `UsageQuery` / `CallQuery` value objects; map `DailyUsage` / `CallPage` to your own view models at the edge.
- **Erasure.** Call `HttpLogPersonalDataErasureInterface` from your "forget user" use case and
  `HttpLogUsageEraserInterface` when a credential or tenant is deleted.
- **Access.** Implement `HttpLogAccessCheckerInterface` (and `HttpLogChannelAccessCheckerInterface` for
  per-channel views) on top of your own authorization policy.

### Entry-recorded event

`Nowo\HttpLogBundle\Event\HttpLogEntryRecordedEvent` is dispatched (through the PSR-14 event dispatcher) after a
row is written and committed: a web entry (`channel` `web`) or a usage row of a named inbound channel, `outbound` or
`mailer`. It carries `channel`, `requestId` (the row's `request_id`), `method`, `routeName`, `statusCode`,
`durationMs`, `recordedAt`, and for usage rows `tenantKey`, `projectKey`, `credentialKind`, `credentialId` and
`provider`. It never carries the path, query string, headers, bodies, client IP or user identifier.

```php
#[AsEventListener]
final readonly class CountApiCalls
{
    public function __construct(private ApiCallCounter $counter) {}

    public function __invoke(HttpLogEntryRecordedEvent $event): void
    {
        if ($event->channel === 'api' && $event->tenantKey !== null) {
            $this->counter->increment($event->tenantKey, $event->statusCode);
        }
    }
}
```

- Not dispatched inside a transaction your code left open (the row could still roll back), for a row that was not
  written (a redelivered message, a duplicate request id, a count-only rollup event), or when the write failed.
- With `async: true` it is dispatched by the Messenger consumer that writes the row, not in the HTTP request. If that
  bus wraps handlers in `doctrine_transaction`, the insert always runs inside the middleware's transaction, so the
  **web event is never dispatched** (the same holds for usage rows written there): listen to it only with `async: false`
  or on a bus without `doctrine_transaction`.
- A listener that throws is logged as a warning; the row stays written and the request is not affected.
- **Copies are yours to erase.** Ids a listener keeps (tenant, credential, request id) are outside the bundle's tables,
  so the erasure ports (`HttpLogPersonalDataErasureInterface`, `HttpLogUsageEraserInterface`) do not reach them: erase
  them in the same use case that calls those ports (listen to `HttpLogPersonalDataErasedEvent`), and keep only what
  your retention rules allow.
- Outbound calls a listener makes are captured like any other (a listener that calls an API for every `outbound` row
  would feed itself: filter on the channel).

### Known limitations

- The entity mapping is always registered on the default entity manager. The bundle never flushes it: entries are
  written with DBAL inserts on its connection (since 1.16.2 for inbound entries), so the host's pending changes are
  never committed by a capture.
- The access checkers still receive the security user as `?object $user` (an edge adapter, never called from a
  domain).

## Usage erasure (credentials, tenants)

`Nowo\HttpLogBundle\Privacy\HttpLogUsageEraserInterface` (public alias):

| Method | Effect |
|---|---|
| `countByCredential($kind, $id)` | per-call rows of the credential |
| `eraseCredential($kind, $id)` | deletes them; folds the credential's buckets into credential id `~erased` (same day, channel, provider, tenant), so the totals stay; returns the rows deleted |
| `eraseTenant($tenantKey)` | deletes every per-call row and bucket of the tenant; returns rows + buckets deleted |

Matching is exact (byte for byte); empty values and values with a NUL byte are rejected. Erase after the HttpLog
transport is drained (a queued message of the credential or tenant re-creates its row and bucket), and do not run it
concurrently with a backfill of the same days. `deleteByClientIp()` does not match truncated IPs (a /24 or /48 is not
the person's address). The personal-data eraser
above also covers named-channel rows (they carry the user identifier and client IP); buckets hold neither, so the
counters survive a user erasure.

## Ignoring routes and paths

Skip profiler, admin, or internal routes:

```yaml
nowo_http_log:
    ignore_routes:
        - '_wdt'
        - '_profiler'
        - 'api_health_*'
    ignore_path_prefixes:
        - '/admin/http-log'
        - '/internal'
```

Route patterns use `fnmatch` (case-insensitive). The admin UI path is ignored by default so browsing logs does not flood the table.

Kit-internal requests are skipped as well while `ignore_default_path_prefixes` is `true` (default): `/_nowo/`
(HotReloadBundle client and shared worker), `/sw.js` and `/manifest.webmanifest` (PwaBundle), and the Symfony WebProfiler
toolbar / profiler (`/_wdt/`, `/_profiler/`). They are merged with your
`ignore_path_prefixes`, so you do not need to list them; set `ignore_default_path_prefixes: false` to record them.

## CLI commands

| Command | Description |
| --- | --- |
| `nowo:http-log:export` | Export entries to CSV or JSON |
| `nowo:http-log:purge` | Delete entries older than retention (per scope with usage channels and the rollup) |
| `nowo:http-log:rollup:backfill` | Build daily rollup buckets from per-call rows for days without buckets (rollup enabled) |

Run `php bin/console list nowo:http-log` for options.

## Async processing

With `async: true` (default), capture dispatches `PersistHttpLogMessage`. Run a worker:

```bash
php bin/console messenger:consume async -vv
```

Set `async: false` to persist in the same request (after response sent, on terminate).

Configure **retries** and a **failure transport** for production async setups — see [CONFIGURATION.md](CONFIGURATION.md#messenger-retry-and-failure-transport).

## FrankenPHP worker mode

Safe under FrankenPHP worker with **no kernel reset** between requests: detach after persist, reset closed EntityManagers, firewall-gated user capture. See [FRANKENPHP-WORKER-AUDIT.md](FRANKENPHP-WORKER-AUDIT.md) and [DEMO-FRANKENPHP.md](DEMO-FRANKENPHP.md#worker-mode-without-kernel-reset).

See [INSTALLATION.md](INSTALLATION.md) and [CONFIGURATION.md](CONFIGURATION.md).
