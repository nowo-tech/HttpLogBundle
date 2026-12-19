<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\Context;

use Nowo\HttpLogBundle\Context\HttpLogContext;
use Nowo\HttpLogBundle\Context\HttpLogFrame;
use Nowo\HttpLogBundle\Context\HttpLogRowKeys;
use Nowo\HttpLogBundle\Correlation\CorrelationIds;
use Nowo\HttpLogBundle\Tests\Support\MutableCorrelationIdProvider;
use Nowo\HttpLogBundle\Usage\UsageFieldGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Stringable;

use function array_merge;
use function mt_rand;
use function mt_srand;
use function range;
use function str_repeat;

/**
 * 1.30 (HL-2): the row keys a host gives a usage row, their rules, and their scope on the context's
 * frame stack (worker safe: popped in `finally`, emptied by `kernel.reset`).
 */
final class HttpLogRowKeysTest extends TestCase
{
    /** @return iterable<string, array{0: mixed, 1: string|null}> */
    public static function features(): iterable
    {
        yield 'dotted' => ['tasks.sync', 'tasks.sync'];
        yield 'colon and dash' => ['Mcp:tools-call_2', 'Mcp:tools-call_2'];
        yield 'longest' => ['a' . str_repeat('b', 63), 'a' . str_repeat('b', 63)];
        yield 'too long' => ['a' . str_repeat('b', 64), null];
        yield 'leading digit' => ['1tasks', null];
        yield 'space' => ['tasks sync', null];
        yield 'CRLF' => ["tasks\r\nsync", null];
        yield 'NUL' => ["tasks\0", null];
        yield 'trailing newline' => ["tasks\n", null];
        yield 'markup' => ['<b>', null];
        yield 'unicode' => ['tâches', null];
        yield 'empty' => ['', null];
        yield 'not a string' => [42, null];
        // ZND-L3: credential shapes (built at runtime: no secret-shaped literal in the repository)
        yield 'JWT' => ['eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.sig', null];
        yield 'Stripe key' => ['sk_live_' . str_repeat('x', 24), null];
        yield 'key prefix after a dot' => ['tasks.ghp_' . str_repeat('a', 20), null];
        yield 'long hex' => ['h' . str_repeat('0f', 8), null];
        yield 'long digits' => ['t' . str_repeat('1', 10), null];
        yield 'random mixed case' => ['AbCdEfGhIjKlMnOp', null];
        yield 'random letters and digits' => ['a1b2c3d4efghijkl', null];
        yield 'camelCase word' => ['tasks.syncOrganizationMembers', 'tasks.syncOrganizationMembers'];
        // ZND-v-I1: ordinary words and camelCase pass
        yield 'asia label' => ['asia.sync', 'asia.sync'];
        yield 'asia code' => ['asia_region_unavailable', 'asia_region_unavailable'];
        yield 'camelCase with four capitals' => ['ImportBoardsFromClickUp', 'ImportBoardsFromClickUp'];
        yield 'AWS key id' => ['AKIA' . str_repeat('A1B2', 4), null];
        // ZND-v-I2: a key prefix after any separator
        yield 'key prefix after a dash' => ['tasks-sk_live_' . str_repeat('x', 8), null];
        yield 'AWS key id after a dash' => ['x-ASIA' . str_repeat('Z9', 8), null];
        yield 'GitLab token after a dash' => ['a-glpat-' . str_repeat('x', 8), null];
        // ZND-v2-I1: every Slack token family
        yield 'Slack refresh token' => ['xoxe-1-abc', null];
        yield 'Slack client token' => ['tasks.xoxc-1', null];
        yield 'Slack app token' => ['xapp-1-abc', null];
        // ZND-v2-L1: random letters-only runs
        yield 'random letters' => ['ABCDEFGHabcdefgh', null];
    }

    #[Test]
    #[DataProvider('features')]
    public function featureRule(mixed $value, ?string $expected): void
    {
        self::assertSame($expected, UsageFieldGuard::feature($value));
    }

