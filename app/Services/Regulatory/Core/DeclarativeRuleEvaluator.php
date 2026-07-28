<?php

namespace App\Services\Regulatory\Core;

use App\Services\Regulatory\Exceptions\RegulatoryException;

final class DeclarativeRuleEvaluator
{
    /**
     * @return list<string>
     */
    public static function allowedOperators(): array
    {
        return [
            'equals',
            'not_equals',
            'in',
            'not_in',
            'exists',
            'not_exists',
            'greater_than',
            'greater_or_equal',
            'less_than',
            'less_or_equal',
            'contains_value',
        ];
    }

    /**
     * @param  array<string, mixed>  $predicate
     * @param  array<string, mixed>  $facts
     */
    public function matches(array $predicate, array $facts): bool
    {
        return $this->evaluateNode($predicate, $facts);
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    public function hasPath(array $facts, string $path): bool
    {
        [$exists] = $this->path($facts, $path);

        return $exists;
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    public function value(array $facts, string $path): mixed
    {
        [, $value] = $this->path($facts, $path);

        return $value;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, mixed>  $facts
     */
    private function evaluateNode(array $node, array $facts): bool
    {
        if (array_key_exists('all', $node)) {
            $children = is_array($node['all']) ? $node['all'] : [];

            return $children !== [] && collect($children)->every(
                fn (mixed $child): bool => is_array($child) && $this->evaluateNode($child, $facts)
            );
        }

        if (array_key_exists('any', $node)) {
            $children = is_array($node['any']) ? $node['any'] : [];

            return $children !== [] && collect($children)->contains(
                fn (mixed $child): bool => is_array($child) && $this->evaluateNode($child, $facts)
            );
        }

        if (array_key_exists('none', $node)) {
            $children = is_array($node['none']) ? $node['none'] : [];

            return collect($children)->doesntContain(
                fn (mixed $child): bool => is_array($child) && $this->evaluateNode($child, $facts)
            );
        }

        $field = trim((string) ($node['field'] ?? ''));
        $operator = trim((string) ($node['operator'] ?? ''));
        if ($field === '' || ! in_array($operator, self::allowedOperators(), true)) {
            throw new RegulatoryException(
                'REG.RULE.PREDICATE_INVALID',
                'Regulatory rule contains an invalid declarative predicate.',
                ['field' => $field, 'operator' => $operator]
            );
        }

        [$exists, $actual] = $this->path($facts, $field);
        $expected = $node['value'] ?? null;

        return match ($operator) {
            'exists' => $exists && $actual !== null && $actual !== '',
            'not_exists' => ! $exists || $actual === null || $actual === '',
            'equals' => $exists && $this->equal($actual, $expected),
            'not_equals' => ! $exists || ! $this->equal($actual, $expected),
            'in' => $exists && is_array($expected) && $this->containsExact($expected, $actual),
            'not_in' => ! $exists || ! is_array($expected) || ! $this->containsExact($expected, $actual),
            'contains_value' => $exists && is_array($actual) && $this->containsExact($actual, $expected),
            'greater_than' => $exists && is_numeric($actual) && is_numeric($expected)
                && (float) $actual > (float) $expected,
            'greater_or_equal' => $exists && is_numeric($actual) && is_numeric($expected)
                && (float) $actual >= (float) $expected,
            'less_than' => $exists && is_numeric($actual) && is_numeric($expected)
                && (float) $actual < (float) $expected,
            'less_or_equal' => $exists && is_numeric($actual) && is_numeric($expected)
                && (float) $actual <= (float) $expected,
        };
    }

    private function equal(mixed $actual, mixed $expected): bool
    {
        if (is_numeric($actual) && is_numeric($expected)) {
            return (float) $actual === (float) $expected;
        }

        if (is_string($actual) && is_string($expected)) {
            return $this->normalizeIdentifier($actual) === $this->normalizeIdentifier($expected);
        }

        return $actual === $expected;
    }

    /**
     * @param  array<int|string, mixed>  $values
     */
    private function containsExact(array $values, mixed $expected): bool
    {
        foreach ($values as $value) {
            if ($this->equal($value, $expected)) {
                return true;
            }
        }

        return false;
    }

    private function normalizeIdentifier(string $value): string
    {
        return mb_strtolower(trim($value), 'UTF-8');
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array{bool, mixed}
     */
    private function path(array $facts, string $path): array
    {
        $value = $facts;
        foreach (explode('.', $path) as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return [false, null];
            }

            $value = $value[$segment];
        }

        return [true, $value];
    }
}
