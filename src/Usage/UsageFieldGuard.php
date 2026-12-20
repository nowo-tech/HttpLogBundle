<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Usage;

use Nowo\CorrelationContract\CorrelationId;
use Nowo\HttpLogBundle\Enum\OutboundErrorKind;
use Stringable;

use function count;
use function explode;
use function filter_var;
use function implode;
use function is_finite;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function mb_strlen;
use function preg_match;
use function preg_match_all;
use function sprintf;
use function strlen;
use function strtolower;
use function strtoupper;
use function substr;
use function substr_count;
use function trim;

use const FILTER_VALIDATE_IP;
use const PHP_INT_MAX;

/**
 * Charset and length rules of every column the usage channels store (HL-1 §4.1). A value that fails its rule is
 * replaced by NULL (or the documented placeholder for a NOT NULL column), never truncated: a cut secret cannot leak a
 * prefix.
 */
final class UsageFieldGuard
{
    /** Opaque keys: tenant, project, provider, credential kind and id. */
    private const TOKEN = '/^[A-Za-z0-9._:@-]{1,%d}\z/';

    private const CHANNEL = '/^[a-z][a-z0-9_]{0,15}\z/';

    private const METHOD = '/^[A-Z][A-Z0-9_-]{0,15}\z/';

    private const SCHEME = '/^[a-z][a-z0-9+.-]{0,15}\z/';

    /** Lower-case host name or bracketed IPv6 address, optional port. */
    private const HOST = '/^(?:\[[0-9a-f:.]{2,45}\]|[a-z0-9_](?:[a-z0-9_.-]{0,252}))(?::[0-9]{1,5})?\z/';

    /** Path template: printable ASCII and the `…` of the collapsed rest, starting with "/". */
    private const PATH = '/^\/(?:[\x21-\x7E]|…)*\z/u';

    private const CONTENT_TYPE = '/^[a-z0-9][a-z0-9!#$&^_.+-]{0,63}\/[a-z0-9][a-z0-9!#$&^_.+-]{0,62}\z/';

    private const MESSAGE_ID = '/^[A-Za-z0-9._:-]{1,64}\z/';

    private const EXTERNAL_ID = '/^[\x21-\x7E]{1,255}\z/';

    /** One provider error code (`outbound.providers.<name>.error_code`). */
    private const ERROR_CODE_PART = '/^[A-Za-z0-9_.:-]{1,64}\z/';

    /** A UUID (an identifier, not a code). */
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';

    /**
     * A value that starts like a well-known credential (JWT, Google, Slack, AWS access key ids: case-sensitive; Stripe,
     * GitHub, GitLab prefixes: any case).
     */
    private const CREDENTIAL_PREFIX = '/^(?:eyJ|AIza|xox[a-z]-|xapp-|(?:AKIA|ASIA)[A-Z0-9]{16}|(?i:sk_|rk_|pk_live|pk_test|whsec_|ghp_|gho_|ghs_|ghu_|ghr_|github_pat_|glpat-))/';

    /** The same prefixes at the start or after a separator (`-` `_` `.` `:` `/`): `tasks-sk_live_…`, `1:ghp_…`. */
    private const CREDENTIAL_PREFIX_ANYWHERE = '/(?:^|(?<=[-_.:\/]))(?:eyJ|AIza|xox[a-z]-|xapp-|(?:AKIA|ASIA)[A-Z0-9]{16}|(?i:sk_|rk_|pk_live|pk_test|whsec_|ghp_|gho_|ghs_|ghu_|ghr_|github_pat_|glpat-))/';

    /** Stored in place of a provider code that fails {@see self::errorCodePart()}. */
    public const UNKNOWN_ERROR_CODE = 'unknown';

    /** Longest stored `error_code` (bytes). */
    public const MAX_ERROR_CODE_LENGTH = 128;

    private const EVENT_ID = '/^[0-9a-f]{32}\z/';

    /** 1.30 row keys (HL-2). */
    private const FEATURE = '/^[A-Za-z][A-Za-z0-9_.:-]{0,63}\z/';

    private const TEMPLATE_SEGMENT = '/^(?:\.?[A-Za-z][A-Za-z_.-]{0,31}[0-9]{0,2}|\{[A-Za-z_][A-Za-z0-9_]{0,31}\})\z/';

