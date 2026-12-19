<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Privacy;

use InvalidArgumentException;
use Nowo\HttpLogBundle\Usage\UsageFieldGuard;
use Symfony\Component\Security\Core\User\UserInterface;

use function method_exists;

/**
 * Default {@see HttpLogPersonalDataSubjectResolverInterface}: the original identifier, else the user's current
 * `getUserIdentifier()`. A value the log column could not hold (empty, NUL byte, too long) yields no subject.
 *
 * 1.30: while a channel stores the actor (`outbound.actor`, `channels.<name>.actor`), also the actor subject of the
 * user's `getId()` (an integer, a string or a `Stringable` such as a Uid object). A host whose actor is another value
 * points `personal_data.subject_resolver` at its own resolver.
 */
final readonly class UserIdentifierSubjectResolver implements HttpLogPersonalDataSubjectResolverInterface
{
    public function __construct(
        // 1.30: a channel stores the actor, so the user's id is a subject too
        private bool $actorSubjects = false,
    ) {
    }

    public function subjectsFor(object $user, ?string $originalIdentifier): array
    {
        $subjects   = [];
        $identifier = $originalIdentifier ?? ($user instanceof UserInterface ? $user->getUserIdentifier() : null);
        if ($identifier !== null) {
            try {
                $subjects[] = HttpLogPersonalDataSubject::fromUserIdentifier($identifier);
            } catch (InvalidArgumentException) {
                // longer than the column: never stored
            }
        }

        $actor = $this->actorSubjects && method_exists($user, 'getId') ? UsageFieldGuard::actor($user->getId()) : null;
        if ($actor !== null) {
            $subjects[] = HttpLogPersonalDataSubject::fromActor($actor);
        }

        return $subjects;
    }
}
