<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\Privacy;

use InvalidArgumentException;
use Nowo\HttpLogBundle\Privacy\HttpLogErasedSubjects;
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataSubject;
use Nowo\HttpLogBundle\Privacy\UserIdentifierSubjectResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Stringable;
use Symfony\Component\Security\Core\User\InMemoryUser;

use function array_map;
use function str_repeat;

/**
 * 1.30 (Beacon spec 223 HL-2): the actor (user id) is a GDPR subject like the user identifier and the client IP.
 */
final class ActorSubjectTest extends TestCase
{
    #[Test]
    public function anActorSubjectIsCheckedAndKnowsItsField(): void
    {
        $subject = HttpLogPersonalDataSubject::fromActor(42);
        self::assertSame(['type' => 'actor', 'value' => '42'], $subject->toArray());
        self::assertTrue($subject->isActor());
        self::assertFalse($subject->isClientIp());
        self::assertSame('actor', $subject->field());
        self::assertSame('clientIp', HttpLogPersonalDataSubject::fromClientIp('10.0.0.1')->field());
        self::assertSame('userIdentifier', HttpLogPersonalDataSubject::fromUserIdentifier('42')->field());
        self::assertFalse($subject->equals(HttpLogPersonalDataSubject::fromUserIdentifier('42')));

        foreach (['', "4\0", str_repeat('1', 65)] as $invalid) {
            try {
                HttpLogPersonalDataSubject::fromActor($invalid);
                self::fail('Accepted actor ' . $invalid);
            } catch (InvalidArgumentException) {
                // expected
            }
        }
    }

    #[Test]
    public function theSkipListKeepsActorsApartAndCountsThemInItsCapacity(): void
    {
        $erased = new HttpLogErasedSubjects();
        $erased->remember(HttpLogPersonalDataSubject::fromActor('42'));

        self::assertFalse($erased->isEmpty());
        self::assertTrue($erased->matches(null, null, '42'));
        self::assertFalse($erased->matches('42', null), 'an actor only matches the actor column');
        self::assertFalse($erased->matches(null, null, '4'));

        $erased->reset();
        self::assertTrue($erased->isEmpty());
        for ($i = 1; $i <= HttpLogErasedSubjects::CAPACITY; ++$i) {
            $erased->remember(HttpLogPersonalDataSubject::fromActor($i));
        }
        self::assertFalse($erased->dropsCurrentRequest());
        $erased->remember(HttpLogPersonalDataSubject::fromActor('overflow'));
        self::assertTrue($erased->dropsCurrentRequest(), 'beyond the capacity every capture is dropped');
    }

    #[Test]
    public function theDefaultResolverAddsTheUserIdOnlyWhileAChannelStoresIt(): void
    {
        $user = new class('ana', null) {
            public function __construct(private readonly string $identifier, private readonly mixed $id)
            {
            }

            public function getId(): mixed
            {
                return $this->id;
            }

            public function getUserIdentifier(): string
            {
                return $this->identifier;
            }
        };
        $types = static fn (array $subjects): array => array_map(static fn (HttpLogPersonalDataSubject $s): string => $s->type . ':' . $s->value, $subjects);

        $withId = new $user('ana', 42);
        self::assertSame([], $types((new UserIdentifierSubjectResolver())->subjectsFor($withId, null)), 'not a UserInterface, no original identifier, actor off');
        self::assertSame(['user_identifier:ana@old', 'actor:42'], $types((new UserIdentifierSubjectResolver(true))->subjectsFor($withId, 'ana@old')));

        $uuid = new class implements Stringable {
            public function __toString(): string
            {
                return '0b3c2d4e-1111-4222-8333-944455556666';
            }
        };
        self::assertSame(['actor:0b3c2d4e-1111-4222-8333-944455556666'], $types((new UserIdentifierSubjectResolver(true))->subjectsFor(new $user('x', $uuid), null)));
        self::assertSame([], $types((new UserIdentifierSubjectResolver(true))->subjectsFor(new $user('x', 'ana@example.com'), null)), 'a value the actor rule rejects was never stored');
        self::assertSame(['user_identifier:ana'], $types((new UserIdentifierSubjectResolver(true))->subjectsFor(new InMemoryUser('ana', null), null)), 'no getId()');
        self::assertSame([], $types((new UserIdentifierSubjectResolver(true))->subjectsFor(new InMemoryUser('ana', null), str_repeat('a', 256))));
    }
}
