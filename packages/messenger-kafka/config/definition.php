<?php

declare(strict_types=1);

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;

return static function (DefinitionConfigurator $definition): void {
    $definition->rootNode()->children()
        ->arrayNode('client')->isRequired()->children()
            ->scalarNode('bootstrap_servers')->isRequired()->end()
            ->scalarNode('client_id')->isRequired()->end()
            ->scalarNode('security_protocol')->defaultValue('plaintext')->end()
            ->scalarNode('sasl_mechanism')->defaultValue('SCRAM-SHA-512')->end()
            ->scalarNode('sasl_username')->defaultValue('')->end()
            ->scalarNode('sasl_password')->defaultValue('')->end()
            ->scalarNode('ca_file')->defaultValue('')->end()
            ->scalarNode('delivery_timeout_ms')->defaultValue(5000)->end()
            ->booleanNode('require_encryption')->defaultTrue()->end()
        ->end()->end()
        ->arrayNode('outbox')->addDefaultsIfNotSet()->children()
            ->scalarNode('batch_size')->defaultValue(100)->end()
            ->scalarNode('poll_interval_ms')->defaultValue(500)->end()
            ->scalarNode('lease_ms')->defaultValue(30000)->end()
        ->end()->end()
        ->arrayNode('metrics')->isRequired()->children()
            ->scalarNode('prefix')->isRequired()->end()
            ->scalarNode('snapshot_file')->defaultValue('')->end()
            ->scalarNode('heartbeat_file')->defaultValue('')->end()
        ->end()->end()
    ->end();
};
