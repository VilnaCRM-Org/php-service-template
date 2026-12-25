<?php

declare(strict_types=1);

/*
 * Prints what a service may rely on of packages/messenger-kafka, one fact a
 * line, sorted: classes and their public members, configuration, commands,
 * transport options, metrics, tables and the envelope. The classes are the ones
 * that the README of the package calls public. scripts/ci/check-package.sh
 * compares the output of two versions.
 */

use Symfony\Component\Config\Definition\ArrayNode;
use Symfony\Component\Config\Definition\NodeInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use VilnaCRM\MessengerKafka as Package;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$package = dirname(__DIR__, 2) . '/packages/messenger-kafka';
$public = [
    Package\VilnaCrmMessengerKafkaBundle::class,
    Package\Envelope\EventEnvelope::class,
    Package\Envelope\NotificationId::class,
    Package\Event\InboundEvent::class,
    Package\Event\InboundEventHandlerInterface::class,
    Package\Event\OutboundEvent::class,
    Package\Exception\BrokerUnavailable::class,
    Package\Exception\DatabaseUnavailable::class,
    Package\Exception\InvalidConfiguration::class,
    Package\Exception\InvalidEnvelope::class,
    Package\Exception\OutboxOutsideTransaction::class,
    Package\Exception\RecordRefused::class,
    Package\Idempotency\IdempotencyMiddleware::class,
    Package\Kafka\BrokerProbeInterface::class,
    Package\Observability\MetricsInterface::class,
    Package\Outbox\OutboxWriter::class,
];
// The container builds these; nobody calls their constructors.
$services = [
    Package\Outbox\OutboxWriter::class,
    Package\Idempotency\IdempotencyMiddleware::class,
];
$lines = [];

$parameter = static fn (ReflectionParameter $it): string => sprintf(
    '%s %s$%s%s',
    $it->getType() ?? 'any',
    $it->isVariadic() ? '...' : '',
    $it->getName(),
    $it->isDefaultValueAvailable() ? ' (optional)' : ''
);
$method = static fn (ReflectionMethod $it): string => sprintf(
    '%smethod %s(%s): %s',
    $it->isStatic() ? 'static ' : '',
    $it->getName(),
    implode(', ', array_map($parameter, $it->getParameters())),
    $it->getReturnType() ?? 'none'
);

foreach ($public as $name) {
    $class = new ReflectionClass($name);
    $kind = $class->isInterface() ? 'interface' : 'class';
    $parents = array_filter([
        ...$class->getInterfaceNames(),
        get_parent_class($name),
    ]);
    $facts = array_map(static fn (string $it): string => "is {$it}", $parents);
    foreach ($class->getReflectionConstants() as $it) {
        if ($it->isPublic() && $it->class === $name) {
            $facts[] = "constant {$it->name} = " . json_encode($it->getValue());
        }
    }
    foreach ($class->getProperties(ReflectionProperty::IS_PUBLIC) as $it) {
        if ($it->class === $name) {
            $facts[] = "property {$it->getType()} \${$it->name}";
        }
    }
    foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $it) {
        $built = $it->isConstructor() && in_array($name, $services, true);
        if ($it->class === $name && ! $built) {
            $facts[] = $method($it);
        }
    }
    $lines[] = "{$kind} {$name}";
    foreach ($facts as $fact) {
        $lines[] = "{$kind} {$name} {$fact}";
    }
}

$describe = static function (
    NodeInterface $node,
    string $path
) use (&$describe, &$lines): void {
    if ($node instanceof ArrayNode) {
        foreach ($node->getChildren() as $child) {
            $describe($child, "{$path}.{$child->getName()}");
        }

        return;
    }
    $lines[] = "configuration {$path} " . ($node->isRequired()
        ? 'is required'
        : 'defaults to ' . json_encode($node->getDefaultValue()));
};
$tree = (new Package\VilnaCrmMessengerKafkaBundle())
    ->getContainerExtension()
    ?->getConfiguration([], new ContainerBuilder())
    ?->getConfigTreeBuilder()
    ->buildTree()
    ?? throw new RuntimeException('The bundle has no configuration.');
$describe($tree, $tree->getName());

$options = (new ReflectionClassConstant(
    Package\Transport\KafkaTransportOptionsFactory::class,
    'DEFAULTS'
))->getValue();
foreach ($options as $option => $default) {
    $lines[] = "transport option {$option} defaults to "
        . json_encode($default);
}

$construct = new ReflectionMethod(Command::class, '__construct');
foreach ((array) glob("{$package}/src/Command/*.php") as $file) {
    $name = Package::class . '\\Command\\' . basename((string) $file, '.php');
    $command = (new ReflectionClass($name))->newInstanceWithoutConstructor();
    $construct->invoke($command);
    $lines[] = "command {$command->getName()}";
    foreach ($command->getDefinition()->getOptions() as $option) {
        $lines[] = "command {$command->getName()} option --{$option->getName()}"
            . ' defaults to ' . json_encode($option->getDefault());
    }
}

$sources = '';
$files = new RecursiveDirectoryIterator("{$package}/src");
foreach (new RecursiveIteratorIterator($files) as $file) {
    $sources .= $file->isFile() ? file_get_contents($file->getPathname()) : '';
}
$metric = "/'((consumer|outbox)_([a-z_]+_(total|seconds)|pending))'/";
preg_match_all($metric, $sources, $metrics);
foreach ($metrics[1] as $name) {
    $lines[] = "metric <prefix>_{$name}";
}

// Whitespace and comments of the SQL mean nothing.
$sql = (string) file_get_contents("{$package}/resources/tables.sql");
$sql = (string) preg_replace(['/--.*$/m', '/\s+/'], ['', ' '], $sql);
foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    $lines[] = "table {$statement}";
}
$schema = "{$package}/resources/event-envelope.schema.json";
$schema = json_decode((string) file_get_contents($schema), true);
// The texts of the schema mean nothing to a program.
$withoutTexts = static function (array $node) use (&$withoutTexts): array {
    foreach (['description', 'title', '$id'] as $text) {
        if (is_string($node[$text] ?? null)) {
            unset($node[$text]);
        }
    }

    return array_map(
        static fn (mixed $value) => match (is_array($value)) {
            true => $withoutTexts($value),
            false => $value,
        },
        $node
    );
};
$schema = $withoutTexts($schema);
$lines[] = 'envelope ' . json_encode($schema, JSON_UNESCAPED_SLASHES);

$lines = array_unique($lines);
sort($lines, SORT_STRING);
echo implode("\n", $lines) . "\n";
