<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use VilnaCRM\MessengerKafka\Event\InboundEventHandlerInterface;

/**
 * @psalm-api an application registers it in config/bundles.php
 */
final class VilnaCrmMessengerKafkaBundle extends AbstractBundle
{
    protected string $extensionAlias = 'vilnacrm_messenger_kafka';

    public function getPath(): string
    {
        return dirname(__DIR__);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->import('../config/definition.php');
    }

    /**
     * @param array<string, array<string, bool|float|int|string|null>> $config
     */
    public function loadExtension(
        array $config,
        Configurator\ContainerConfigurator $container,
        ContainerBuilder $builder
    ): void {
        $parameters = $container->parameters();
        array_walk($config, fn (array $values, string $section) => array_walk(
            $values,
            fn (
                bool|float|int|string|null $value,
                string $name
            ) => $parameters->set(
                implode('.', [$this->extensionAlias, $section, $name]),
                $value
            )
        ));

        $container->import('../config/services.php');
        $builder
            ->registerForAutoconfiguration(InboundEventHandlerInterface::class)
            ->addTag('vilnacrm_messenger_kafka.inbound_handler');
    }
}
