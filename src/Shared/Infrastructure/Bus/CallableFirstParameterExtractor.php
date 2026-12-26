<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Domain\Bus\Event\DomainEventSubscriberInterface;
use LogicException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

final class CallableFirstParameterExtractor
{
    /**
     * @param iterable<DomainEventSubscriberInterface> $callables
     *
     * @return array<int, string|null>
     */
    public static function forCallables(iterable $callables): array
    {
        $callableArray = iterator_to_array($callables);

        $keys = array_map(
            self::classExtractor(new self()),
            $callableArray
        );

        $values = array_map(
            self::unflatten(),
            $callableArray
        );

        return array_combine($keys, $values);
    }

    /**
     * @param iterable<DomainEventSubscriberInterface> $callables
     *
     * @return array<int, array<DomainEventSubscriberInterface>>
     */
    public static function forPipedCallables(iterable $callables): array
    {
        return array_reduce(
            iterator_to_array($callables),
            self::pipedCallablesReducer(),
            []
        );
    }

    public function extract(object|string $class): ?string
    {
        $reflectionClass = new ReflectionClass($class);
        $reflectionMethod = $reflectionClass->getMethod('__invoke');

        if ($this->hasOnlyOneParameter($reflectionMethod)) {
            return $this->firstParameterClassFrom($reflectionMethod);
        }

        return null;
    }

    private static function classExtractor(self $parameterExtractor): callable
    {
        return static fn (
            callable $handler
        ): ?string => self::extractHandler(
            $parameterExtractor,
            $handler
        );
    }

    private static function extractHandler(
        self $parameterExtractor,
        callable $handler
    ): ?string {
        return $parameterExtractor->extract($handler);
    }

    private static function pipedCallablesReducer(): callable
    {
        return static fn (
            array $subscribers,
            DomainEventSubscriberInterface $domainEventSubscriber
        ): array => array_reduce(
            $domainEventSubscriber->subscribedTo(),
            static fn (
                array $carry,
                string $event
            ): array => self::addSubscriberToEvent(
                $carry,
                $event,
                $domainEventSubscriber
            ),
            $subscribers
        );
    }

    /**
     * @param array<DomainEventSubscriberInterface> $subscribers
     *
     * @return array<int, array<DomainEventSubscriberInterface>>
     */
    private static function addSubscriberToEvent(
        array $subscribers,
        string $event,
        DomainEventSubscriberInterface $domainEventSubscriber
    ): array {
        $subscribers[$event][] = $domainEventSubscriber;
        return $subscribers;
    }

    private static function unflatten(): callable
    {
        return static fn ($value): array => [$value];
    }

    private function firstParameterClassFrom(
        ReflectionMethod $reflectionMethod
    ): string {
        /** @var ReflectionNamedType $firstParameterType */
        $firstParameterType = $reflectionMethod->getParameters()[0]->getType();

        if ($firstParameterType === null) {
            throw new LogicException(
                'Missing type hint for the first parameter of __invoke'
            );
        }

        return $firstParameterType->getName();
    }

    private function hasOnlyOneParameter(
        ReflectionMethod $reflectionMethod
    ): bool {
        return $reflectionMethod->getNumberOfParameters() === 1;
    }
}
