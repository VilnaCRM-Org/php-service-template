<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Observability;

/** The Prometheus text format. */
final class PrometheusText
{
    /**
     * @param array<string, float|int> $values series => value
     */
    public static function render(string $prefix, array $values): string
    {
        ksort($values);
        $lines = [];
        foreach ($values as $series => $value) {
            // The type of a family stands once, before its first series.
            $type = self::type($prefix, $series);
            $lines[$type] = $type;
            $lines[$series] = sprintf('%s_%s %s', $prefix, $series, $value);
        }

        return implode("\n", $lines) . "\n";
    }

    public static function series(
        string $name,
        string $label,
        string $value
    ): string {
        $escaped = addcslashes($value, "\\\"\n");

        return sprintf('%s{%s="%s"}', $name, $label, $escaped);
    }

    private static function type(string $prefix, string $series): string
    {
        $name = explode('{', $series)[0];
        $type = match (str_ends_with($name, '_total')) {
            true => 'counter',
            false => 'gauge',
        };

        return sprintf('# TYPE %s_%s %s', $prefix, $name, $type);
    }
}
