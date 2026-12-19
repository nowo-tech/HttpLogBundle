<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\DependencyInjection\Compiler;

use Nowo\HttpLogBundle\DependencyInjection\Compiler\ActorEraserPass;
use Nowo\HttpLogBundle\DependencyInjection\NowoHttpLogExtension;
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataEraser;
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataEraserInterface;
use Nowo\HttpLogBundle\Tests\Support\NoActorPersonalDataEraser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

/**
 * 1.30 (ZND-I3): a host eraser without the actor port fails the build while a channel stores the actor.
 */
final class ActorEraserPassTest extends TestCase
{
    #[Test]
    public function aHostEraserWithoutTheActorPortFailsTheBuild(): void
    {
        $container = $this->container(NoActorPersonalDataEraser::class, ['outbound.actor']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('stores the actor');
        (new ActorEraserPass())->process($container);
    }

    #[Test]
    public function theDefaultEraserAnUnknownClassOrNoActorChannelPass(): void
    {
        foreach ([
            $this->container(HttpLogPersonalDataEraser::class, ['outbound.actor']),
            $this->container('%unknown.class%', ['outbound.actor'], ['unknown.class' => 'App\\Missing\\Eraser']),
            $this->container(NoActorPersonalDataEraser::class, null),
            new ContainerBuilder(),
        ] as $container) {
            (new ActorEraserPass())->process($container);
        }
        $this->addToAssertionCount(1);
    }

    /**
     * @param list<string>|null $channels
     * @param array<string, string> $parameters
     */
    private function container(string $class, ?array $channels, array $parameters = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        foreach ($parameters as $name => $value) {
            $container->setParameter($name, $value);
        }
        if ($channels !== null) {
            $container->setParameter(NowoHttpLogExtension::ACTOR_CHANNELS_PARAMETER, $channels);
        }
        $container->register('host.eraser', $class);
        $container->setAlias(HttpLogPersonalDataEraserInterface::class, 'host.eraser');

        return $container;
    }
}
