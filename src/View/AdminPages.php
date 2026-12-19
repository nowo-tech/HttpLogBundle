<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\View;

use DateTimeImmutable;
use Nowo\HttpLogBundle\DependencyInjection\LegacyThemeBridge;
use Nowo\HttpLogBundle\Entity\HttpLogEntry;
use Nowo\HttpLogBundle\Enum\ExportFormat;
use Nowo\HttpLogBundle\Model\HttpLogListCursor;
use Nowo\HttpLogBundle\Model\HttpLogListRow;
use Nowo\HttpLogBundle\Service\ExportFileStore;
use Nowo\UiKitBundle\View\Action;
use Nowo\UiKitBundle\View\Column;
use Nowo\UiKitBundle\View\Confirm;
use Nowo\UiKitBundle\View\Crumb;
use Nowo\UiKitBundle\View\DetailItem;
use Nowo\UiKitBundle\View\DetailSection;
use Nowo\UiKitBundle\View\EmptyState;
use Nowo\UiKitBundle\View\FilterField;
use Nowo\UiKitBundle\View\Label;
use Nowo\UiKitBundle\View\ListPage;
use Nowo\UiKitBundle\View\PageHeader;
use Nowo\UiKitBundle\View\Pagination;
use Nowo\UiKitBundle\View\ShowPage;
use Nowo\UiKitBundle\View\Table;
use Symfony\Component\Form\FormView;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function array_filter;
use function array_is_list;
use function array_map;
use function implode;
use function is_array;
use function is_bool;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function json_last_error;
use function ltrim;
use function number_format;
use function sprintf;
use function str_starts_with;
use function strtoupper;

use const JSON_ERROR_NONE;
use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Builds the UiKit view models of the admin pages (REQ-UI-003): the list page (`admin/index.html.twig`, list
 * scaffold) and the entry page (`admin/show.html.twig`, show scaffold). Plain data in, immutable view models out —
 * no request or session state is kept (worker safe); the controller passes the forms and the permissions. Export,
 * purge and delete are `FormView`-backed actions (UiKit 2.1 prints their hidden fields — CSRF token, export format
 * and criteria — on every render, also through a host page_header override).
 */
