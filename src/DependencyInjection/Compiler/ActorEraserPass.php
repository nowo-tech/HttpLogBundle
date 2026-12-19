<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\DependencyInjection\Compiler;

use Nowo\HttpLogBundle\DependencyInjection\NowoHttpLogExtension;
use Nowo\HttpLogBundle\Privacy\HttpLogActorEraserInterface;
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataEraserInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

use function class_exists;
use function implode;
use function is_array;
use function is_string;
use function is_subclass_of;
use function sprintf;

/**
 * 1.30 (HL-2): while a channel stores the actor, the eraser the erasure port uses must also erase actors. A host that
 * aliases {@see HttpLogPersonalDataEraserInterface} to its own class without {@see HttpLogActorEraserInterface} would
 * otherwise learn it only at the first erasure (a `LogicException`). A class the container cannot name is not checked.
 */
final class ActorEraserPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter(NowoHttpLogExtension::ACTOR_CHANNELS_PARAMETER) || !$container->has(HttpLogPersonalDataEraserInterface::class)) {
            return;
        }
        $channels = $container->getParameter(NowoHttpLogExtension::ACTOR_CHANNELS_PARAMETER);
        $class    = $container->findDefinition(HttpLogPersonalDataEraserInterface::class)->getClass();
        $class    = is_string($class) ? $container->getParameterBag()->resolveValue($class) : null;
        if (!is_string($class) || !class_exists($class) || is_subclass_of($class, HttpLogActorEraserInterface::class)) {
            return;
        }

        throw new InvalidArgumentException(sprintf('%s is aliased to %s, which does not implement %s, but nowo_http_log.%s stores the actor: implement it so actor rows can be erased.', HttpLogPersonalDataEraserInterface::class, $class, HttpLogActorEraserInterface::class, is_array($channels) ? implode(', nowo_http_log.', $channels) : 'row_keys'));
    }
}
