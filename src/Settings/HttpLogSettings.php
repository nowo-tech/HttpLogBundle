<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Settings;

/**
 * Declared settings of the bundle (1.28, REQ-RUNTIME-004 rule 5), the same list as the table in
 * docs/CONFIGURATION.md: every leaf of the `nowo_http_log` configuration tree (a test keeps the two in step).
 *
 * - `source: port`: runtime settings served by {@see HttpLogConfigProviderInterface}; they may come from the database
 *   (`env_only` false). `key` is the Instance Settings field name (section {@see self::SECTION}); `config` is the
 *   configuration path whose value applies when no override is stored. `retention_days` is a floor: the effective
 *   retention is `max(stored, configured)` and a configured null (keep forever) is never overridden.
 * - `source: config`: env-only settings (`env_only` true), read from the bundle configuration when the container is
 *   built and never from the database. `why` is the REQ-RUNTIME-004 rule 6 class of the exclusion.
 *
 * `config` is the `nowo_http_log` configuration path (`*` is a channel, provider or other map key; list and map nodes
 * are one setting). The bundle owns no secret and makes no outbound request (the outbound and mailer channels only log
 * the calls the host makes).
 */
final class HttpLogSettings
{
    /** Instance Settings section name of the runtime settings (key prefix `http_log.`). */
    public const SECTION = 'http_log';

    public const PAGE_SIZE = 'page_size';

    public const RETENTION_DAYS = 'retention_days';

    /** {@see self::SETTINGS} `source` of the settings served by {@see HttpLogConfigProviderInterface}. */
    public const SOURCE_PORT = 'port';

    /** {@see self::SETTINGS} `source` of the env-only settings. */
    public const SOURCE_CONFIG = 'config';

    /** Plain display or business value: DB-capable. */
    public const WHY_DISPLAY = 'display';

    /** Compile-time wiring: whether a service, listener, route, mapping or class exists, or which one. */
    public const WHY_WIRING = 'wiring';

    /** Security control (who may see or purge the log; how a conflict is answered). */
    public const WHY_SECURITY = 'security';

    /** Data minimisation of what is stored, masked or exported (a security control). */
    public const WHY_PRIVACY = 'privacy';

    /** Resource limit, timeout or throttle. */
    public const WHY_LIMIT = 'limit';

    /** Retention window of a scope the port does not serve (owner question). */
    public const WHY_RETENTION = 'retention';

    /** Root key needed before the database. */
    public const WHY_SECRET = 'secret';

    /** UI value kept env-only for now (owner question). */
    public const WHY_UI = 'ui';