    /** @return iterable<string, array{0: mixed, 1: string|null}> */
    public static function templates(): iterable
    {
        yield 'root' => ['/', '/'];
        yield 'placeholders' => ['/api/v1/boards/{id}/cards/{card_id}', '/api/v1/boards/{id}/cards/{card_id}'];
        yield 'words' => ['/oauth2/token', '/oauth2/token'];
        yield 'numeric id' => ['/api/v1/boards/42', null];
        yield 'uuid' => ['/boards/0b3c2d4e-1111-4222-8333-944455556666', null];
        yield 'hash' => ['/files/d41d8cd98f00b204e9800998ecf8427e', null];
        yield 'query string' => ['/boards/{id}?token=x', null];
        yield 'fragment' => ['/boards#x', null];
        yield 'encoded' => ['/files/%2e%2e', null];
        yield 'email' => ['/users/ana@example.com', null];
        yield 'empty segment' => ['/boards//cards', null];
        yield 'trailing slash' => ['/boards/', null];
        yield 'relative' => ['boards/{id}', null];
        yield 'absolute URL' => ['https://api.example.com/boards', null];
        yield 'control character' => ["/boards\n/x", null];
        yield 'bad placeholder' => ['/boards/{1d}', null];
        yield 'seventeen segments' => [str_repeat('/a', 17), null];
        yield 'sixteen segments' => [str_repeat('/a', 16), str_repeat('/a', 16)];
        yield 'too long' => ['/' . str_repeat('abcdefghijklmnopqrstuvwxyzabcdef/', 8), null];
        yield 'empty' => ['', null];
        yield 'not a string' => [['/boards'], null];
        // ZND-L3
        yield 'base62 share token' => ['/share/AbCdEfGhIjKlMnOpQrStUv', null];
        yield 'key prefix segment' => ['/hooks/sk_live_' . str_repeat('x', 20), null];
        yield 'camelCase segment' => ['/api/organizationMemberships/{id}', '/api/organizationMemberships/{id}'];
        yield 'asia segment' => ['/regions/asia', '/regions/asia'];
        yield 'camelCase segment with four capitals' => ['/api/v1/listBoardsByOwnerName', '/api/v1/listBoardsByOwnerName'];
        yield 'key prefix after an underscore' => ['/hooks/x_ghp_' . str_repeat('a', 8), null];
        yield 'Slack cookie token segment' => ['/hooks/xoxd-abc', null];
        yield 'random letters segment' => ['/share/QWERTYuiopASDFGHjkl', null];
        // ZND-v-I1 (1.31): a leading dot, as in the well-known URIs
        yield 'well-known' => ['/.well-known/openid-configuration', '/.well-known/openid-configuration'];
        yield 'dot only segment' => ['/./boards', null];
        yield 'dot dot segment' => ['/../boards', null];
        yield 'dot then digit' => ['/.1/boards', null];
    }

    #[Test]
    #[DataProvider('templates')]
    public function pathTemplateRule(mixed $value, ?string $expected): void
    {
        self::assertSame($expected, UsageFieldGuard::pathTemplate($value));
    }

    /** @return iterable<string, array{0: mixed, 1: string|null}> */
    public static function actors(): iterable
    {
        yield 'integer' => [42, '42'];
        yield 'zero' => [0, null];
        yield 'negative' => [-1, null];
        yield 'numeric string' => ['42', '42'];
        yield 'uuid' => ['0b3c2d4e-1111-4222-8333-944455556666', '0b3c2d4e-1111-4222-8333-944455556666'];
        yield 'longest' => [str_repeat('1', 64), str_repeat('1', 64)];
        yield 'too long' => [str_repeat('1', 65), null];
        yield 'email' => ['ana@example.com', null];
        yield 'bearer' => ['Bearer abc', null];
        yield 'leading dash' => ['-1', null];
        yield 'NUL' => ["42\0", null];
        yield 'newline' => ["42\n", null];
        yield 'empty' => ['', null];
        yield 'float' => [4.2, null];
        // ZND-L3: key prefixes are rejected; ULIDs and other random ids are ids
        yield 'GitHub token' => ['ghp_' . str_repeat('A1', 18), null];
        yield 'JWT' => ['eyJhbGciOiJIUzI1NiJ9', null];
        yield 'ULID' => ['01ARZ3NDEKTSV4RRFFQ69G5FAV', '01ARZ3NDEKTSV4RRFFQ69G5FAV'];
        yield 'GitHub token after a dash' => ['x-ghp_' . str_repeat('A1', 8), null];
        yield 'GitHub token after a colon' => ['1:ghp_' . str_repeat('A1', 8), null];
        yield 'asia id' => ['asia-42', 'asia-42'];
        yield 'Slack refresh token' => ['xoxe-1-abc', null];
        yield 'Slack app token after a colon' => ['1:xapp-1', null];
        yield 'stringable' => [new class implements Stringable {
            public function __toString(): string
            {
                return 'u-7';
            }
        }, 'u-7'];
    }

