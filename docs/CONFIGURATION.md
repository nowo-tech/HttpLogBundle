# Configuration

All options live under the root key `nowo_http_log` (alias `nowo_http_log`).

## Table of contents

- [Full YAML tree](#full-yaml-tree)
- [Top-level options](#top-level-options)
- [capture](#capture)
- [redaction](#redaction)
- [retention](#retention)
- [doctrine](#doctrine)
  - [Mapping and entity manager (1.24)](#mapping-and-entity-manager-124)
- [export](#export)
- [web_ui](#web_ui)
  - [Form profile (FormKit)](#form-profile-formkit)
  - [Deprecated 1.x chrome keys](#deprecated-1x-chrome-keys)
- [security](#security)
- [personal_data](#personal_data)
- [channels](#channels)
- [outbound](#outbound)
- [mailer](#mailer)
- [rollup](#rollup)
- [correlation](#correlation)
- [row_keys](#row_keys)
- [messenger](#messenger)
- [conflict_response](#conflict_response)
- [Messenger retry and failure transport](#messenger-retry-and-failure-transport)
- [Runtime settings (REQ-RUNTIME-004)](#runtime-settings-req-runtime-004)
  - [Served by the port (may come from the database)](#served-by-the-port-may-come-from-the-database)
  - [Every setting](#every-setting)
- [Environment-specific examples](#environment-specific-examples)

## Full YAML tree

```yaml
nowo_http_log:
    enabled: true                         # Master switch for capture subscriber
    environments: []                      # Empty = all environments; else list e.g. [dev, prod]
    async: true                           # Persist via Messenger when true
    sampling_rate: 1.0                    # 0.0–1.0 fraction of requests to log
    track_sub_requests: false             # Log sub-requests (ESI, internal forwards)
    ignore_routes:                        # fnmatch patterns on _route
        - '_wdt'
        - '_profiler'
        - 'web_profiler*'
        - 'nowo_http_log_*'
    ignore_path_prefixes:                 # Skip paths starting with these prefixes
        - '/admin/http-log'
    ignore_default_path_prefixes: true    # Also skip /_nowo/ (HotReload), /sw.js, /manifest.webmanifest (PWA), /_wdt/, /_profiler/
    ignore_unrouted: false                # true: skip requests no route matched (scanner 404s such as /wp-login.php)
    capture:
        request_headers: true
        request_body: false               # Off by default (privacy / size)
        response_headers: true
        client_ip: true
        user: true                        # Authenticated user identifier when available
        max_body_bytes: 65536             # Truncate stored bodies; 0 stores empty string
        response_body_by_type:
            html: false
            json: true
            soap: true
            xml: true
            text: false
            binary: false
            other: false
    redaction:
        headers:
            - Authorization
            - Cookie
            - Set-Cookie
            - X-Api-Key
        query_params:
            - password
            - _password
            - token
            - _token
            - _csrf_token
            - api_key
        json_paths:
            - '*.password'
            - '*._password'
            - '*.token'
            - '*._token'
            - '*._csrf_token'
            - '*.value'
        credential_headers: []
        context_headers:                  # allowlist for HttpRequestContextResolverInterface (1.19)
            - accept
            - accept-language
            - content-type
            - user-agent
            - x-request-id
        context_attributes: []            # raw request attributes for HttpRequestContextResolverInterface (1.20, opt-in)
    retention:
        days: 30                          # null = keep forever
        purge_batch_size: 1000            # Rows deleted per statement (keyset batches by id)
    doctrine:
        table_name_prefix: nowo_http_log_ # Replaces the nowo_http_log_ part of the table name (REQ-ORM-002)
        table_prefix: ''                  # Prefix for nowo_http_log_entry + index names (REQ-ORM-002)
        register_mapping: true            # 1.24: false = the host maps HttpLogEntry itself (DDD host)
        mapping_type: attribute           # 1.24: attribute | xml (shipped src/Resources/config/doctrine/HttpLogEntry.orm.xml)
        entity_manager: null              # 1.24: the manager holding the entries (null = whichever maps them)
    export:
        formats:
            - csv
            - json
        max_sync_rows: 1000               # Max rows for synchronous UI/CLI export
        directory: '%kernel.project_dir%/var/http-log/exports' # Private dir of background exports
        store: null                       # 1.29: service id of an ExportStoreInterface (null = the private directory)
        ttl_hours: 24                     # Background exports are deleted after this many hours
    web_ui:
        enabled: true
        path_prefix: /admin/http-log      # Route prefix of the admin UI; must start with /
        layout_template: null             # null = UiKit admin layout (nowo_ui_kit.layouts.admin)
        page_size: 50
        filter_match: contains            # contains (1.16, LIKE '%x%') | prefix (indexed, needs the path_prefix column)
        templates:                        # web_ui.templates.<page>
            index: '@NowoHttpLogBundle/admin/index.html.twig'
            show: '@NowoHttpLogBundle/admin/show.html.twig'
        # Deprecated since 1.8 (removed in 2.0), see "Deprecated 1.x chrome keys":
        # icon_set, css_framework, templates.filter, templates.pagination, css_classes, attributes,
        # ui_kit_stylesheet, header_actions_in_layout, confirm_attributes, ui_kit_row_actions
    security:
        access_roles:
            - ROLE_ADMIN
        access_checker: null                # Custom service id implementing HttpLogAccessCheckerInterface
        allow_unauthenticated: false      # true only for trusted internal networks
    personal_data:                        # GDPR ports and UserKit bridge, see "personal_data"
        enabled: false                    # opt-in: with nowo-tech/user-kit-bundle, register the http_log eraser / http_requests export
        export_limit: 1000                # entries exported at most per subject (newest first)
        subject_resolver: null            # service id implementing HttpLogPersonalDataSubjectResolverInterface
    channels: {}                          # Named inbound channels (api, webhooks…), matched before the web ignores, see "channels"
    outbound:                             # Outbound HttpClient capture (off by default), see "outbound"
        enabled: false
        clients: ['*']                    # http_client.client services to decorate ('*' = all)
        exclude_clients: []
        sampling_rate: 1.0                # successes kept; errors always
        retention_days: 30
        record_unmapped: true             # unmapped host -> provider "other"
        default_path_depth: 2
        path_words: []                    # extra path words kept verbatim
        exclude_hosts: []                 # never captured (transport / database hosts)
        actor: false                      # 1.30: store the actor (user id) of a call (personal data, needs row_keys.columns)
        decoration_priority: -1024        # outermost
        providers: {}
    mailer:                               # Mailer capture (off by default), see "mailer"
        enabled: false
        retention_days: 30
        providers: {}
        rollup: true
    rollup:                               # Daily usage rollup (off by default), see "rollup"
        enabled: false
        retention_months: 13              # calendar months, the current one included; null = forever
        dedupe_days: 7                    # life of the exactly-once ledger
        web: false                        # also count the web channel
        feature: false                    # 1.32: also key the buckets by feature (migration)
    correlation:                          # 1.27: correlation ids, see "correlation"
        use_provider: true                # correlation id from the host's CorrelationIdProviderInterface service, if any
        columns: false                    # correlation_id + upstream_id columns (migration)
        upstream_headers: [X-Request-Id, X-Correlation-Id, traceparent]   # trusted proxies only
    row_keys:                             # 1.30: feature / path_template / actor on usage rows, see "row_keys"
        columns: false                    # feature + path_template + actor columns (migration)
    messenger:                            # Context propagation, see "messenger"
        middleware: true                  # Registers nowo_http_log.messenger.context_middleware
        propagate_tenant: true
        propagate_row_keys: false         # 1.31: feature / path_template (and actor with outbound.actor) across the transport
    conflict_response:                    # 1.22: lock conflicts on the admin routes, see "conflict_response"
        status: null                      # 409 (default) or 503; null: transaction-doctrine's, else 409
        retry_after: null                 # seconds for CONFLICT_001; null: transaction-doctrine's, else 1
        commit_tracking: off              # off (default since 1.23) | bundle | all
```

## Top-level options

| Key | Type | Default | Description |
| --- | --- | --- | --- |
| `enabled` | bool | `true` | When `false`, the subscriber does not record entries. |
| `environments` | list | `[]` | Restrict capture to named kernel environments. Empty means all. |
| `async` | bool | `true` | Dispatch `PersistHttpLogMessage` instead of flushing inline. |
| `sampling_rate` | float | `1.0` | Random sampling; `1.0` logs every eligible request. |
| `track_sub_requests` | bool | `false` | Include sub-requests in capture. |
| `ignore_routes` | list | see YAML | Route name patterns skipped (`fnmatch`). |
| `ignore_path_prefixes` | list | `[/admin/http-log]` | Path prefixes excluded from capture (plain `str_starts_with`). `web_ui.path_prefix` is always excluded as well while the web UI is enabled. Setting this list replaces the default `[/admin/http-log]` (Symfony list semantics) but never removes the kit defaults below. |
| `ignore_default_path_prefixes` | bool | `true` | Merges the kit-internal prefixes `/_nowo/` (HotReloadBundle client / shared worker), `/sw.js` and `/manifest.webmanifest` (PwaBundle) and, since 1.9, the Symfony WebProfiler paths `/_wdt/` and `/_profiler/` into `ignore_path_prefixes` (host entries first, duplicates removed). `false` uses only your `ignore_path_prefixes`. Since 1.7.0. |
| `ignore_unrouted` | bool | `false` | When `true`, skip requests no route matched (no `_route`, e.g. scanner 404s on `/wp-login.php`, `/.env`). |

## capture

Controls **what** is stored for each request/response pair.

| Key | Default | Notes |
| --- | --- | --- |
| `request_headers` | `true` | Stored as JSON; redacted per `redaction.headers`. |
| `request_body` | `false` | Enable only when needed; subject to `max_body_bytes`. |
| `response_headers` | `true` | Same redaction as request headers. |
| `client_ip` | `true` | From Symfony Request. |
| `user` | `true` | Security user identifier when authenticated. |
| `max_body_bytes` | `65536` | Bodies longer than this are truncated. `0` stores `''`. |
| `response_body_by_type.*` | see YAML | Per `BodyContentType` enum value (`html`, `json`, …). |

Content type detection uses the `Content-Type` header and optional body sniffing (see `ContentTypeClassifier`).

## redaction

Applied **before** persistence.

| Key | Purpose |
| --- | --- |
| `headers` | Header names replaced with `[REDACTED]` (case-insensitive). |
| `query_params` | Query keys replaced with `[REDACTED]`. |
| `json_paths` | JSON object keys (exact name, case-insensitive since 1.21.1, any depth, arrays included); `*.suffix` and `suffix` are equivalent. Default includes `*.value`. Not applied to XML / SOAP bodies. Endpoints that return secrets must be excluded (`ignore_path_prefixes`) or redacted here; see [SECURITY.md](SECURITY.md#endpoints-that-return-secrets). |
| `context_headers` | Default `[accept, accept-language, content-type, user-agent, x-request-id]`. Allowlist of the headers a framework-free request-context resolver (`HttpRequestContextResolverInterface`) may read through `HttpRequestContext::header()`; add your tenant header (`X-Tenant`). `Authorization`, `Proxy-Authorization`, `Cookie`, `Referer`, `Forwarded`, `X-Original-URL`, `X-Rewrite-URL`, the `credential_headers` / `headers` entries and any name containing `token`, `secret`, `key`, `auth`, `session`, `signature`, `passw` or `cookie` are never given, even when listed. Nothing is stored from it. Since 1.19.0. |
| `context_attributes` | Default `[]`. Request attribute names (exact, case-sensitive) whose **raw** value, objects included, a framework-free request-context resolver reads through `HttpRequestContext::allowlistedAttribute()` (e.g. the credential object your authenticator stamps on the request). Your explicit list wins over the secret-name and `_` prefix rules of the scalar `attributes`: name only what your resolvers need (your responsibility). The values are never in a dump of the context, never logged and never persisted. Since 1.20.0. |
| `credential_headers` | Default `[]`. Headers that carry the request's credential besides `Authorization` (e.g. `X-Api-Key` when your API authenticates with it). The named-channel resolver guard drops a returned value that contains, or is a 6+-character prefix of, `Authorization` or these headers; other redacted values are compared with the credential id by exact equality only. List each such header in `headers` as well, so web rows redact it. Since 1.16.1. |

Bodies are redacted **in full, before** `max_body_bytes` truncation, according to their `Content-Type`:

- **JSON** (`application/json`, `*+json`, or a body starting with `{` / `[`): keys matching `json_paths` (case-insensitive). A JSON-looking body that cannot be decoded is stored as `[REDACTED-UNPARSEABLE]` instead of its raw content.
- **`application/x-www-form-urlencoded`** and **`multipart/form-data` text fields**: field names (any segment of `a[b][c]`) matching `query_params` or the leaf key of `json_paths` (case-insensitive). Multipart file parts are kept; multipart without a boundary is stored as `[REDACTED-UNPARSEABLE]`.
- Other bodies (HTML, plain text, XML, binary) are not structurally redacted.

Body redaction is skipped entirely when both `query_params` and `json_paths` are empty.

## retention

| Key | Default | Description |
| --- | --- | --- |
| `days` | `30` | Entries older than N days are eligible for purge. `null` disables automatic retention cutoff. |
| `purge_batch_size` | `1000` | Rows deleted per statement by every purge (retention / `--days`, admin UI, `PurgeHttpLogMessage`). The retention purge walks ids in keyset batches (`id > :afterId ORDER BY id LIMIT n`, then `DELETE … WHERE id IN (…)`) until a short batch, so a large log is never deleted in one table-locking, binlog-filling statement. Must be `>= 1`. Since 1.7.0. |

Use `nowo:http-log:purge` or the admin UI to purge.

## doctrine

Since 1.10 (REQ-ORM-002; `table_name_prefix` is new in Unreleased). Two options name the bundle-owned table, applied
in this order:

1. `table_name_prefix` (default `nowo_http_log_`; one or more letters, digits and underscores) **replaces** the
   `nowo_http_log_` part of the table name. The `idx_http_log_*` index names do not contain it and do not change.
2. `table_prefix` (default `''`) is prepended to the table and index names, to namespace them when several
   applications share one database.

```yaml
nowo_http_log:
    doctrine:
        table_name_prefix: http_log_   # table http_log_entry
```

| `table_name_prefix` | `table_prefix` | Table | Indexes | `request_id` unique (Doctrine-generated) |
|---|---|---|---|---|
| `nowo_http_log_` (default) | `''` (default) | `nowo_http_log_entry` | `idx_http_log_*` | `UNIQ_A43F86E4427EB8A5` |
| `http_log_` | `''` | `http_log_entry` | `idx_http_log_*` | `UNIQ_6855A9F4427EB8A5` |
| `nowo_http_log_` | `app_` | `app_nowo_http_log_entry` | `app_idx_http_log_*` | `UNIQ_FA816E21427EB8A5` |

The bundle exposes a prefix rather than a full table name, like TaskBoard (`task_board_`), Wiki (`wiki_`) and the other
nowo-tech bundles that name their tables `<prefix><name>`: one convention for every bundle, and room for more
tables later.

Rules: both options match `/^[a-z][a-z0-9_]*\z/` (`table_prefix` may be empty); `table_prefix` +
`table_name_prefix` may not exceed 51 characters (the PostgreSQL sequence `<table>_id_seq` must stay within 63) and
`table_prefix` alone 39 (the prefixed `idx_http_log_status_code`). Both are checked when the container is
built. `%env()%` is **not supported** for either option (the table names are part of the schema, and every published table-name parameter must come from a validated literal): the container build fails.

The resolved physical table name is published as the container parameter **`nowo_http_log.doctrine.entry_table`**
(`nowo_http_log_entry` by default, `http_log_entry` with `table_name_prefix: http_log_`). For personal-data erasure use
the `HttpLogPersonalDataEraserInterface` service instead of SQL ([USAGE](USAGE.md#personal-data-erasure-gdpr)).

`Nowo\HttpLogBundle\Doctrine\TablePrefixListener` (Doctrine `loadClassMetadata`, registered only when an option differs
from its default) rewrites the `HttpLogEntry` mapping only. Changing either option on an existing install renames the
table: run the rename statements from [UPGRADING](UPGRADING.md#to-1211) (or generate a migration and turn the
drop/create into a rename) instead of dropping the table.

### Mapping and entity manager (1.24)

Three options decide where `HttpLogEntry` is mapped (B3 of the DDD-host checklist). The defaults keep the 1.23 mapping:
the entity attributes, as a bundle mapping named `NowoHttpLogBundle`, on the default entity manager.

| Key | Default | Description |
| --- | --- | --- |
| `register_mapping` | `true` | `true`: the bundle registers the mapping. `false`: the host maps the entity itself (any mapping name, e.g. from the shipped XML); the bundle then adds a disabled `NowoHttpLogBundle` mapping so Doctrine `auto_mapping` does not map the entity on the auto-mapped manager too (unless the host already uses that mapping name). A literal boolean (no `%env()%`). |
| `mapping_type` | `attribute` | What the bundle registers while `register_mapping` is true: `attribute` (the entity attributes) or `xml` (`src/Resources/config/doctrine/HttpLogEntry.orm.xml`: same table, columns, options, indexes and repository; CI checks the parity and the DDL on SQLite, MySQL and PostgreSQL). Switching it changes no schema. |
| `entity_manager` | `null` | `null`: the services use whichever manager maps the entity (`ManagerRegistry::getManagerForClass()`). A name: with `register_mapping: true` the mapping goes on that manager instead of the default one, which must be declared under `doctrine.orm.entity_managers` (or be the default manager). Either way the container build fails unless that manager exists and is the **only** manager mapping `Nowo\HttpLogBundle\Entity`. A literal name (no `%env()%`). |

Every option of this section (table names, path prefix and usage columns, rollup tables, exact collations) applies on
whichever manager maps the entity, attribute or XML. The bundle never flushes a host manager: entries are written by
DBAL on the connection of the manager that maps them. Moving the table to another connection is a data move (copy
the rows, or keep both managers on one connection): the bundle does not migrate rows. See
[USAGE](USAGE.md#keeping-the-log-table-off-your-domain-manager-124) for a DDD host configuration.

**PostgreSQL with a SEQUENCE id strategy** (only when you set DoctrineBundle's `identity_generation_preferences` to
`SEQUENCE` for PostgreSQL; the ORM 3 default is IDENTITY, whose sequence PostgreSQL names after the prefixed table):
the sequence keeps its unprefixed name `nowo_http_log_entry_id_seq`. The listener does not rename it, on purpose: a
renamed sequence would make the schema tool create a new one starting at 1 next to the existing rows. If two installs
share one database and schema with this strategy, give them separate schemas.

## export

| Key | Default | Description |
| --- | --- | --- |
| `formats` | `[csv, json]` | Allowed export formats (`csv`, `json`; at least one). The admin UI only shows buttons for enabled formats and answers **400** to others; `nowo:http-log:export` exits with `INVALID` for a disabled format. |
| `max_sync_rows` | `1000` | Row cap for synchronous exports; larger jobs should use async Messenger. |
| `directory` | `%kernel.project_dir%/var/http-log/exports` | Private directory of background exports (created `0700`, files `0600`, random names). Keep it out of the web root and off shared temp dirs. |
| `store` | `null` | 1.29: service id implementing `Nowo\HttpLogBundle\Export\ExportStoreInterface`, for exports on storage shared by every web pod and worker. `null` keeps the private directory above (`directory` is unused with a custom store). See [USAGE](USAGE.md#export-storage). |
| `ttl_hours` | `24` | Hours a finished background export stays downloadable; expired files are deleted after each export job and when the admin list is opened. |

## web_ui

The admin pages follow the UiKit 2.1 page contract (REQ-UI-003): the list renders the `@NowoUiKit/page/list`
scaffold and the entry page `@NowoUiKit/page/show`, inside the layout configured once for every bundle
(`nowo_ui_kit.layouts.admin`). CSS stack, icon set, row-action display and every class / attribute come from
`nowo_ui_kit` (`css_framework`, `icon_set`, `row_actions_display`, `theme`). Page list and data blocks:
[TEMPLATES.md](TEMPLATES.md).

| Key | Default | Description |
| --- | --- | --- |
| `enabled` | `true` | Registers admin routes and Twig templates. |
| `path_prefix` | `/admin/http-log` | Route prefix of the admin UI (list, detail, export, purge, delete), applied by the router through the `nowo_http_log.web_ui.path_prefix` parameter. A trailing `/` is removed; `/` alone and `%` are rejected. Update your `access_control` rule when you change it. The recorder always skips this prefix (segment-aware: `/ops/logs` and `/ops/logs/…`, not `/ops/logsearch`) while the web UI is enabled, so you do not need to add it to `ignore_path_prefixes`. If you import the routes under an extra `prefix:`, admin requests are still skipped by the default `ignore_routes` entry `nowo_http_log_*`; keep it or add the full path to `ignore_path_prefixes`. |
| `layout_template` | `null` | Layout the scaffolds extend for this bundle only (`page.layout`). `null` = `nowo_ui_kit.layouts.admin`. It must render the UiKit canonical blocks (`nowo_ui_document_title`, `nowo_ui_page_header`, `nowo_ui_flashes`, `nowo_ui_content`, …). The 1.x value `@NowoHttpLogBundle/layout.html.twig` (removed) is read as `null`. |
| `page_size` | `50` | Pagination size on index. Pages are read by keyset in `(created_at, id)` order; the page links carry `?cursor=` (see [USAGE](USAGE.md#admin-ui)). |
| `filter_match` | `contains` | How the text filters `q`, `path` and `routeName` match. `contains`: anywhere in the value (`LIKE '%value%'`, a table scan; the 1.16 behaviour). `prefix`: the start of the value through indexes; maps the nullable `path_prefix` column (first 191 characters of the path) and `idx_http_log_path_prefix`, which need a migration first ([UPGRADING 1.17](UPGRADING.md#prefix-filters-opt-in)). `%` and `_` always match literally. |
| `templates.index` / `templates.show` | bundle pages | Page templates the controller renders. Point them at a host template that extends `@!NowoHttpLogBundle/admin/<page>.html.twig` and overrides one data block. |

```yaml
nowo_ui_kit:
    layouts:
        admin: 'layouts/admin.html.twig'   # once for every UiKit-based bundle
    theme:
        bundles:
            NowoHttpLogBundle:             # exceptions for this bundle only
                classes: { table: 'data-table data-table--dense' }
```

When `enabled: false`, the admin controller is removed from the container.

### Form profile (FormKit)

Every admin form is a FormKit Type (REQ-TWIG-005 rule 11): `HttpLogFilterType` and the CSRF-only actions
(`HttpLogExportType`, `HttpLogPurgeType`, `HttpLogDeleteType`, all extending `AbstractHttpLogActionType`) carry
`#[FormKitConfig('http_log')]` + `FormOptionsTrait`. The bundle prepends the profile
**`nowo_form_kit.profiles.http_log`** (translation domain `NowoHttpLogBundle`, `convention_requires_translation: true`,
UiKit / Bootstrap field classes) unless the host defines it. To change field classes or row attributes, define the
profile yourself (nothing is seeded then, so set every key you need):

```yaml
# config/packages/nowo_form_kit.yaml
nowo_form_kit:
    profiles:
        http_log:
            alias: http_log
            translation_domain: NowoHttpLogBundle
            convention_requires_translation: true
            defaults:
                attr: { class: 'nowo-ui-input form-control' }
            field_types:
                choice: { attr: { class: 'form-select' } }
```

The action forms only carry hidden fields (`_token`, `format`, export criteria): they are added without profile
defaults, so no field class reaches the hidden inputs. The admin templates set no `form_theme`: the host
`twig.form_themes` applies.

### Deprecated 1.x chrome keys

Deprecated in 1.8 and removed in 2.0. Setting one triggers a Symfony deprecation. The class / attribute / partial
keys are **bridged**: values that differ from the 1.x defaults are prepended into
`nowo_ui_kit.theme.bundles.NowoHttpLogBundle` (so your own `nowo_ui_kit` config still wins). Mapping tables:
[UPGRADING.md — To 1.8.0](UPGRADING.md#to-180).

| Key | Replacement |
| --- | --- |
| `css_framework` | `nowo_ui_kit.css_framework` (still seeded into UiKit when set here and not there) |
| `icon_set` | `nowo_ui_kit.icon_set` (still seeded into UiKit when set here and not there) |
| `templates.filter` | `nowo_ui_kit.theme.bundles.NowoHttpLogBundle.partials.list_filters` (bridged) |
| `templates.pagination` | `nowo_ui_kit.theme.bundles.NowoHttpLogBundle.partials.pagination` (bridged) |
| `css_classes.*` | `nowo_ui_kit.theme.bundles.NowoHttpLogBundle.classes.<slot>` (bridged per slot) |
| `attributes.*` | `nowo_ui_kit.theme.bundles.NowoHttpLogBundle.attributes.<slot>` (bridged); `results` / `show` go on the page root |
| `ui_kit_stylesheet` | no effect: the admin layout loads `nowo-ui.css` |
| `header_actions_in_layout` | no effect: header actions are part of the page header (`nowo_ui_page_header` block) |
| `confirm_attributes` | no effect: purge / delete open the UiKit confirm dialog (no inline `confirm()`) |
| `ui_kit_row_actions` | no effect: row actions always render through the UiKit `row_actions` partial |

Write a literal `%` in YAML values as `%%` (Symfony container parameters).

## security

| Key | Default | Description |
| --- | --- | --- |
| `access_roles` | `[ROLE_ADMIN]` | Any matching role grants admin, export, and purge (REQ-UI-002). An empty list grants **nobody** (fail closed); use `allow_unauthenticated` or a custom `access_checker` to open the UI deliberately. |
| `access_checker` | `null` | Optional service id for fine-grained checks (`HttpLogAccessCheckerInterface`). |
| `allow_unauthenticated` | `false` | When `true`, skips Symfony Security requirement for the UI (not recommended in production). |

## personal_data

GDPR erasure and export ports and the optional UserKit bridge ([USAGE](USAGE.md#gdpr-erasure-and-export)). Since
Unreleased.

| Key | Type | Default | Description |
| --- | --- | --- | --- |
| `enabled` | bool | `false` | **Opt-in.** `true` with `nowo-tech/user-kit-bundle` installed registers the `http_log` eraser (priority 100) and the `http_requests` export section (priority -50), so UserKit's account erasure deletes the person's HTTP log entries and its export contains their request metadata. Keep `false` when you must retain access / security logs (GDPR art. 17(3)) or your app already erases this table. Without UserKit it has no effect. The ports themselves are always available. |
| `export_limit` | int (1–100000) | `1000` | Entries exported at most per subject, newest first. The export still reports `total` and `truncated`. |
| `subject_resolver` | string\|null | `null` | Service id implementing `Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataSubjectResolverInterface`. Default: the user's original identifier, else `getUserIdentifier()`. |

## channels

Named inbound channels (HL-1 §2, §6), empty by default. See [USAGE](USAGE.md#named-inbound-channels). A request is
matched against them in config order **before** the web channel: the admin UI prefix is still ignored, but a request a
named channel records never reaches `ignore_routes`, `ignore_path_prefixes` or `sampling_rate`. Configuring one maps the
usage columns: deploy the migration of [UPGRADING](UPGRADING.md#to-1150) first.

| Key | Default | Description |
| --- | --- | --- |
| `path_prefixes` | `[]` | Segment-aware prefixes, compared with the decoded path (like the router): `/api` matches `/api`, `/api/x` and `/%61pi/x`, not `/apix` (a trailing `/` is ignored; `/` matches every path). A channel needs `path_prefixes` or `routes`; two channels cannot share a prefix. |
| `routes` | `[]` | `fnmatch` patterns on `_route`, case-insensitive. |
| `exclude_path_prefixes` | `[]` | Paths of the channel it does not record (they fall through to the web channel), e.g. an ingest endpoint under `/api`. |
| `exclude_routes` | `[]` | Routes of the channel it does not record. |
| `sampling_rate` | `1.0` | Share of successful requests stored as rows; errors are always stored. Unsampled requests are still counted by the [rollup](#rollup). |
| `error_status_min` | `400` | A status >= this value, or an exception the kernel handled, is always stored and counts as an error (Q-O7). |
| `retention_days` | `30` | Days the channel's rows are kept (`null` = forever); purge scope `<name>`. |
| `client_ip` | `truncated` | `full`, `truncated` (IPv4 /24, IPv6 /48) or `none` (Q-O8). |
| `user` | `true` | Store the user identifier (only when a firewall with security enabled handled the request; dropped when it equals a credential of the request). |
| `rollup` | `true` | Counted by the daily [rollup](#rollup) while it is enabled. |
| `actor` | `false` | 1.30: store the actor (the user id the request-context resolver returns) in the `actor` column. **Personal data, opt-in**; needs [`row_keys.columns`](#row_keys). |

Channel names match `^[a-z][a-z0-9_]{0,15}$` and cannot be `web`, `outbound`, `mailer`, `rollup` or `ledger`.

A named-channel row stores the route path template (`/api/tasks/{id}`, from a cache warmer; `{unrouted}` without a
route), the route name, method, scheme, host, status, `exception` as error kind, duration, response size and MIME
type, the client IP and user per the options above, and the credential / tenant / project of the
`HttpLogRequestContextResolverInterface` hook. Never the raw path, the query string, headers or bodies; the
client's `X-Request-Id` is neither stored nor used for dedupe.

```yaml
nowo_http_log:
    sampling_rate: 0.25                   # web channel only
    ignore_path_prefixes: [/api, /mcp, /hooks]   # web channel only: the named channels still record them
    channels:
        api:
            path_prefixes: [/api]
            exclude_path_prefixes: [/api/ingest]
            sampling_rate: 1.0
        mcp:
            path_prefixes: [/mcp]
        webhooks:                         # inbound webhooks (credential kind "signature"), kept out of token usage
            path_prefixes: [/hooks]
            client_ip: none
```

## outbound

Off by default. See [USAGE](USAGE.md#outbound-httpclient-calls). Enabling it maps the usage columns: deploy the
migration of [UPGRADING](UPGRADING.md#to-1150) first. `enabled` must be a literal boolean.

| Key | Default | Description |
| --- | --- | --- |
| `enabled` | `false` | One row per logical outbound call (channel `outbound`). Requires `symfony/http-client`. |
| `clients` | `['*']` | Service ids tagged `http_client.client` to decorate; `*` = `http_client` and every scoped client. |
| `exclude_clients` | `[]` | Service ids never decorated. |
| `sampling_rate` | `1.0` | Share of successful calls kept (`0.0`–`1.0`). Errors (status >= 400 or a transport error) are always kept. |
| `retention_days` | `30` | Days outbound rows are kept (`null` = forever); purge scope `outbound`. |
| `record_unmapped` | `true` | A host no provider matches is recorded as provider `other`; `false` drops it. |
| `default_path_depth` | `2` | Path segments kept (0–16) when no provider template matches; the rest becomes `/{…}`. |
| `path_words` | `[]` | Extra path segments kept verbatim on every host, besides versions (`v2`) and the built-in REST words (`OutboundUrlTemplater::DEFAULT_PATH_WORDS`); any other word-like segment is stored as `{seg}`. |
| `exclude_hosts` | `[]` | Hosts never captured: exact, or one leading `*.` label. List the host of a Messenger transport or database whose client is decorated (a transport that polls through a decorated client would otherwise log every poll), and hosts whose name is itself a secret. |
| `actor` | `false` | 1.30: store the actor (user id) of a call (`extra.nowo_http_log.actor`, or the scope of `HttpLogRowKeysContextInterface` / a named channel's request) in the `actor` column. **Personal data, opt-in**; needs [`row_keys.columns`](#row_keys). |
| `decoration_priority` | `-1024` | Keeps the logger outermost: outside `RetryableHttpClient` (one row per logical call, `retry_count` from the response) and outside tracing decorators. |
| `providers.<key>.clients` | `[]` | Scoped client service ids of the provider (matched before hosts). |
| `providers.<key>.hosts` | `[]` | Exact hosts, or one leading wildcard label (`*.amazonaws.com`), optional port; no scheme or path. A provider needs `clients` or `hosts`. |
| `providers.<key>.path_templates` | `[]` | `/api/v2/task/{id}`: first template whose literal segments match wins; placeholders keep their names. |
| `providers.<key>.path_depth` | `null` | Overrides `default_path_depth` (`0` = host only, e.g. webhooks). |
| `providers.<key>.per_call` | `true` | `false`: never a per-call row (uptime probes): with the [rollup](#rollup) enabled they are counted there only. |
| `providers.<key>.rollup` | `true` | Counted by the daily [rollup](#rollup) while it is enabled (every call, with or without a row). |
| `providers.<key>.error_code.paths` | `[]` | Where the provider keeps the machine code of a failed call: up to 8 dotted paths (`error.code`) or JSON pointers (`/error/code`) of letters, digits, `_` and `-`, read in order. Empty = no code is read and the response body is never touched. See [USAGE](USAGE.md#outbound-error-code). |
| `providers.<key>.error_code.prefix` | `''` | Up to 16 characters (`A-Z a-z 0-9 _ . : -`) prepended to **integer** values only (`ERR` turns `7000215` into `ERR7000215`). |

With `async: false`, a batch flushed because the buffer reached 100 captures inside host code (a long stream loop
or handler) is inserted on the host's connection and joins a host transaction that is still open; the boundary
flushes (after the response, command or message) never do.

Provider keys match `^[a-z][a-z0-9_.-]{0,63}$`. Precedence: the request option `extra.nowo_http_log.provider` (when
it names a configured provider), the provider given to `HttpLogHttpClientWrapper::wrap()`, the client service id,
exact hosts, wildcard hosts (config order), then `other`.

```yaml
nowo_http_log:
    outbound:
        enabled: true
        providers:
            clickup:
                clients: [clickup.client]
                hosts: [api.clickup.com]
                path_templates: ['/api/v2/task/{id}', '/api/v2/list/{id}/task']
            s3:
                hosts: ['*.amazonaws.com']
                path_depth: 1                 # bucket only
            slack:
                hosts: [hooks.slack.com, slack.com]
                path_depth: 0                 # host only: the webhook path is a secret
            uptime:
                clients: [uptime.http_client]
                per_call: false
            login:
                hosts: [login.example.com]
                error_code:
                    paths: [error, error_codes]   # {"error": "invalid_client", "error_codes": [7000215]}
                    prefix: ERR                   # integers only: invalid_client,ERR7000215
```

## mailer

Off by default. See [USAGE](USAGE.md#mails). Enabling it maps the usage columns: deploy the migration of
[UPGRADING](UPGRADING.md#to-1150) first. `enabled` must be a literal boolean.

| Key | Default | Description |
| --- | --- | --- |
| `enabled` | `false` | One row per send attempt (channel `mailer`). Requires `symfony/mailer`. |
| `retention_days` | `30` | Days mailer rows are kept (`null` = forever); purge scope `mailer`. |
| `providers` | `{}` | Provider key => `{ schemes: [...] }`; a transport scheme no provider lists is stored as the provider itself (`smtp`, `resend+api`, …). |

```yaml
nowo_http_log:
    mailer:
        enabled: true
        providers:
            resend: { schemes: [resend, resend+api, resend+smtp] }
```

| Key | Default | Description |
| --- | --- | --- |
| `rollup` | `true` | Every message is counted by the daily [rollup](#rollup) while it is enabled. |

## rollup

Off by default. See [USAGE](USAGE.md#daily-rollup-and-read-api). Enabling it adds two tables (`…daily`, `…event_seen`)
to the schema of the EntityManager that maps the entry: deploy the migration of
[UPGRADING](UPGRADING.md#daily-rollup-opt-in) first. `enabled` must be a literal boolean. MySQL / MariaDB,
PostgreSQL and SQLite >= 3.24 only.

| Key | Default | Description |
| --- | --- | --- |
| `enabled` | `false` | Count every call of the channels with `rollup: true` (named channels, `outbound` providers, `mailer`) per UTC day, channel, provider, credential and tenant, exactly once (a per-call row's `request_id`, or the `event_seen` ledger for calls without a row). |
| `retention_months` | `13` | Calendar months of buckets kept, the current month included (13 keeps the same month last year; `null` = forever); purge scope `rollup`. An event older than that is not counted. |
| `dedupe_days` | `7` | Days the ledger keeps an event id after its first processing; must exceed the longest Messenger retry delay (replay the failure transport within it); purge scope `ledger`. Every channel the rollup counts needs `retention_days` >= `dedupe_days` (or `null`): checked at compile time. |
| `web` | `false` | Also count the web channel (every request its ignores keep, sampled or not) (Q-O6). |
| `feature` | `false` | 1.32: also key each bucket by the **feature** label of the call (`HttpLogRowKeys` scope or `extra.nowo_http_log.feature`, see [USAGE](USAGE.md#feature-path-template-and-actor-130)), so `UsageQuery` can group (`groupBy('feature')`) and filter (`withFeatures()`) by it. Adds a `feature` column to the daily table and to its unique key: follow the per-platform deploy order of [UPGRADING](UPGRADING.md#rollup-feature-key-opt-in) (MySQL / MariaDB: migration first; PostgreSQL / SQLite: migration and option in the same deploy, consumers stopped). While the table and the option disagree every usage write of a rollup-counted channel fails, the per-call row together with its count (logged and lost with `async: false`, retried then sent to the failure transport with `async: true`). Use a small, fixed set of labels: each distinct label multiplies the daily buckets, and on a named inbound channel the resolver's feature also keys unauthenticated requests. Calls without a feature keep their bucket with an empty feature. Independent of `row_keys.columns` (the backfill reads the rows' `feature` only when that column is mapped). Literal boolean; needs `enabled: true`. |

**Throughput (until the batch handler of HL-1 §9.6 lands):** one bucket serialises its writes (one transaction per
event; about 170–390 events/s on MySQL with an fsync per commit). Every failed-auth request of a channel lands in its
`(day, channel, '', '', '')` bucket, so a 401 flood on a public channel can build a Messenger backlog. Use
`async: true` with a dedicated transport for `Nowo\HttpLogBundle\Message\*`
([below](#messenger-retry-and-failure-transport)) and rate-limit public channels at the host (firewall / reverse
proxy). With `async: false` the writes run at `kernel.terminate` and hold the PHP worker.

**Disabling the rollup later** makes `doctrine:schema:update` / `migrations:diff` propose dropping its two tables
(as for Messenger's Doctrine transport): keep them out of the diff with `doctrine.dbal.schema_filter` or drop them
deliberately.

Bucket counters: `calls`, `errors` (status >= the channel's `error_status_min`, 400 for outbound / mailer / web, or
an error kind), `transport_errors` (an error kind without a status), `status_2xx`…`status_5xx`, `retries`, `bytes`,
`rows_stored` (calls that also have a per-call row), `duration_ms_sum`, `duration_ms_max`, a duration histogram
(<= 50 / 100 / 250 / 500 / 1 000 / 2 500 / 5 000 / 10 000 ms, more) and `first_seen_at` / `last_seen_at` (UTC).

```yaml
nowo_http_log:
    rollup:
        enabled: true
    outbound:
        providers:
            uptime:
                clients: [uptime.http_client]
                per_call: false           # counted in the rollup only
```

## correlation

1.27 (spec 235), [nowo-tech/correlation-contract](https://github.com/nowo-tech/correlation-contract). Nothing
changes for a host that registers no `Nowo\CorrelationContract\CorrelationIdProviderInterface` service and keeps
`columns: false`.

| Key | Default | Description |
| --- | --- | --- |
| `use_provider` | `true` | The current id of the host's `CorrelationIdProviderInterface` service (when one is registered; HttpLog registers none) is the correlation id of the rows: `correlation_id` (with `columns`) and `HttpLogEntryRecordedEvent::$correlationId`. Read on the main request at `kernel.request`, `kernel.response` and `kernel.terminate` (the latest id wins), and for outbound calls and mails at their start and again when recorded. `request_id` is never taken from it: it stays HttpLog's own unique id. |
| `columns` | `false` | Maps and fills the nullable `correlation_id` and `upstream_id` columns (indexes `idx_http_log_corr_id`, `idx_http_log_upstream`): **migration needed**, see [UPGRADING](UPGRADING.md#correlation_id-and-upstream_id-columns-opt-in). Adds the `correlationId` / `upstreamId` filters, entry fields and export columns. Literal boolean (no `%env()%`). |
| `upstream_headers` | `['X-Request-Id', 'X-Correlation-Id', 'traceparent']` | Headers read in order for `upstream_id` (with `columns: true`), only when the request's `REMOTE_ADDR` is a trusted proxy (`framework.trusted_proxies`). The proxy **must overwrite** these headers (e.g. nginx `proxy_set_header X-Request-Id $request_id;`), otherwise they are client-supplied hints: configure only the header your proxy sets. `traceparent` gives its W3C trace-id; any other header must hold a valid correlation id (1 to 64 of `A-Z a-z 0-9 . _ : -`). Untrusted or invalid values are dropped silently. At most 4; a later config file replaces the list. |

```yaml
# config/packages/nowo_http_log.yaml
nowo_http_log:
    correlation:
        columns: true

# config/services.yaml (the host's provider, e.g. Beacon's or AuditKit's)
services:
    Nowo\CorrelationContract\CorrelationIdProviderInterface: '@App\Correlation\RequestCorrelationProvider'
```

What lands where:

| Row | `request_id` | `correlation_id` | `upstream_id` |
| --- | --- | --- | --- |
| web | generated (unique) | provider id, else = `request_id` | trusted proxy id or `NULL` |
| named inbound channel | own event id (unique) | provider id, else the request's `request_id` | trusted proxy id or `NULL` |
| outbound / mailer | own event id (unique) | provider id (at start, or when recorded), else the web request's correlation id, else `NULL` | `NULL` |
| outbound / mailer at `kernel.terminate` or later | own event id (unique) | provider id, else `NULL` (the main request is off the stack) | `NULL` |

`request_id` stays the unique dedupe key of every row and is never taken from the provider, so a provider id shared by
several requests never collapses rows; the shared id lives in `correlation_id`. For a complete correlation, let the
provider set its id before HttpLog's `kernel.request` listener (priority above 1024). HttpLog adds no response header: echo `X-Request-Id` from your provider integration.

## row_keys

1.30 (HL-2). Optional keys a host gives the **usage rows** (outbound calls and named inbound
channels; never web or mailer rows). Nothing changes while `columns` is `false`. See
[USAGE](USAGE.md#feature-path-template-and-actor-130).

| Key | Default | Description |
| --- | --- | --- |
| `columns` | `false` | Maps and fills the nullable `feature` (`VARCHAR(64)`), `path_template` (`VARCHAR(255)`) and `actor` (`VARCHAR(64)`) columns (indexes `idx_http_log_feature`, `idx_http_log_actor`): **migration needed**, see [UPGRADING](UPGRADING.md#feature-path_template-and-actor-columns-opt-in). Only while a usage channel (outbound, mailer or a named channel) is enabled. Adds the `feature` / `actor` filters, entry fields, export columns and `CallQuery::withFeatures()` / `withActor()`. Literal boolean (no `%env()%`). |

The actor is stored only by a channel that opts in: [`outbound.actor`](#outbound) and
[`channels.<name>.actor`](#channels). Either without `columns: true` (and an enabled usage channel) fails the build. The
actor must be a user id unique across tenants (erasure and export match it globally); a host eraser aliased to
`HttpLogPersonalDataEraserInterface` (or a decorator of it) must also implement `HttpLogActorEraserInterface` while
`columns` is mapped, even with every actor option off (the build fails otherwise).

```yaml
nowo_http_log:
    row_keys:
        columns: true
    outbound:
        enabled: true
        actor: true                       # personal data: see USAGE "Personal data: the actor"
    channels:
        api:
            path_prefixes: [/api]
            user: false
            actor: true
```

## messenger

| Key | Default | Description |
| --- | --- | --- |
| `middleware` | `true` | Registers the private service `nowo_http_log.messenger.context_middleware`. Add it to the buses whose handlers make outbound calls or send mail; unused, it is removed from the container. |
| `propagate_tenant` | `true` | On dispatch, copies the tenant / project of the current `HttpLogContext` frame into the `HttpLogContextStamp`. |
| `propagate_row_keys` | `false` | 1.31. On the first dispatch, copies the `feature` and `path_template` of the current frame (and its `actor`, only with `outbound.actor: true`) into an `HttpLogRowKeysStamp`, and restores them (re-validated) around the handler. Needs `row_keys.columns: true`; literal boolean (no `%env()%`). The actor is personal data at rest in the transport until the message is handled: see [USAGE](USAGE.md#feature-path-template-and-actor-130). |

```yaml
framework:
    messenger:
        buses:
            messenger.bus.default:
                middleware:
                    - nowo_http_log.messenger.context_middleware
```

## conflict_response

Since 1.22 (REQ-RUNTIME-003). A deadlock, lock wait timeout or serialization failure on the bundle's admin routes
(delete, purge, export) answers **409** with `X-Conflict-Code: CONFLICT_001` and `Retry-After` when nothing was
committed, or `CONFLICT_002` without `Retry-After` when part of the request was (a purge batch already deleted). The
capture of host requests never answers anything: a failed log write is logged, never thrown into the host. See
[CONCURRENCY.md](CONCURRENCY.md).

| Key | Type | Default | Description |
| --- | --- | --- | --- |
| `status` | int or null | `null` | `409` or `503`. `null`: the `conflict_response` of nowo-tech/transaction-doctrine's bundle when it is registered, else 409. |
| `retry_after` | int or null | `null` | `Retry-After` seconds of a `CONFLICT_001` answer. `null`: transaction-doctrine's, else 1. |
| `commit_tracking` | `off`, `bundle` or `all` | `off` (1.23; `bundle` in 1.22) | How commits of other code earlier in the request are seen (for `CONFLICT_002`) when transaction-doctrine's `commit_detection` is off. `off`: no middleware; a purge that already deleted a batch still answers `CONFLICT_002` by itself. `bundle`: a DBAL middleware on the connections of the default entity manager and of every manager that maps the entries. `all`: every connection. With `commit_detection` on (its tagged `nowo_transaction_doctrine.commit_tracking_middleware` registered), transaction-doctrine's ledger is reused and the bundle adds no middleware. On DBAL 3 a wrapped connection's `commit()` returns `null`. |

Nothing is registered when `web_ui.enabled` is false (the bundle then has no route).

## Messenger retry and failure transport

When `async: true` (default), capture dispatches `PersistHttpLogMessage`; export and purge can use `ExportHttpLogMessage` and `PurgeHttpLogMessage`. Handlers are idempotent for redelivered persist/export jobs; purge deletes by retention cutoff.

**Production recommendation:** route Http Log messages to a dedicated async transport with retries and a failure transport so transient DB or filesystem errors do not silently drop audit data.

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        failure_transport: failed
        transports:
            async:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                retry_strategy:
                    max_retries: 3
                    delay: 1000
                    multiplier: 2
            failed: 'doctrine://default?queue_name=failed'
        routing:
            'Nowo\HttpLogBundle\Message\PersistHttpLogMessage': async
            'Nowo\HttpLogBundle\Message\ExportHttpLogMessage': async
            'Nowo\HttpLogBundle\Message\PurgeHttpLogMessage': async
```

Run a worker on both transports: `php bin/console messenger:consume async failed -vv`. Inspect the `failed` queue after repeated handler errors; messages contain redacted capture arrays — treat failed exports like any other log export (filesystem permissions, no public sharing).

Set `nowo_http_log.async: false` only when you accept inline persistence on `kernel.terminate` (simpler demos; not ideal under high load).

With outbound or mailer capture enabled, every third-party call and every mail adds one `PersistHttpLogMessage`.
Route `Nowo\HttpLogBundle\Message\*` to a **dedicated transport** (its own queue / stream and worker) so log traffic
never delays the host's own messages:

```yaml
framework:
    messenger:
        transports:
            async_http_log:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                options: { stream: http_log }   # Redis; `queue_name` for Doctrine / AMQP
                retry_strategy: { max_retries: 3, delay: 1000, multiplier: 2 }
        routing:
            'Nowo\HttpLogBundle\Message\PersistHttpLogMessage': async_http_log
```

Usage payloads carry only the allowlisted fields of a row, so a message in the failure transport holds no more than
the row would.

## Runtime settings (REQ-RUNTIME-004)

Since 1.28 the admin list page size and the retention of the `web` scope are served by one port,
`Nowo\HttpLogBundle\Settings\HttpLogConfigProviderInterface::current(): HttpLogConfig`. `HttpLogAdminController` and
`PurgeHttpLogService` ask it on every use, never when the container is built, so a value saved in the database applies
to the next request or purge without a cache clear or a worker restart (FrankenPHP worker mode, no kernel reset).
`HttpLogConfig` validates every value: a provider is never trusted. The same list is exposed in code as
`HttpLogSettings::SETTINGS` / `settings()`, and `HttpLogSettings::runtimeKeys()` lists the keys the port serves; a test
keeps the table below in step with the configuration tree (every key is listed).

`runtime_settings.source` (env-only, default `config`) selects the default provider: `config` overrides nothing (the
1.27 behaviour), `instance_settings` serves the `http_log` section of `nowo-tech/instance-settings-bundle` (`^1.25`).
The build fails when `instance_settings` is chosen and that bundle is absent. A host can also alias the port to its own
provider.

**Classification (REQ-RUNTIME-004 rule 6).** Only a plain display or business value is DB-capable. Everything else is
env-only, read when the container is built and never from the database: resource limits and throttles, security and
privacy controls, compile-time wiring, UI classes and templates, and the retention of every scope except `web`.

### Served by the port (may come from the database)

| Key | Type and range | Default | Secret | Env-only | An invalid value |
| --- | --- | --- | --- | --- | --- |
| `page_size` (configuration `web_ui.page_size`) | int, 1..200 | the configuration (`50`) | no | no | clamped; a stored non-integer means no override |
| `retention_days` (configuration `retention.days`) | int, 1..3650 days | the configuration (`30`) | no | no | clamped; a stored non-integer means no override |

`retention_days` is a floor for the `web` scope: the effective retention is `max(stored, retention.days)`. It can keep
rows longer, never delete them sooner. With `retention.days: null` (keep forever) a stored value is ignored. The
retention of named channels, `outbound`, `mailer` and the rollup is env-only. `web_ui.page_size` also feeds the legacy
Twig global `nowo_http_log_page_size`, which keeps the configured value (it is set when the container is built).

### Every setting

`Class`: *display* (DB-capable), *wiring*, *security*, *privacy*, *limit*, *retention*, *secret* or *ui* (a UI value
kept env-only for now). `Env-only` = read when the container is built, never from the database. The bundle owns no
secret and makes no outbound request.

| Key | Type | Default | Secret | Env-only | Class and why |
| --- | --- | --- | --- | --- | --- |
| `enabled` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `environments` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `async` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `sampling_rate` | float | `1` | no | yes | resource limit / timeout / throttle |
| `track_sub_requests` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `ignore_routes` | list | `["_wdt", "_profiler", "web_profiler*", "nowo_http_log_*"]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `ignore_path_prefixes` | list | `["/admin/http-log"]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `ignore_default_path_prefixes` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `ignore_unrouted` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `capture.request_headers` | bool | `true` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `capture.request_body` | bool | `false` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `capture.response_headers` | bool | `true` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `capture.client_ip` | bool | `true` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `capture.user` | bool | `true` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `capture.max_body_bytes` | int | `65536` | no | yes | resource limit / timeout / throttle |
| `capture.response_body_by_type.html` | bool | `false` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `capture.response_body_by_type.json` | bool | `true` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `capture.response_body_by_type.soap` | bool | `true` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `capture.response_body_by_type.xml` | bool | `true` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `capture.response_body_by_type.text` | bool | `false` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `capture.response_body_by_type.binary` | bool | `false` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `capture.response_body_by_type.other` | bool | `false` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `redaction.headers` | list | `["Authorization", "Cookie", "Set-Cookie", "X-Api-Key"]` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `redaction.query_params` | list | `["password", "_password", "token", "_token", "_csrf_token", "api_key"]` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `redaction.credential_headers` | list | `[]` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `redaction.context_headers` | list | `["accept", "accept-language", "content-type", "user-agent", "x-request-id"]` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `redaction.context_attributes` | list | `[]` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `redaction.json_paths` | list | `["*.password", "*._password", "*.token", "*._token", "*._csrf_token", "*.value"]` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `retention.days` | int|null | `30` | no | **no** | display / business value (DB-capable) |
| `retention.purge_batch_size` | int | `1000` | no | yes | resource limit / timeout / throttle |
| `personal_data.enabled` | bool | `false` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `personal_data.export_limit` | int | `1000` | no | yes | resource limit / timeout / throttle |
| `personal_data.subject_resolver` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `doctrine.table_name_prefix` | string | `nowo_http_log_` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `doctrine.table_prefix` | string | `""` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `doctrine.register_mapping` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `doctrine.mapping_type` | enum | `attribute` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `doctrine.entity_manager` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `export.formats` | map | `["csv", "json"]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `export.max_sync_rows` | int | `1000` | no | yes | resource limit / timeout / throttle |
| `export.directory` | string | `%kernel.project_dir%/var/http-log/exports` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `export.store` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `export.ttl_hours` | int | `24` | no | yes | resource limit / timeout / throttle |
| `web_ui.enabled` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `web_ui.path_prefix` | string | `/admin/http-log` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `web_ui.icon_set` | string | `bootstrap-icons` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.layout_template` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_framework` | enum | `bootstrap5` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.page_size` | int | `50` | no | **no** | display / business value (DB-capable) |
| `web_ui.filter_match` | enum | `contains` | no | yes | resource limit / timeout / throttle |
| `web_ui.templates.index` | string | `@NowoHttpLogBundle/admin/index.html.twig` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.templates.show` | string | `@NowoHttpLogBundle/admin/show.html.twig` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.templates.filter` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.templates.pagination` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.filter` | string | `nowo-ui-filter card mb-4` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.filter_body` | string | `card-body` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.filter_form` | string | `nowo-ui-filter-form row g-2 align-items-end` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.btn_filter` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.results` | string | `""` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.toolbar` | string | `nowo-ui-toolbar d-flex justify-content-between align-items-center mb-3` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.summary` | string | `nowo-ui-summary mb-0` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.actions` | string | `nowo-ui-actions` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.action_form` | string | `d-inline` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.action_form_gap` | string | `ms-1` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.btn_export` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.btn_purge` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.table_wrapper` | string | `nowo-ui-table-wrap table-responsive` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.table` | string | `table table-striped table-sm nowo-ui-table` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.table_head_row` | string | `""` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.table_head_cell` | string | `""` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.table_row` | string | `""` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.table_cell` | string | `""` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.method_badge` | string | `badge bg-secondary` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.path_cell` | string | `text-truncate` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.row_actions` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.btn_view` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.empty_cell` | string | `text-muted` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.pagination` | string | `nowo-ui-pagination mt-3` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.pagination_list` | string | `pagination` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.page_item` | string | `page-item` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.page_link` | string | `page-link` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.show` | string | `""` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.back` | string | `nowo-ui-back mb-3` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.back_link` | string | `""` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.details` | string | `row nowo-ui-details` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.detail_term` | string | `col-sm-3` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.detail_value` | string | `col-sm-9` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.section_title` | string | `h5 nowo-ui-section-title` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.code` | string | `nowo-ui-code bg-light p-3` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.delete_form` | string | `mt-4` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.css_classes.btn_delete` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.attributes.*` | map | `[]` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.ui_kit_stylesheet` | bool | `true` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.header_actions` | enum | `toolbar` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.filter_actions` | enum | `scaffold` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.header_actions_in_layout` | bool | `false` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.confirm_attributes` | map | `[]` | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.ui_kit_row_actions` | bool | `false` | no | yes | UI value kept env-only for now (owner question) |
| `channels.*.path_prefixes` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `channels.*.routes` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `channels.*.exclude_path_prefixes` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `channels.*.exclude_routes` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `channels.*.sampling_rate` | float | `1` | no | yes | resource limit / timeout / throttle |
| `channels.*.error_status_min` | int | `400` | no | yes | resource limit / timeout / throttle |
| `channels.*.retention_days` | int|null | `30` | no | yes | retention window of a scope that is not served by the port (owner question) |
| `channels.*.client_ip` | enum | `truncated` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `channels.*.user` | bool | `true` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `channels.*.rollup` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `channels.*.actor` | bool | `false` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `outbound.enabled` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.clients` | list | `["*"]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.exclude_clients` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.sampling_rate` | float | `1` | no | yes | resource limit / timeout / throttle |
| `outbound.retention_days` | int|null | `30` | no | yes | retention window of a scope that is not served by the port (owner question) |
| `outbound.record_unmapped` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.default_path_depth` | int | `2` | no | yes | resource limit / timeout / throttle |
| `outbound.path_words` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.exclude_hosts` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.actor` | bool | `false` | no | yes | privacy control (data minimisation: what is stored, masked or exported) |
| `outbound.decoration_priority` | int | `-1024` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.providers.*.clients` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.providers.*.hosts` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.providers.*.path_templates` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.providers.*.path_depth` | int | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.providers.*.per_call` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.providers.*.rollup` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.providers.*.error_code.paths` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `outbound.providers.*.error_code.prefix` | string | `""` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `mailer.enabled` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `mailer.retention_days` | int|null | `30` | no | yes | retention window of a scope that is not served by the port (owner question) |
| `mailer.providers.*.schemes` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `mailer.rollup` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `rollup.enabled` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `rollup.retention_months` | int|null | `13` | no | yes | retention window of a scope that is not served by the port (owner question) |
| `rollup.dedupe_days` | int | `7` | no | yes | resource limit / timeout / throttle |
| `rollup.web` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `rollup.feature` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `correlation.use_provider` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `correlation.columns` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `correlation.upstream_headers` | list | `["X-Request-Id", "X-Correlation-Id", "traceparent"]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `row_keys.columns` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `messenger.middleware` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `messenger.propagate_tenant` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `messenger.propagate_row_keys` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `conflict_response.status` | int | - | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `conflict_response.retry_after` | int | - | no | yes | resource limit / timeout / throttle |
| `conflict_response.commit_tracking` | enum | `off` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `security.access_roles` | list | `["ROLE_ADMIN"]` | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `security.access_checker` | string | - | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `security.allow_unauthenticated` | bool | `false` | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `runtime_settings.source` | enum | `config` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |

## Environment-specific examples

**Production — JSON/XML API only, no request bodies:**

```yaml
nowo_http_log:
    environments: [prod]
    sampling_rate: 0.1
    capture:
        request_body: false
        response_body_by_type:
            html: false
            json: true
            xml: true
```

**Development — full capture for debugging:**

```yaml
when@dev:
    nowo_http_log:
        capture:
            request_body: true
            response_body_by_type:
                html: true
                json: true
                text: true
```

See also [USAGE.md](USAGE.md) and [SECURITY.md](SECURITY.md).