    /**
     * Every setting: type, default, secret, env_only, source, configuration path and the class of the setting.
     *
     * @var array<string, array{type: string, default: array<mixed>|bool|float|int|string|null, secret: bool, env_only: bool, source: string, config: string, why: string}>
     */
    public const SETTINGS = [
        // Runtime settings (REQ-RUNTIME-004): from the bundle configuration or, when the host opts in, the database.
        'page_size'      => ['type' => 'int', 'default' => 50, 'secret' => false, 'env_only' => false, 'source' => self::SOURCE_PORT, 'config' => 'web_ui.page_size', 'why' => self::WHY_DISPLAY],
        'retention_days' => ['type' => 'int|null', 'default' => 30, 'secret' => false, 'env_only' => false, 'source' => self::SOURCE_PORT, 'config' => 'retention.days', 'why' => self::WHY_DISPLAY],

        // Env-only (rule 6): read when the container is built, never from the database.
        'enabled'                                => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'enabled', 'why' => self::WHY_WIRING],
        'environments'                           => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'environments', 'why' => self::WHY_WIRING],
        'async'                                  => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'async', 'why' => self::WHY_WIRING],
        'sampling_rate'                          => ['type' => 'float', 'default' => 1, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'sampling_rate', 'why' => self::WHY_LIMIT],
        'track_sub_requests'                     => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'track_sub_requests', 'why' => self::WHY_WIRING],
        'ignore_routes'                          => ['type' => 'list', 'default' => ['_wdt', '_profiler', 'web_profiler*', 'nowo_http_log_*'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'ignore_routes', 'why' => self::WHY_WIRING],
        'ignore_path_prefixes'                   => ['type' => 'list', 'default' => ['/admin/http-log'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'ignore_path_prefixes', 'why' => self::WHY_WIRING],
        'ignore_default_path_prefixes'           => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'ignore_default_path_prefixes', 'why' => self::WHY_WIRING],
        'ignore_unrouted'                        => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'ignore_unrouted', 'why' => self::WHY_WIRING],
        'capture.request_headers'                => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.request_headers', 'why' => self::WHY_PRIVACY],
        'capture.request_body'                   => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.request_body', 'why' => self::WHY_PRIVACY],
        'capture.response_headers'               => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.response_headers', 'why' => self::WHY_PRIVACY],
        'capture.client_ip'                      => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.client_ip', 'why' => self::WHY_PRIVACY],
        'capture.user'                           => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.user', 'why' => self::WHY_PRIVACY],
        'capture.max_body_bytes'                 => ['type' => 'int', 'default' => 65536, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.max_body_bytes', 'why' => self::WHY_LIMIT],
        'capture.response_body_by_type.html'     => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.response_body_by_type.html', 'why' => self::WHY_PRIVACY],
        'capture.response_body_by_type.json'     => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.response_body_by_type.json', 'why' => self::WHY_PRIVACY],
        'capture.response_body_by_type.soap'     => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.response_body_by_type.soap', 'why' => self::WHY_PRIVACY],
        'capture.response_body_by_type.xml'      => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.response_body_by_type.xml', 'why' => self::WHY_PRIVACY],
        'capture.response_body_by_type.text'     => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.response_body_by_type.text', 'why' => self::WHY_PRIVACY],
        'capture.response_body_by_type.binary'   => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.response_body_by_type.binary', 'why' => self::WHY_PRIVACY],
        'capture.response_body_by_type.other'    => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'capture.response_body_by_type.other', 'why' => self::WHY_PRIVACY],
        'redaction.headers'                      => ['type' => 'list', 'default' => ['Authorization', 'Cookie', 'Set-Cookie', 'X-Api-Key'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'redaction.headers', 'why' => self::WHY_PRIVACY],
        'redaction.query_params'                 => ['type' => 'list', 'default' => ['password', '_password', 'token', '_token', '_csrf_token', 'api_key'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'redaction.query_params', 'why' => self::WHY_PRIVACY],
        'redaction.credential_headers'           => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'redaction.credential_headers', 'why' => self::WHY_PRIVACY],
        'redaction.context_headers'              => ['type' => 'list', 'default' => ['accept', 'accept-language', 'content-type', 'user-agent', 'x-request-id'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'redaction.context_headers', 'why' => self::WHY_PRIVACY],
        'redaction.context_attributes'           => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'redaction.context_attributes', 'why' => self::WHY_PRIVACY],
        'redaction.json_paths'                   => ['type' => 'list', 'default' => ['*.password', '*._password', '*.token', '*._token', '*._csrf_token', '*.value'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'redaction.json_paths', 'why' => self::WHY_PRIVACY],
        'retention.purge_batch_size'             => ['type' => 'int', 'default' => 1000, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'retention.purge_batch_size', 'why' => self::WHY_LIMIT],
        'personal_data.enabled'                  => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'personal_data.enabled', 'why' => self::WHY_PRIVACY],
        'personal_data.export_limit'             => ['type' => 'int', 'default' => 1000, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'personal_data.export_limit', 'why' => self::WHY_LIMIT],
        'personal_data.subject_resolver'         => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'personal_data.subject_resolver', 'why' => self::WHY_WIRING],
        'doctrine.table_name_prefix'             => ['type' => 'string', 'default' => 'nowo_http_log_', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'doctrine.table_name_prefix', 'why' => self::WHY_WIRING],
        'doctrine.table_prefix'                  => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'doctrine.table_prefix', 'why' => self::WHY_WIRING],
        'doctrine.register_mapping'              => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'doctrine.register_mapping', 'why' => self::WHY_WIRING],
        'doctrine.mapping_type'                  => ['type' => 'enum', 'default' => 'attribute', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'doctrine.mapping_type', 'why' => self::WHY_WIRING],
        'doctrine.entity_manager'                => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'doctrine.entity_manager', 'why' => self::WHY_WIRING],
        'export.formats'                         => ['type' => 'map', 'default' => ['csv', 'json'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'export.formats', 'why' => self::WHY_WIRING],
        'export.max_sync_rows'                   => ['type' => 'int', 'default' => 1000, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'export.max_sync_rows', 'why' => self::WHY_LIMIT],
        'export.directory'                       => ['type' => 'string', 'default' => '%kernel.project_dir%/var/http-log/exports', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'export.directory', 'why' => self::WHY_WIRING],
        'export.store'                           => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'export.store', 'why' => self::WHY_WIRING],
        'export.ttl_hours'                       => ['type' => 'int', 'default' => 24, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'export.ttl_hours', 'why' => self::WHY_LIMIT],
        'web_ui.enabled'                         => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.enabled', 'why' => self::WHY_WIRING],
        'web_ui.path_prefix'                     => ['type' => 'string', 'default' => '/admin/http-log', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.path_prefix', 'why' => self::WHY_WIRING],
        'web_ui.icon_set'                        => ['type' => 'string', 'default' => 'bootstrap-icons', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.icon_set', 'why' => self::WHY_UI],
        'web_ui.layout_template'                 => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.layout_template', 'why' => self::WHY_UI],
        'web_ui.css_framework'                   => ['type' => 'enum', 'default' => 'bootstrap5', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_framework', 'why' => self::WHY_UI],
        'web_ui.filter_match'                    => ['type' => 'enum', 'default' => 'contains', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.filter_match', 'why' => self::WHY_LIMIT],
        'web_ui.templates.index'                 => ['type' => 'string', 'default' => '@NowoHttpLogBundle/admin/index.html.twig', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.templates.index', 'why' => self::WHY_UI],
        'web_ui.templates.show'                  => ['type' => 'string', 'default' => '@NowoHttpLogBundle/admin/show.html.twig', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.templates.show', 'why' => self::WHY_UI],
        'web_ui.templates.filter'                => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.templates.filter', 'why' => self::WHY_UI],
        'web_ui.templates.pagination'            => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.templates.pagination', 'why' => self::WHY_UI],
        'web_ui.css_classes.filter'              => ['type' => 'string', 'default' => 'nowo-ui-filter card mb-4', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.filter', 'why' => self::WHY_UI],
        'web_ui.css_classes.filter_body'         => ['type' => 'string', 'default' => 'card-body', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.filter_body', 'why' => self::WHY_UI],
        'web_ui.css_classes.filter_form'         => ['type' => 'string', 'default' => 'nowo-ui-filter-form row g-2 align-items-end', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.filter_form', 'why' => self::WHY_UI],
        'web_ui.css_classes.btn_filter'          => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.btn_filter', 'why' => self::WHY_UI],
        'web_ui.css_classes.results'             => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.results', 'why' => self::WHY_UI],
        'web_ui.css_classes.toolbar'             => ['type' => 'string', 'default' => 'nowo-ui-toolbar d-flex justify-content-between align-items-center mb-3', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.toolbar', 'why' => self::WHY_UI],
        'web_ui.css_classes.summary'             => ['type' => 'string', 'default' => 'nowo-ui-summary mb-0', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.summary', 'why' => self::WHY_UI],
        'web_ui.css_classes.actions'             => ['type' => 'string', 'default' => 'nowo-ui-actions', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.actions', 'why' => self::WHY_UI],
        'web_ui.css_classes.action_form'         => ['type' => 'string', 'default' => 'd-inline', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.action_form', 'why' => self::WHY_UI],
        'web_ui.css_classes.action_form_gap'     => ['type' => 'string', 'default' => 'ms-1', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.action_form_gap', 'why' => self::WHY_UI],
        'web_ui.css_classes.btn_export'          => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.btn_export', 'why' => self::WHY_UI],
        'web_ui.css_classes.btn_purge'           => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.btn_purge', 'why' => self::WHY_UI],
        'web_ui.css_classes.table_wrapper'       => ['type' => 'string', 'default' => 'nowo-ui-table-wrap table-responsive', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.table_wrapper', 'why' => self::WHY_UI],
        'web_ui.css_classes.table'               => ['type' => 'string', 'default' => 'table table-striped table-sm nowo-ui-table', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.table', 'why' => self::WHY_UI],
        'web_ui.css_classes.table_head_row'      => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.table_head_row', 'why' => self::WHY_UI],
        'web_ui.css_classes.table_head_cell'     => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.table_head_cell', 'why' => self::WHY_UI],
        'web_ui.css_classes.table_row'           => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.table_row', 'why' => self::WHY_UI],
        'web_ui.css_classes.table_cell'          => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.table_cell', 'why' => self::WHY_UI],
        'web_ui.css_classes.method_badge'        => ['type' => 'string', 'default' => 'badge bg-secondary', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.method_badge', 'why' => self::WHY_UI],
        'web_ui.css_classes.path_cell'           => ['type' => 'string', 'default' => 'text-truncate', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.path_cell', 'why' => self::WHY_UI],
        'web_ui.css_classes.row_actions'         => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.row_actions', 'why' => self::WHY_UI],
        'web_ui.css_classes.btn_view'            => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.btn_view', 'why' => self::WHY_UI],
        'web_ui.css_classes.empty_cell'          => ['type' => 'string', 'default' => 'text-muted', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.empty_cell', 'why' => self::WHY_UI],
        'web_ui.css_classes.pagination'          => ['type' => 'string', 'default' => 'nowo-ui-pagination mt-3', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.pagination', 'why' => self::WHY_UI],
        'web_ui.css_classes.pagination_list'     => ['type' => 'string', 'default' => 'pagination', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.pagination_list', 'why' => self::WHY_UI],
        'web_ui.css_classes.page_item'           => ['type' => 'string', 'default' => 'page-item', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.page_item', 'why' => self::WHY_UI],
        'web_ui.css_classes.page_link'           => ['type' => 'string', 'default' => 'page-link', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.page_link', 'why' => self::WHY_UI],
        'web_ui.css_classes.show'                => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.show', 'why' => self::WHY_UI],
        'web_ui.css_classes.back'                => ['type' => 'string', 'default' => 'nowo-ui-back mb-3', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.back', 'why' => self::WHY_UI],
        'web_ui.css_classes.back_link'           => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.back_link', 'why' => self::WHY_UI],
        'web_ui.css_classes.details'             => ['type' => 'string', 'default' => 'row nowo-ui-details', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.details', 'why' => self::WHY_UI],
        'web_ui.css_classes.detail_term'         => ['type' => 'string', 'default' => 'col-sm-3', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.detail_term', 'why' => self::WHY_UI],
        'web_ui.css_classes.detail_value'        => ['type' => 'string', 'default' => 'col-sm-9', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.detail_value', 'why' => self::WHY_UI],
        'web_ui.css_classes.section_title'       => ['type' => 'string', 'default' => 'h5 nowo-ui-section-title', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.section_title', 'why' => self::WHY_UI],
        'web_ui.css_classes.code'                => ['type' => 'string', 'default' => 'nowo-ui-code bg-light p-3', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.code', 'why' => self::WHY_UI],
        'web_ui.css_classes.delete_form'         => ['type' => 'string', 'default' => 'mt-4', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.delete_form', 'why' => self::WHY_UI],
        'web_ui.css_classes.btn_delete'          => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.css_classes.btn_delete', 'why' => self::WHY_UI],
        'web_ui.attributes.*'                    => ['type' => 'map', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.attributes.*', 'why' => self::WHY_UI],
        'web_ui.ui_kit_stylesheet'               => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.ui_kit_stylesheet', 'why' => self::WHY_UI],
        'web_ui.header_actions'                  => ['type' => 'enum', 'default' => 'toolbar', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.header_actions', 'why' => self::WHY_UI],
        'web_ui.filter_actions'                  => ['type' => 'enum', 'default' => 'scaffold', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.filter_actions', 'why' => self::WHY_UI],
        'web_ui.header_actions_in_layout'        => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.header_actions_in_layout', 'why' => self::WHY_UI],
        'web_ui.confirm_attributes'              => ['type' => 'map', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.confirm_attributes', 'why' => self::WHY_UI],
        'web_ui.ui_kit_row_actions'              => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.ui_kit_row_actions', 'why' => self::WHY_UI],
        'channels.*.path_prefixes'               => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.*.path_prefixes', 'why' => self::WHY_WIRING],
        'channels.*.routes'                      => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.*.routes', 'why' => self::WHY_WIRING],
        'channels.*.exclude_path_prefixes'       => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.*.exclude_path_prefixes', 'why' => self::WHY_WIRING],
        'channels.*.exclude_routes'              => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.*.exclude_routes', 'why' => self::WHY_WIRING],
        'channels.*.sampling_rate'               => ['type' => 'float', 'default' => 1, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.*.sampling_rate', 'why' => self::WHY_LIMIT],
        'channels.*.error_status_min'            => ['type' => 'int', 'default' => 400, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.*.error_status_min', 'why' => self::WHY_LIMIT],
        'channels.*.retention_days'              => ['type' => 'int|null', 'default' => 30, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.*.retention_days', 'why' => self::WHY_RETENTION],
        'channels.*.client_ip'                   => ['type' => 'enum', 'default' => 'truncated', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.*.client_ip', 'why' => self::WHY_PRIVACY],
        'channels.*.user'                        => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.*.user', 'why' => self::WHY_PRIVACY],
        'channels.*.rollup'                      => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.*.rollup', 'why' => self::WHY_WIRING],
        'channels.*.actor'                       => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.*.actor', 'why' => self::WHY_PRIVACY],
        'outbound.enabled'                       => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.enabled', 'why' => self::WHY_WIRING],
        'outbound.clients'                       => ['type' => 'list', 'default' => ['*'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.clients', 'why' => self::WHY_WIRING],
        'outbound.exclude_clients'               => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.exclude_clients', 'why' => self::WHY_WIRING],
        'outbound.sampling_rate'                 => ['type' => 'float', 'default' => 1, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.sampling_rate', 'why' => self::WHY_LIMIT],
        'outbound.retention_days'                => ['type' => 'int|null', 'default' => 30, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.retention_days', 'why' => self::WHY_RETENTION],
        'outbound.record_unmapped'               => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.record_unmapped', 'why' => self::WHY_WIRING],
        'outbound.default_path_depth'            => ['type' => 'int', 'default' => 2, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.default_path_depth', 'why' => self::WHY_LIMIT],
        'outbound.path_words'                    => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.path_words', 'why' => self::WHY_WIRING],
        'outbound.exclude_hosts'                 => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.exclude_hosts', 'why' => self::WHY_WIRING],
        'outbound.actor'                         => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.actor', 'why' => self::WHY_PRIVACY],
        'outbound.decoration_priority'           => ['type' => 'int', 'default' => -1024, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.decoration_priority', 'why' => self::WHY_WIRING],
        'outbound.providers.*.clients'           => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.providers.*.clients', 'why' => self::WHY_WIRING],
        'outbound.providers.*.hosts'             => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.providers.*.hosts', 'why' => self::WHY_WIRING],
        'outbound.providers.*.path_templates'    => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.providers.*.path_templates', 'why' => self::WHY_WIRING],
        'outbound.providers.*.path_depth'        => ['type' => 'int', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.providers.*.path_depth', 'why' => self::WHY_WIRING],
        'outbound.providers.*.per_call'          => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.providers.*.per_call', 'why' => self::WHY_WIRING],
        'outbound.providers.*.rollup'            => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.providers.*.rollup', 'why' => self::WHY_WIRING],
        'outbound.providers.*.error_code.paths'  => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.providers.*.error_code.paths', 'why' => self::WHY_WIRING],
        'outbound.providers.*.error_code.prefix' => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'outbound.providers.*.error_code.prefix', 'why' => self::WHY_WIRING],
        'mailer.enabled'                         => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'mailer.enabled', 'why' => self::WHY_WIRING],
        'mailer.retention_days'                  => ['type' => 'int|null', 'default' => 30, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'mailer.retention_days', 'why' => self::WHY_RETENTION],
        'mailer.providers.*.schemes'             => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'mailer.providers.*.schemes', 'why' => self::WHY_WIRING],
        'mailer.rollup'                          => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'mailer.rollup', 'why' => self::WHY_WIRING],
        'rollup.enabled'                         => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'rollup.enabled', 'why' => self::WHY_WIRING],
        'rollup.retention_months'                => ['type' => 'int|null', 'default' => 13, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'rollup.retention_months', 'why' => self::WHY_RETENTION],
        'rollup.dedupe_days'                     => ['type' => 'int', 'default' => 7, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'rollup.dedupe_days', 'why' => self::WHY_LIMIT],
        'rollup.web'                             => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'rollup.web', 'why' => self::WHY_WIRING],
        'rollup.feature'                         => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'rollup.feature', 'why' => self::WHY_WIRING],
        'correlation.use_provider'               => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'correlation.use_provider', 'why' => self::WHY_WIRING],
        'correlation.columns'                    => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'correlation.columns', 'why' => self::WHY_WIRING],
        'correlation.upstream_headers'           => ['type' => 'list', 'default' => ['X-Request-Id', 'X-Correlation-Id', 'traceparent'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'correlation.upstream_headers', 'why' => self::WHY_WIRING],
        'row_keys.columns'                       => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'row_keys.columns', 'why' => self::WHY_WIRING],
        'messenger.middleware'                   => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'messenger.middleware', 'why' => self::WHY_WIRING],
        'messenger.propagate_tenant'             => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'messenger.propagate_tenant', 'why' => self::WHY_WIRING],
        'messenger.propagate_row_keys'           => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'messenger.propagate_row_keys', 'why' => self::WHY_WIRING],
        'conflict_response.status'               => ['type' => 'int', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'conflict_response.status', 'why' => self::WHY_SECURITY],
        'conflict_response.retry_after'          => ['type' => 'int', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'conflict_response.retry_after', 'why' => self::WHY_LIMIT],
        'conflict_response.commit_tracking'      => ['type' => 'enum', 'default' => 'off', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'conflict_response.commit_tracking', 'why' => self::WHY_WIRING],
        'security.access_roles'                  => ['type' => 'list', 'default' => ['ROLE_ADMIN'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'security.access_roles', 'why' => self::WHY_SECURITY],
        'security.access_checker'                => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'security.access_checker', 'why' => self::WHY_SECURITY],
        'security.allow_unauthenticated'         => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'security.allow_unauthenticated', 'why' => self::WHY_SECURITY],
        'runtime_settings.source'                => ['type' => 'enum', 'default' => 'config', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'runtime_settings.source', 'why' => self::WHY_WIRING],
    ];

    /**
     * Every declared setting.
     *
     * @return array<string, array{type: string, default: array<mixed>|bool|float|int|string|null, secret: bool, env_only: bool, source: string, config: string, why: string}>
     */
    public static function settings(): array
    {
        return self::SETTINGS;
    }

    /**
     * Keys (Instance Settings field names) of the settings the port serves.
     *
     * @return list<string>
     */
    public static function runtimeKeys(): array
    {
        $keys = [];
        foreach (self::SETTINGS as $key => $setting) {
            if ($setting['source'] === self::SOURCE_PORT) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