    #[Test]
    #[DataProvider('actors')]
    public function actorRule(mixed $value, ?string $expected): void
    {
        self::assertSame($expected, UsageFieldGuard::actor($value));
    }

    #[Test]
    public function keysAreGuardedMergedAndReadFromAnOption(): void
    {
        $keys = new HttpLogRowKeys('tasks.sync', '/boards/42', 'ana@example.com');
        self::assertSame(['tasks.sync', null, null], [$keys->feature, $keys->pathTemplate, $keys->actor]);
        self::assertFalse($keys->isEmpty());
        self::assertTrue((new HttpLogRowKeys())->isEmpty());

        $merged = (new HttpLogRowKeys(actor: 7))->over(new HttpLogRowKeys('tasks.sync', '/boards', 42));
        self::assertSame(['tasks.sync', '/boards', '7'], [$merged->feature, $merged->pathTemplate, $merged->actor]);
        self::assertSame($keys, $keys->over(null));

        $option = HttpLogRowKeys::fromOption(['feature' => 'tasks.pull', 'path_template' => '/items/{id}', 'actor' => 42, 'tenant_key' => 'ignored']);
        self::assertSame(['tasks.pull', '/items/{id}', '42'], [$option->feature, $option->pathTemplate, $option->actor]);
        self::assertTrue(HttpLogRowKeys::fromOption('feature=x')->isEmpty());
        self::assertTrue(HttpLogRowKeys::fromOption(['feature' => ['x'], 'actor' => 4.2])->isEmpty());
    }

    #[Test]
    public function theScopeNestsAndIsAlwaysPopped(): void
    {
        $context = new HttpLogContext();
        $context->runFrame(new HttpLogFrame('org-1', 'p-1', 'msg-1'), static function () use ($context): void {
            $context->runWithRowKeys(new HttpLogRowKeys('tasks.sync', actor: 42), static function () use ($context): void {
                $frame = $context->current();
                self::assertSame(['org-1', 'p-1', 'msg-1'], [$frame->tenantKey, $frame->projectKey, $frame->messengerMessageId]);
                self::assertSame('tasks.sync', $frame->rowKeys?->feature);

                $context->runWithRowKeys(new HttpLogRowKeys(feature: 'tasks.pull'), static function () use ($context): void {
                    self::assertSame('tasks.pull', $context->current()->rowKeys?->feature);
                    self::assertSame('42', $context->current()->rowKeys?->actor, 'an inner null keeps the outer actor');
                });

                // ZND-I2 (1.31): run() for another tenant keeps the feature but not the actor
                $context->run('org-2', static function () use ($context): void {
                    self::assertSame('org-2', $context->current()->tenantKey);
                    self::assertSame('tasks.sync', $context->current()->rowKeys?->feature);
                    self::assertNull($context->current()->rowKeys?->actor);

                    // the host scopes the actor again for the inner tenant's work
                    $context->runWithRowKeys(new HttpLogRowKeys(actor: 42), static function () use ($context): void {
                        self::assertSame(['org-2', 'tasks.sync', '42'], [$context->current()->tenantKey, $context->current()->rowKeys?->feature, $context->current()->rowKeys?->actor]);
                    });
                });

                // run() for the same tenant (another project) keeps every key
                $context->run('org-1', static function () use ($context): void {
                    self::assertSame('42', $context->current()->rowKeys?->actor);
                }, 'p-2');
            });
            self::assertNull($context->current()->rowKeys);
        });

        try {
            $context->runWithRowKeys(new HttpLogRowKeys(actor: 42), static fn (): never => throw new RuntimeException('boom'));
        } catch (RuntimeException) {
            // expected
        }
        self::assertSame(0, $context->depth());
        self::assertNull($context->current()->rowKeys);
    }

