<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event;

use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Domain\Bus\Event\DomainEventSubscriberInterface;
use App\Shared\Domain\Bus\Event\EventBusInterface;
use App\Shared\Infrastructure\Bus\MessageBusFactory;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\NoHandlerForMessageException;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\MessageBusInterface;

readonly class InMemorySymfonyEventBus implements EventBusInterface
{
    private MessageBusInterface $bus;

    /**
     * @param iterable<DomainEventSubscriberInterface> $subscribers
     */
    public function __construct(
        MessageBusFactory $messageBusFactory,
        iterable $subscribers
    ) {
        $this->bus = $this->initializeBus($messageBusFactory, $subscribers);
    }

    public function publish(DomainEvent ...$events): void
    {
        array_walk($events, [$this, 'dispatchEvent']);
    }

    /**
     * @param iterable<DomainEventSubscriberInterface> $subscribers
     */
    private function initializeBus(
        MessageBusFactory $messageBusFactory,
        iterable $subscribers
    ): MessageBus {
        return $messageBusFactory->create($subscribers);
    }

    private function dispatchEvent(DomainEvent $domainEvent): void
    {
        try {
            $this->bus->dispatch($domainEvent);
        } catch (NoHandlerForMessageException) {
            throw new EventNotRegisteredException($domainEvent);
        } catch (HandlerFailedException $exception) {
            throw $exception->getPrevious() ?? $exception;
        }
    }
}
