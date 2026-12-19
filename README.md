# Http Log Bundle

[![CI](https://github.com/nowo-tech/HttpLogBundle/actions/workflows/ci.yml/badge.svg)](https://github.com/nowo-tech/HttpLogBundle/actions/workflows/ci.yml) [![Packagist Version](https://img.shields.io/packagist/v/nowo-tech/http-log-bundle.svg?style=flat)](https://packagist.org/packages/nowo-tech/http-log-bundle) [![Packagist Downloads](https://img.shields.io/packagist/dt/nowo-tech/http-log-bundle.svg)](https://packagist.org/packages/nowo-tech/http-log-bundle) [![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE) [![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php)](https://php.net) [![Symfony](https://img.shields.io/badge/Symfony-7.4%2B%20%7C%208.x-000000?logo=symfony)](https://symfony.com) [![GitHub stars](https://img.shields.io/github/stars/nowo-tech/HttpLogBundle.svg?style=social&label=Star)](https://github.com/nowo-tech/HttpLogBundle) [![Coverage](https://img.shields.io/badge/Coverage-100%25-brightgreen)](#tests-and-coverage)

> ⭐ **Found this useful?** Give it a star on GitHub! It helps us maintain and improve the project.

**Symfony bundle that intercepts HTTP requests and responses**, stores them with configurable body policies by content type, redaction, and a **secured admin UI** with filter, export (CSV/JSON), and purge/retention — with optional **Messenger** async persistence.

> 📋 **Compatible with Symfony 7.4+ and 8.x** (PHP 8.2+)

![FrankenPHP Friendly Worker Mode](docs/images/frankenphp-friendly.png)

This bundle is **FrankenPHP worker mode friendly** (including without kernel reset between requests — see [FRANKENPHP-WORKER-AUDIT.md](docs/FRANKENPHP-WORKER-AUDIT.md)).

<table>
  <tr>
    <td align="center" width="33%">
      <img src="docs/images/demo/admin-list.webp" alt="HTTP Log Entries list: filters (method, route, status, client IP, path, body type, date range, search), rows with method and status badges, duration and client IP, Export CSV / Export JSON / Purge actions, Symfony profiler toolbar" />
      <br /><sub>Captured traffic — filters, status badges, export and purge</sub>
    </td>
    <td align="center" width="33%">
      <img src="docs/images/demo/admin-show.webp" alt="HTTP log entry of a JSON POST: request metadata, redacted request headers, response headers, request and response bodies" />
      <br /><sub>Entry detail — redacted headers and JSON bodies</sub>
    </td>
    <td align="center" width="33%">
      <img src="docs/images/demo/admin-delete-confirm.webp" alt="HTTP log entry with the UiKit delete confirm dialog open" />
      <br /><sub>Delete through the UiKit confirm dialog</sub>
    </td>
  </tr>
</table>

## What is this?

Http Log Bundle captures each HTTP exchange on kernel terminate, classifies response bodies (html, json, soap, xml, text, binary, other), applies redaction rules, and persists to Doctrine. Operators browse logs at **`/admin/http-log`**, export filtered results, and purge by retention policy.

## Features

- ✅ Kernel subscriber capture with sampling, environment filter, and sub-request toggle
- ✅ Body policy by content type with `max_body_bytes` truncation
- ✅ Redaction for headers, query parameters, and JSON paths
- ✅ Doctrine entity `HttpLogEntry` with indexes for filter queries
- ✅ Secured admin UI (filter, detail, export, purge) — REQ-UI-002
- ✅ Admin pages on the UiKit 2.1 page contract (REQ-UI-003): list / show scaffolds, themed once through `nowo_ui_kit.theme` ([TEMPLATES](docs/TEMPLATES.md), [USAGE](docs/USAGE.md#customising-the-admin-pages))
- ✅ CLI: `nowo:http-log:export`, `nowo:http-log:purge`
- ✅ Messenger async: persist, export, purge handlers
- ✅ Ignore routes (`fnmatch`) and path prefixes (admin UI excluded by default)
- ✅ Symfony Flex recipe and FrankenPHP demo (`demo/symfony8`)
- ✅ Standard Symfony hosts zero-config; DDD / hexagonal hosts through framework-free ports and value objects ([Standard host](docs/USAGE.md#standard-symfony-host), [DDD host](docs/USAGE.md#ddd--hexagonal-host))
- ✅ Correlation ids (1.27, [nowo-tech/correlation-contract](https://github.com/nowo-tech/correlation-contract)): correlation id from the host's `CorrelationIdProviderInterface` (`request_id` stays HttpLog's own unique id); opt-in `correlation_id` / `upstream_id` columns (trusted proxies only) to find a request with its outbound calls and mails ([CONFIGURATION](docs/CONFIGURATION.md#correlation))
- ✅ Feature, path template and actor (1.30, opt-in): host keys on outbound and named-channel rows (`row_keys.columns`); the actor (user id) is personal data, stored only by a channel with `actor: true` and covered by the GDPR erasure, export and retention ([USAGE](docs/USAGE.md#feature-path-template-and-actor-130))
- ✅ GitHub Spec Kit baseline and 100% coverage target on `src/`


## Quick start

```bash
composer require nowo-tech/http-log-bundle
```

```yaml
# config/packages/nowo_http_log.yaml
nowo_http_log:
    capture:
        response_body_by_type:
            json: true
    security:
        access_roles:
            - ROLE_ADMIN
```

```bash
php bin/console doctrine:schema:update --force
# Configure symfony/messenger when async: true (default)
```

Admin UI: **`/admin/http-log`** (requires `ROLE_ADMIN` by default).

Correlation (1.27, optional): register your `Nowo\CorrelationContract\CorrelationIdProviderInterface` service and
HttpLog uses its id as the correlation id of the rows (`request_id` stays HttpLog's own unique id); add
`correlation.columns: true` (and its migration, see [UPGRADING](docs/UPGRADING.md#to-1270)) to store and filter
`correlation_id` / `upstream_id`:

```yaml
nowo_http_log:
    correlation:
        use_provider: true   # default
        columns: true        # opt-in, needs the migration
```

## Development

```bash
make up
make test
make -C demo/symfony8 up
make demo-smoke
make -C demo/symfony8 test-e2e          # Playwright e2e (REQ-DEMO-013)
make -C demo/symfony8 demo-screenshots  # refresh docs/images/demo/*.webp
```

## Documentation

- [Installation](docs/INSTALLATION.md)
- [Configuration](docs/CONFIGURATION.md)
- [Usage](docs/USAGE.md)
- [Contributing](docs/CONTRIBUTING.md)
- [Code of Conduct](CODE_OF_CONDUCT.md)
- [Changelog](docs/CHANGELOG.md)
- [Upgrading](docs/UPGRADING.md)
- [Release](docs/RELEASE.md)
- [Security](docs/SECURITY.md)
- [Engram](docs/ENGRAM.md)
- [Spec-driven development](docs/SPEC-DRIVEN-DEVELOPMENT.md)
- [GitHub Spec Kit](docs/SPEC-KIT.md)

### Additional documentation

- [PSR evaluation (REQ-CS-007)](docs/PSR.md)
- [Templates (page contract)](docs/TEMPLATES.md)
- [GitHub Actions CI requirements](docs/GITHUB_CI.md)
- [Demo with FrankenPHP](docs/DEMO-FRANKENPHP.md)
- [FrankenPHP worker audit](docs/FRANKENPHP-WORKER-AUDIT.md)
- [Concurrency (REQ-RUNTIME-003)](docs/CONCURRENCY.md)

## Tests and coverage

| Language | Coverage (approx.) | Command |
|----------|-------------------|---------|
| PHP | 100% on `src/` (`make test-coverage`) | `make test-coverage` |

```bash
make test
make test-coverage
make test-coverage-100
make release-check
```

Run `make test-coverage` after cloning to refresh the coverage badge and CI threshold (target: **100%** on `src/`).

## License

MIT — see [LICENSE](LICENSE).