    /** ZND-I2 (1.31): the actor leaves only on a real tenant change. */
    #[Test]
    public function anotherTenantDropsOnlyTheActor(): void
    {
        $context = new HttpLogContext();

        // an actor-only scope for org-1: nothing is left for org-2
        $context->runFrame(new HttpLogFrame('org-1', rowKeys: new HttpLogRowKeys(actor: 7)), static function () use ($context): void {
            $context->run('org-2', static function () use ($context): void {
                self::assertNull($context->current()->rowKeys);
            });
        });

        // no tenant in scope yet (a resolver that returns the actor only): entering a tenant keeps the actor
        $context->runFrame(new HttpLogFrame(rowKeys: new HttpLogRowKeys('tasks.sync', '/boards/{id}', 7)), static function () use ($context): void {
            $context->run('org-1', static function () use ($context): void {
                self::assertSame('7', $context->current()->rowKeys?->actor);
            });
        });

        // a scope without an actor is kept as is
        $keys = new HttpLogRowKeys('tasks.sync');
        $context->runFrame(new HttpLogFrame('org-1', rowKeys: $keys), static function () use ($context, $keys): void {
            $context->run('org-2', static function () use ($context, $keys): void {
                self::assertSame($keys, $context->current()->rowKeys);
            });
        });

        self::assertSame(['/boards/{id}', null], [(new HttpLogRowKeys(pathTemplate: '/boards/{id}', actor: 7))->withoutActor()?->pathTemplate, (new HttpLogRowKeys(pathTemplate: '/boards/{id}', actor: 7))->withoutActor()?->actor]);
        self::assertSame(0, $context->depth());
    }

    #[Test]
    public function aResetDropsAPushedScopeAndTheCorrelationFillKeepsTheKeys(): void
    {
        $provider = new MutableCorrelationIdProvider('corr-1');
        $context  = new HttpLogContext(new CorrelationIds($provider));
        $context->push(new HttpLogFrame('org-1', rowKeys: new HttpLogRowKeys(actor: 42)));

        self::assertSame('corr-1', $context->current()->correlationId);
        self::assertSame('42', $context->current()->rowKeys?->actor);

        $context->reset();
        self::assertNull($context->current()->rowKeys);
    }

    /** ZND-v2-L1: ordinary camelCase labels and segments are kept. */
    #[Test]
    public function camelCaseWordsAreKept(): void
    {
        foreach (['ImportBoardsFromClickUp', 'listBoardsByOwnerName', 'syncOrganizationMembers', 'organizationMemberships', 'ExportInvoicesToQuickBooks', 'handleStripeWebhookEvent', 'createPullRequestReview', 'fetchCalendarEventsForUser', 'updateProjectMemberRoles', 'SendWelcomeEmailToNewUser', 'listRepositoryCollaborators', 'getHTTPStatusForRequest', 'parseXMLResponseBody', 'ClickUpTaskSyncHandler', 'MicrosoftGraphMailReader'] as $word) {
            self::assertSame($word, UsageFieldGuard::feature($word), $word);
            self::assertSame('/api/' . $word, UsageFieldGuard::pathTemplate('/api/' . $word), $word);
        }
    }

    /** ZND-v2-L1: seeded random letters-only tokens are mostly rejected (a heuristic: the rest may pass). */
    #[Test]
    public function randomLettersOnlyTokensAreMostlyRejected(): void
    {
        $letters = array_merge(range('a', 'z'), range('A', 'Z'));
        mt_srand(20261219);
        try {
            foreach ([22 => 0.85, 32 => 0.97] as $length => $share) {
                $rejected = 0;
                for ($i = 0; $i < 1000; ++$i) {
                    $token = '';
                    for ($j = 0; $j < $length; ++$j) {
                        $token .= $letters[mt_rand(0, 51)];
                    }
                    $rejected += UsageFieldGuard::pathTemplate('/share/' . $token) === null ? 1 : 0;
                }
                self::assertGreaterThanOrEqual($share * 1000, $rejected, $length . ' characters');
            }
        } finally {
            mt_srand();
        }
    }
}