    private const ACTOR = '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,63}\z/';

    private const MAX_TEMPLATE_SEGMENTS = 16;

    /** Length of the `feature` column. */
    public const MAX_FEATURE_LENGTH = 64;

    /** Length of the `path_template` column. */
    public const MAX_PATH_TEMPLATE_LENGTH = 255;

    /** Length of the `actor` column. */
    public const MAX_ACTOR_LENGTH = 64;

    /** Path stored when the templated path is not valid. */
    public const COLLAPSED_PATH = '/{…}';

    /** Path of a named-channel row whose route has no template (HL-1 §6.2): never the raw path. */
    public const UNROUTED_PATH = '{unrouted}';

    /** Route names: printable ASCII, the `route_name` column is 255 characters. */
    private const ROUTE_NAME = '/^[\x21-\x7E]{1,255}\z/';

    public const MAX_PATH_LENGTH = 512;

    /** Method stored when the request method is not a valid token. */
    public const OTHER_METHOD = 'OTHER';

    public static function token(mixed $value, int $maxLength = 64): ?string
    {
        return is_string($value) && preg_match(sprintf(self::TOKEN, $maxLength), $value) === 1 ? $value : null;
    }

    /** Provider key: a token, plus "+" so an unmapped mail transport scheme (`resend+api`) can be the provider. */
    public static function provider(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9._:@+-]{1,64}\z/', $value) === 1 ? $value : null;
    }

    public static function channel(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::CHANNEL, $value) === 1 ? $value : null;
    }

    public static function method(mixed $value): string
    {
        if (!is_string($value)) {
            return self::OTHER_METHOD;
        }
        $value = strtoupper($value);

        return preg_match(self::METHOD, $value) === 1 ? $value : self::OTHER_METHOD;
    }

    public static function scheme(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = strtolower($value);

        return preg_match(self::SCHEME, $value) === 1 ? $value : null;
    }

    public static function host(mixed $value): ?string
    {
        return is_string($value) && strlen($value) <= 255 && preg_match(self::HOST, $value) === 1 ? $value : null;
    }

    public static function path(mixed $value): string
    {
        if ($value === self::UNROUTED_PATH) {
            return $value;
        }

        return is_string($value) && mb_strlen($value) <= self::MAX_PATH_LENGTH && preg_match(self::PATH, $value) === 1 ? $value : self::COLLAPSED_PATH;
    }

    /** MIME type without parameters, lower-cased. */
    public static function contentType(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $semicolon = strpos($value, ';');
        $value     = strtolower(trim($semicolon === false ? $value : substr($value, 0, $semicolon)));

        return strlen($value) <= 128 && preg_match(self::CONTENT_TYPE, $value) === 1 ? $value : null;
    }

    public static function errorKind(mixed $value): ?string
    {
        if ($value instanceof OutboundErrorKind) {
            return $value->value;
        }

        return is_string($value) ? OutboundErrorKind::tryFrom($value)?->value : null;
    }

    /**
     * One provider error code: `A-Z a-z 0-9 _ . : -`, 1..64 characters, and not shaped like a JWT, a UUID or a long hex
     * string (an identifier or a credential is not a code). Anything else is `unknown`; the original is never kept.
     */
    public static function errorCodePart(mixed $value): string
    {
        if (is_string($value) && self::isCode($value)) {
            return $value;
        }

        return self::UNKNOWN_ERROR_CODE;
    }

    /**
     * The shape of a machine code: the charset, and none of the shapes of an identifier, a person or a credential. A
     * guard, not a proof: hosts point `paths` at fields the provider documents as codes.
     */
    private static function isCode(string $value): bool
    {
        if (preg_match(self::ERROR_CODE_PART, $value) !== 1
            || preg_match(self::UUID, $value) === 1
            || preg_match(self::CREDENTIAL_PREFIX, $value) === 1
            || preg_match('/[0-9]{10}|[0-9a-f]{16}/i', $value) === 1 // account / card / phone numbers, hex ids
            || substr_count($value, '.') >= 2 // host names, JWT-like tokens
            || filter_var($value, FILTER_VALIDATE_IP) !== false
        ) {
            return false;
        }
        // a long run that mixes upper case, lower case and digits is a key or a token, not a word
        foreach (self::runs($value, 20) as $run) {
            if (preg_match('/[a-z]/', $run) === 1 && preg_match('/[A-Z]/', $run) === 1 && preg_match('/[0-9]/', $run) === 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * 1.30 (ZND-L3): the shapes of a credential in a label or a path segment: a part (split on `.` `:` `/`) that starts
     * like a known key or a JWT at the start or after `-` `_` `.` `:` `/`, 10+ digits, 16+ hex characters with a digit,
     * or a run of 16+ letters and digits that looks random (4+ upper- and 4+ lower-case letters with a digit or
     * {@see self::randomLetters()}, or 4+ digits among 4+ letters). A guard, not a proof.
     */
    private static function looksLikeSecret(string $value): bool
    {
        if (preg_match(self::CREDENTIAL_PREFIX_ANYWHERE, $value) === 1) {
            return true;
        }
        // 10+ digits, or 16+ hex characters with a digit (a hash, a hex key; `abbbbbbbbbbbbbbbbb` is a word)
        if (preg_match('/[0-9]{10}|(?=[a-f]*[0-9])[0-9a-f]{16}/i', $value) === 1) {
            return true;
        }
        foreach (self::runs($value, 16) as $run) {
            $upper  = preg_match_all('/[A-Z]/', $run);
            $lower  = preg_match_all('/[a-z]/', $run);
            $digits = preg_match_all('/[0-9]/', $run);
            if (($upper >= 4 && $lower >= 4 && ($digits > 0 || self::randomLetters($run))) || ($digits >= 4 && $upper + $lower >= 4)) {
                return true;
            }
        }

        return false;
    }

    /**
     * ZND-v2-L1: a mixed-case run of letters only is random unless its lower-case chunks look like words. Evidence of
     * randomness: a lower-case chunk of one letter or without a vowel, and capitals in runs of 3+ that add up to 5+
     * letters (8+ count twice: `ABCDEFGHabcdefgh`); two pieces of evidence reject it (`ImportBoardsFromClickUp` has none, `QWERTYuiopASDFGHjkl` has two).
     * A heuristic: some random letters-only tokens still pass.
     */
    private static function randomLetters(string $run): bool
    {
        $evidence = 0;
        preg_match_all('/[a-z]+/', $run, $chunks);
        foreach ($chunks[0] as $chunk) {
            if (strlen($chunk) === 1 || preg_match('/[aeiouy]/', $chunk) !== 1) {
                ++$evidence;
            }
        }
        preg_match_all('/[A-Z]{3,}/', $run, $capitals);
        $capitalRuns = strlen(implode('', $capitals[0]));
        $evidence += $capitalRuns >= 8 ? 2 : ($capitalRuns >= 5 ? 1 : 0);

        return $evidence >= 2;
    }

    /** @return list<string> runs of at least `$length` letters and digits */
    private static function runs(string $value, int $length): array
    {
        return preg_match_all(sprintf('/[A-Za-z0-9]{%d,}/', $length), $value, $runs) > 0 ? $runs[0] : [];
    }

    /**
     * The stored error code: 1..8 parts of {@see self::errorCodePart()} joined by ",", at most 128 bytes. Anything
     * else is NULL (a payload read back from a transport is validated again, never repaired).
     */
    public static function errorCode(mixed $value): ?string
    {
        if (!is_string($value) || $value === '' || strlen($value) > self::MAX_ERROR_CODE_LENGTH) {
            return null;
        }
        $parts = explode(',', $value);
        if (count($parts) > 8) {
            return null;
        }
        foreach ($parts as $part) {
            if (!self::isCode($part)) {
                return null;
            }
        }

        return $value;
    }

    public static function statusCode(mixed $value): ?int
    {
        $value = self::integer($value);

        return $value !== null && $value >= 100 && $value <= 999 ? $value : null;
    }

    public static function nonNegativeInt(mixed $value, int $max = PHP_INT_MAX): ?int
    {
        $value = self::integer($value);

        return $value !== null && $value >= 0 && $value <= $max ? $value : null;
    }

    public static function duration(mixed $value): ?float
    {
        if (!is_int($value) && !is_float($value)) {
            return null;
        }
        $value = (float) $value;

        return is_finite($value) && $value >= 0.0 ? $value : null;
    }

    public static function messageId(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::MESSAGE_ID, $value) === 1 ? $value : null;
    }

    /** Message-ID of a sent mail without its angle brackets: printable ASCII, at most 255 characters. */
    public static function externalMessageId(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (str_starts_with($value, '<') && str_ends_with($value, '>')) {
            $value = substr($value, 1, -1);
        }

        return preg_match(self::EXTERNAL_ID, $value) === 1 ? $value : null;
    }

    public static function routeName(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::ROUTE_NAME, $value) === 1 ? $value : null;
    }

    /** An IPv4 or IPv6 address (as stored by the web channel: the `client_ip` column is 45 characters). */
    public static function clientIp(mixed $value): ?string
    {
        return is_string($value) && strlen($value) <= 45 && filter_var($value, FILTER_VALIDATE_IP) !== false ? $value : null;
    }

    /** User identifier: valid UTF-8 without control characters, at most 255 characters (the web channel stores it as is). */
    public static function userIdentifier(mixed $value): ?string
    {
        return is_string($value) && $value !== '' && mb_strlen($value) <= 255 && preg_match('/^[^\x00-\x1F\x7F]+\z/u', $value) === 1 ? $value : null;
    }

    /** 1.27: a correlation id ({@see CorrelationId::PATTERN}: 1 to 64 of A-Z a-z 0-9 . _ : -), else null. */
    public static function correlationId(mixed $value): ?string
    {
        return is_string($value) ? CorrelationId::tryFromString($value)?->value : null;
    }

    /**
     * 1.30: a host-supplied feature label (`tasks.sync`): a letter, then at most 63 of A-Z a-z 0-9 `_` `.` `:` `-`, and
     * not credential-shaped ({@see self::looksLikeSecret()}), else null (never truncated).
     */
    public static function feature(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::FEATURE, $value) === 1 && !self::looksLikeSecret($value) ? $value : null;
    }

    /**
     * 1.30: a host-supplied path template (`/api/v1/boards/{id}`), else null. At most 255 characters and 16 segments; each
     * segment is a `{name}` placeholder or a word (1.31: an optional leading `.`, as in `.well-known`; a letter, then letters, `_`, `.`, `-`, at most two trailing digits:
     * `v2`, `boards`, `oauth2`) that is not credential-shaped ({@see self::looksLikeSecret()}). Rejected: numeric ids,
     * UUIDs, hashes, e-mail addresses, encoded characters, a query string or a fragment, known key prefixes and
     * random-looking runs. A guard, not a proof: hosts pass their route template, never the requested path.
     */
    public static function pathTemplate(mixed $value): ?string
    {
        if (!is_string($value) || $value === '' || strlen($value) > self::MAX_PATH_TEMPLATE_LENGTH || $value[0] !== '/') {
            return null;
        }
        if ($value === '/') {
            return $value;
        }
        $segments = explode('/', substr($value, 1));
        if (count($segments) > self::MAX_TEMPLATE_SEGMENTS) {
            return null;
        }
        foreach ($segments as $segment) {
            if (preg_match(self::TEMPLATE_SEGMENT, $segment) !== 1 || ($segment[0] !== '{' && self::looksLikeSecret($segment))) {
                return null;
            }
        }

        return $value;
    }

    /**
     * 1.30: the id of the user a call was made for or by (a row id, a UUID or a ULID): a positive integer, or 1 to 64 of
     * A-Z a-z 0-9 `.` `_` `:` `-` starting with a letter or digit (a `Stringable` such as a Uid object is cast), else
     * null. E-mail addresses do not fit, and values that start like a known key or a JWT are rejected; random ids of
     * other shapes are accepted, so hosts pass the user's id, never a credential.
     */
    public static function actor(mixed $value): ?string
    {
        if (is_int($value)) {
            return $value > 0 ? (string) $value : null;
        }
        if ($value instanceof Stringable) {
            $value = (string) $value;
        }

        return is_string($value) && preg_match(self::ACTOR, $value) === 1 && preg_match(self::CREDENTIAL_PREFIX_ANYWHERE, $value) !== 1 ? $value : null;
    }

    public static function eventId(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::EVENT_ID, $value) === 1 ? $value : null;
    }

    private static function integer(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) && is_finite($value) && $value === (float) (int) $value) {
            return (int) $value;
        }
        if (is_string($value) && is_numeric($value) && preg_match('/^-?[0-9]{1,18}\z/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }
}