final readonly class AdminPages
{
    public const DOMAIN = LegacyThemeBridge::BUNDLE;

    /** `web_ui.header_actions`: one toolbar button per action (the 1.24 output, default). */
    public const HEADER_ACTIONS_TOOLBAR = 'toolbar';

    /** `web_ui.header_actions`: UiKit split header (square "more" menu, destructive Purge last). */
    public const HEADER_ACTIONS_SPLIT = 'split';

    /** `web_ui.filter_actions`: the filter row of the UiKit list scaffold (default). */
    public const FILTER_ACTIONS_SCAFFOLD = 'scaffold';

    /** `web_ui.filter_actions`: a UiKit filter bar with the `_filter_actions` partial. */
    public const FILTER_ACTIONS_FILTER_BAR = 'filter_bar';

    /**
     * @param array<string, mixed> $webUi processed `nowo_http_log.web_ui` (layout_template, deprecated attributes)
     */
    public function __construct(
        private UrlGeneratorInterface $urls,
        private array $webUi = [],
        // HL-1: the usage columns are mapped (outbound or mailer capture enabled)
        private bool $usageColumns = false,
        // a provider configures outbound error_code (the error_code column is mapped)
        private bool $errorCodeColumn = false,
        // 1.27: correlation.columns maps correlation_id and upstream_id
        private bool $correlationColumns = false,
        // 1.30: row_keys.columns maps feature, path_template and actor (usage rows)
        private bool $rowKeyColumns = false,
    ) {
    }

    /**
     * @param iterable<HttpLogEntry|HttpLogListRow> $entries rows of the current page (1.17: the list projection; entries still render)
     * @param array<string, FormView> $exportForms export format (csv, json) => CSRF form with the criteria (only enabled formats)
     * @param list<array{name: string, format: ExportFormat, size: int, createdAt: DateTimeImmutable}> $downloads finished
     *                                                                                                            background exports ({@see ExportFileStore::ready()}), offered as header actions
     * @param bool $totalCapped more entries match than the list pages through: the count shows "N+"
     * @param HttpLogListCursor|null $cursor keyset position of this page, carried by the page links (`?cursor=`)
     */
    public function listPage(
        iterable $entries,
        int $total,
        int $page,
        int $pageSize,
        FormView $filters,
        array $exportForms,
        FormView $purgeForm,
        bool $filtered = false,
        bool $canExport = true,
        bool $canPurge = true,
        array $downloads = [],
        bool $totalCapped = false,
        ?HttpLogListCursor $cursor = null,
    ): ListPage {
        $mode    = $this->headerActionsMode();
        $actions = $this->headerActions($exportForms, $purgeForm, $canExport, $canPurge, $downloads);

        $columns = [
            new Column('id', $this->label('admin.column.id'), required: true),
            new Column('createdAt', $this->label('admin.column.created_at'), priority: 2),
            new Column('method', $this->label('admin.column.method'), required: true),
            new Column('path', $this->label('admin.column.path'), required: true),
            new Column('statusCode', $this->label('admin.column.status'), required: true),
            new Column('durationMs', $this->label('admin.column.duration'), align: 'end', priority: 2),
            new Column('clientIp', $this->label('admin.column.client_ip'), priority: 3),
        ];
        $filterFields = [
            'q'               => new FilterField('q', width: 'lg'),
            'method'          => new FilterField('method', width: 'xs'),
            'statusCode'      => new FilterField('statusCode', width: 'xs'),
            'clientIp'        => new FilterField('clientIp', width: 'sm'),
            'path'            => new FilterField('path', width: 'lg'),
            'routeName'       => new FilterField('routeName', width: 'md'),
            'bodyContentType' => new FilterField('bodyContentType', width: 'sm'),
            'createdFrom'     => new FilterField('createdFrom', width: 'md'),
            'createdTo'       => new FilterField('createdTo', width: 'md'),
        ];
        if ($this->correlationColumns) {
            $filterFields += [
                'correlationId' => new FilterField('correlationId', width: 'md'),
                'upstreamId'    => new FilterField('upstreamId', width: 'md'),
            ];
        }
        if ($this->usageColumns) {
            $columns[] = new Column('channel', $this->label('admin.column.channel'), priority: 2);
            $columns[] = new Column('provider', $this->label('admin.column.provider'), priority: 2);
            $filterFields += [
                'channel'        => new FilterField('channel', width: 'sm'),
                'provider'       => new FilterField('provider', width: 'sm'),
                'tenantKey'      => new FilterField('tenantKey', width: 'md'),
                'projectKey'     => new FilterField('projectKey', width: 'md'),
                'credentialKind' => new FilterField('credentialKind', width: 'sm'),
            ];
            if ($this->errorCodeColumn) {
                $columns[]                 = new Column('errorCode', $this->label('admin.column.error_code'), priority: 2);
                $filterFields['errorCode'] = new FilterField('errorCode', width: 'md');
            }
            if ($this->rowKeyColumns) {
                // 1.30: exact match (the form adds the fields with row_keys)
                $filterFields['feature'] = new FilterField('feature', width: 'md');
                $filterFields['actor']   = new FilterField('actor', width: 'sm');
            }
        }

        return new ListPage(
            new PageHeader(
                $this->label('admin.index.title'),
                $this->label('admin.index.total', ['%count%' => $totalCapped ? $total . '+' : $total]),
                $actions,
                actionsLayout: $mode === self::HEADER_ACTIONS_SPLIT ? 'split' : 'toolbar',
            ),
            $columns,
            $entries,
            $filters,
            fn (HttpLogEntry|HttpLogListRow $entry): array => [
                Action::view($this->urls->generate('nowo_http_log_admin_show', ['id' => $entry->getId()]), $this->label('admin.action.view')),
            ],
            // the page links carry this page's keyset position (a stale ?cursor= of the request is replaced)
            new Pagination($page, $pageSize, $total, route: 'nowo_http_log_admin_index', query: [HttpLogListCursor::PARAM => $cursor?->toString()]),
            new EmptyState($this->label('admin.index.empty')),
            $filtered ? $this->urls->generate('nowo_http_log_admin_index') : null,
            bundle: LegacyThemeBridge::BUNDLE,
            layout: $this->layout(),
            attributes: ['data-testid' => 'http-log-list'] + LegacyThemeBridge::pageAttributes($this->webUi, 'results'),
            filterFields: $filterFields,
            filtersSubmit: new Action('filter', $this->label('admin.action.filter')),
        );
    }

    /**
     * The header actions of the list page (`page.header.actions`): export per enabled format, downloads of finished
     * background exports and purge last (UiKit confirm dialog).
     *
     * @param array<string, FormView> $exportForms
     * @param list<array{name: string, format: ExportFormat, size: int, createdAt: DateTimeImmutable}> $downloads
     *
     * @return list<Action>
     */
    public function headerActions(array $exportForms, FormView $purgeForm, bool $canExport = true, bool $canPurge = true, array $downloads = []): array
    {
        $exportUrl = $this->urls->generate('nowo_http_log_admin_export');
        $purgeUrl  = $this->urls->generate('nowo_http_log_admin_purge');

        $actions = [];
        foreach ($exportForms as $format => $form) {
            // the export form posts its hidden fields: CSRF token, format and the current criteria.
            $actions[] = new Action(
                'export',
                $this->label('admin.action.export_' . $format),
                href: $exportUrl,
                method: 'POST',
                form: $form,
                visible: $canExport,
            );
        }
        foreach ($downloads as $download) {
            $actions[] = new Action(
                'export',
                $this->label('admin.action.download_export', [
                    '%format%' => strtoupper($download['format']->value),
                    '%date%'   => $download['createdAt']->format('Y-m-d H:i'),
                ]),
                href: $this->urls->generate('nowo_http_log_admin_export_download', ['name' => $download['name']]),
                visible: $canExport,
            );
        }
        $actions[] = new Action(
            'delete',
            $this->label('admin.action.purge'),
            href: $purgeUrl,
            method: 'POST',
            confirm: new Confirm($this->label('admin.action.purge'), $this->label('admin.purge.confirm'), $this->label('admin.action.purge')),
            form: $purgeForm,
            visible: $canPurge,
        );

        return $actions;
    }

    /** `web_ui.header_actions` (toolbar when unset or unknown). */
    public function headerActionsMode(): string
    {
        $mode = $this->webUi['header_actions'] ?? self::HEADER_ACTIONS_TOOLBAR;

        return $mode === self::HEADER_ACTIONS_SPLIT ? $mode : self::HEADER_ACTIONS_TOOLBAR;
    }

    /** `web_ui.filter_actions` (scaffold when unset or unknown). */
    public function filterActionsMode(): string
    {
        return ($this->webUi['filter_actions'] ?? self::FILTER_ACTIONS_SCAFFOLD) === self::FILTER_ACTIONS_FILTER_BAR ? self::FILTER_ACTIONS_FILTER_BAR : self::FILTER_ACTIONS_SCAFFOLD;
    }

    public function showPage(HttpLogEntry $entry, FormView $deleteForm, bool $canPurge = true): ShowPage
    {
        $indexUrl  = $this->urls->generate('nowo_http_log_admin_index');
        $deleteUrl = $this->urls->generate('nowo_http_log_admin_delete', ['id' => $entry->getId()]);
        $title     = $this->label('admin.show.title', ['%id%' => (int) $entry->getId()]);

        return new ShowPage(
            new PageHeader(
                $title,
                null,
                [
                    new Action('prev', $this->label('admin.action.back'), href: $indexUrl),
                    new Action(
                        'delete',
                        $this->label('admin.action.delete'),
                        href: $deleteUrl,
                        method: 'POST',
                        confirm: new Confirm($this->label('admin.action.delete'), $this->label('admin.delete.confirm'), $this->label('admin.action.delete')),
                        form: $deleteForm,
                        visible: $canPurge,
                    ),
                ],
                [new Crumb($this->label('admin.index.title'), $indexUrl), new Crumb($title)],
            ),
            [new DetailSection(null, $this->detailItems($entry), 'http-log-entry')],
            bundle: LegacyThemeBridge::BUNDLE,
            layout: $this->layout(),
            attributes: ['data-testid' => 'http-log-show'] + LegacyThemeBridge::pageAttributes($this->webUi, 'show'),
        );
    }

    /**
     * Request / response summary of the entry page (payloads: name / value tables and code sections in the template, see payload()).
     *
     * @return list<DetailItem>
     */
    private function detailItems(HttpLogEntry $entry): array
    {
        $contentType = (string) $entry->getContentType();
        $bodyType    = (string) $entry->getBodyContentType();

        $items = [
            new DetailItem($this->label('admin.column.id'), $entry->getId()),
            new DetailItem($this->label('admin.field.request_id'), $entry->getRequestId()),
            ...($this->correlationColumns ? [
                new DetailItem($this->label('admin.field.correlation_id'), $entry->getCorrelationId()),
                new DetailItem($this->label('admin.field.upstream_id'), $entry->getUpstreamId()),
            ] : []),
            new DetailItem($this->label('admin.column.created_at'), $entry->getCreatedAt()->format('Y-m-d H:i:s')),
            new DetailItem($this->label('admin.column.method'), $entry->getMethod()),
            new DetailItem($this->label('admin.field.url'), $this->entryUrl($entry)),
            new DetailItem($this->label('admin.field.route'), $entry->getRouteName()),
            new DetailItem($this->label('admin.column.status'), $entry->getStatusCode()),
            new DetailItem($this->label('admin.column.duration'), $entry->getDurationMs() === null ? null : number_format($entry->getDurationMs(), 2) . ' ms'),
            new DetailItem($this->label('admin.column.client_ip'), $entry->getClientIp()),
            new DetailItem($this->label('admin.field.user'), $entry->getUserIdentifier()),
            new DetailItem($this->label('admin.field.content_type'), $contentType === '' || $bodyType === '' ? $contentType . $bodyType : sprintf('%s (%s)', $contentType, $bodyType)),
        ];
        if (!$this->usageColumns) {
            return $items;
        }

        // HL-1 allowlisted usage fields (outbound / mailer rows have no headers, bodies or query string).
        $credential = $entry->getCredentialKind() === null ? null : $entry->getCredentialKind() . ($entry->getCredentialId() === null ? '' : ':' . $entry->getCredentialId());

        $errorCode = $this->errorCodeColumn ? [new DetailItem($this->label('admin.column.error_code'), $entry->getErrorCode())] : [];
        $rowKeys   = $this->rowKeyColumns ? [
            new DetailItem($this->label('admin.field.feature'), $entry->getFeature()),
            new DetailItem($this->label('admin.field.path_template'), $entry->getPathTemplate()),
            new DetailItem($this->label('admin.field.actor'), $entry->getActor()),
        ] : [];

        return [
            ...$items,
            new DetailItem($this->label('admin.column.channel'), $entry->getChannel() ?? 'web'),
            new DetailItem($this->label('admin.column.provider'), $entry->getProvider()),
            new DetailItem($this->label('admin.field.error_kind'), $entry->getErrorKind()),
            ...$errorCode,
            new DetailItem($this->label('admin.field.retry_count'), $entry->getRetryCount()),
            new DetailItem($this->label('admin.field.response_bytes'), $entry->getResponseBytes()),
            new DetailItem($this->label('admin.field.tenant_key'), $entry->getTenantKey()),
            new DetailItem($this->label('admin.field.project_key'), $entry->getProjectKey()),
            new DetailItem($this->label('admin.field.credential'), $credential),
            new DetailItem($this->label('admin.field.messenger_message_id'), $entry->getMessengerMessageId()),
            new DetailItem($this->label('admin.field.external_message_id'), $entry->getExternalMessageId()),
            ...$rowKeys,
        ];
    }

    /**
     * Display data of the payload sections of the entry page: headers and query parameters as name / value rows
     * (list values joined with ", "; redacted values flagged, never revealed), bodies pretty-printed when they are
     * complete JSON documents (anything else — truncated, form data, HTML — as stored).
     *
     * @return array{
     *     query_params: list<array{name: string, value: string, redacted: bool}>,
     *     request_headers: list<array{name: string, value: string, redacted: bool}>,
     *     response_headers: list<array{name: string, value: string, redacted: bool}>,
     *     request_body: string|null,
     *     response_body: string|null,
     *     tables: array{query_params: Table, request_headers: Table, response_headers: Table}
     * }
     *
     * `tables` (UiKit 2.2): the name / value rows as {@see Table} view models, rendered by the UiKit `table` partial.
     */
    public function payload(HttpLogEntry $entry): array
    {
        $queryParams     = self::keyValueRows($entry->getQueryParams() ?? []);
        $requestHeaders  = self::keyValueRows($entry->getRequestHeaders() ?? []);
        $responseHeaders = self::keyValueRows($entry->getResponseHeaders() ?? []);

        return [
            'query_params'     => $queryParams,
            'request_headers'  => $requestHeaders,
            'response_headers' => $responseHeaders,
            'request_body'     => self::formatBody($entry->getRequestBody()),
            'response_body'    => self::formatBody($entry->getResponseBody()),
            'tables'           => [
                'query_params'     => $this->keyValueTable($queryParams, 'admin.field.query_params'),
                'request_headers'  => $this->keyValueTable($requestHeaders, 'admin.field.request_headers'),
                'response_headers' => $this->keyValueTable($responseHeaders, 'admin.field.response_headers'),
            ],
        ];
    }

    /**
     * Name / value table of one payload section (UiKit `table` partial, no card mode: the values wrap). The section
     * title is the table's accessible name.
     *
     * @param list<array{name: string, value: string, redacted: bool}> $rows
     */
    public function keyValueTable(array $rows, string $titleKey): Table
    {
        return new Table(
            columns: [
                new Column('name', $this->label('admin.field.name'), class: 'nowo-http-log-kv__name'),
                new Column('value', $this->label('admin.field.value'), class: 'nowo-http-log-kv__value'),
            ],
            rows: $rows,
            responsive: 'scroll',
            bundle: LegacyThemeBridge::BUNDLE,
            label: $this->label($titleKey),
        );
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<array{name: string, value: string, redacted: bool}>
     */
    public static function keyValueRows(array $values): array
    {
        $rows = [];
        foreach ($values as $name => $value) {
            $redacted = is_string($value) && str_starts_with($value, '[REDACTED');
            $rows[]   = ['name' => (string) $name, 'value' => self::scalarText($value), 'redacted' => $redacted];
        }

        return $rows;
    }

    /** Complete JSON documents pretty-printed (slashes and unicode unescaped); any other body unchanged. */
    public static function formatBody(?string $body): ?string
    {
        if ($body === null || $body === '') {
            return $body;
        }
        $trimmed = ltrim($body);
        if (!str_starts_with($trimmed, '{') && !str_starts_with($trimmed, '[')) {
            return $body;
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
            return $body;
        }

        return (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function scalarText(mixed $value): string
    {
        if (is_array($value)) {
            if (array_is_list($value) && array_filter($value, static fn (mixed $v): bool => !is_scalar($v) && $v !== null) === []) {
                return implode(', ', array_map(self::scalarText(...), $value));
            }

            return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return match (true) {
            $value === null   => '',
            is_bool($value)   => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default           => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
    }

    /**
     * scheme://host[:port]path — the recorder stores the host with its port when the request used a non-default one;
     * the (redacted) query parameters have their own section.
     */
    private function entryUrl(HttpLogEntry $entry): string
    {
        return sprintf('%s://%s%s', $entry->getScheme(), $entry->getHost(), $entry->getPath());
    }

    /**
     * @param array<string, int|string> $params
     */
    private function label(string $key, array $params = []): Label
    {
        return new Label($key, self::DOMAIN, $params);
    }

    /** `web_ui.layout_template`; null = the UiKit admin layout (nowo_ui_kit.layouts.admin). */
    private function layout(): ?string
    {
        $layout = $this->webUi['layout_template'] ?? null;

        return is_string($layout) && $layout !== '' ? $layout : null;
    }
}
