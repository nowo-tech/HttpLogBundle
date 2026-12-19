<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Inbound;

use Nowo\HttpLogBundle\Usage\UsageFieldGuard;

/**
 * What a {@see HttpLogRequestContextResolverInterface} says about one request of a named channel (HL-1 §6.3).
 *
 * Every value is an opaque key, `^[A-Za-z0-9._:@-]+$`: the credential kind (at most 32 characters; e.g.
 * `personal_token`, `device_token`, `dsn_key`, `mcp_client`, `signature`) and the credential's **database id** (row id
 * or UUID, at most 64), never the token, the secret or a prefix of either; the tenant key (organization UUID) and the
 * project key (project UUID, per-call rows only: the rollup is keyed on the tenant). The bundle drops any value that
 * fails the charset or length rule, or that equals or contains a credential the request carried (see
 * {@see HttpLogRequestContextResolution}).
 *
 * 1.30 (stored with `row_keys.columns: true`): the feature label (`tasks.sync`), the host's path template of the request
 * (`/api/v1/boards/{id}`; the row's `path` keeps the route template) and the actor, the id of the authenticated user
 * (row id or UUID, never the e-mail address or a token; personal data, kept only by a channel with `actor: true`). They
 * follow {@see UsageFieldGuard::feature()}, `pathTemplate()` and `actor()`, and the same
 * credential guard. The feature and the actor also apply to the outbound calls made while the request runs.
 */
final readonly class HttpLogRequestContext
{
    public function __construct(
        public ?string $credentialKind = null,
        public ?string $credentialId = null,
        public ?string $tenantKey = null,
        public ?string $projectKey = null,
        public ?string $feature = null,
        public ?string $pathTemplate = null,
        public ?string $actor = null,
    ) {
    }
}
