<?php

namespace App\Collections;

/** Options remain stored values. Only renamed options need display metadata. */
final class ChoiceLabels
{
    private const SEPARATOR = ' | ';

    public static function parse(string $text, array $prior): array
    {
        $options = $labels = [];
        // A value created before aliases existed may itself contain the separator.
        $literal = array_filter($prior, fn ($key) => str_contains($key, self::SEPARATOR));
        usort($literal, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach (preg_split('/\R/', $text, -1, PREG_SPLIT_NO_EMPTY) as $line) {
            $line = trim($line);
            [$key, $label] = array_pad(explode(self::SEPARATOR, $line, 2), 2, null);
            foreach ($literal as $old) {
                if ($line === $old || str_starts_with($line, $old.self::SEPARATOR)) {
                    $key = $old;
                    $label = $line === $old ? null : substr($line, strlen($old.self::SEPARATOR));
                    break;
                }
            }
            $options[] = $key = trim($key);
            if ($label !== null && trim($label) !== $key) {
                $labels[$key] = trim($label);
            }
        }

        return compact('options', 'labels');
    }

    public static function pairs(array $field): array
    {
        $pairs = [];
        foreach ((array) ($field['options'] ?? []) as $option) {
            $key = Choices::scalar($option);
            $pairs[$key] = Choices::scalar($field['labels'][$key] ?? $key);
        }

        return $pairs;
    }

    public static function lines(array $field): string
    {
        $lines = [];
        foreach (self::pairs($field) as $key => $label) {
            $lines[] = (string) $key === $label ? $label : $key.self::SEPARATOR.$label;
        }

        return implode("\n", $lines);
    }

    public static function display(array $field, mixed $value): string
    {
        return implode(', ', array_map(fn ($key) => $field['labels'][$key] ?? $key, (array) $value));
    }
}
