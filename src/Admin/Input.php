<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Admin;

/**
 * Reads one request field as a string. A field sent as an array (for
 * example `name[]=x`) reads as '' instead of being cast, which would raise
 * an "Array to string conversion" warning.
 */
final class Input
{
    /**
     * The unslashed value, not yet sanitised: callers still sanitise it.
     *
     * @param array<array-key, mixed> $source $_POST or $_GET
     */
    public static function text(array $source, string $key): string
    {
        $v = $source[$key] ?? '';
        if (!is_scalar($v)) {
            return '';
        }
        $v = wp_unslash((string) $v);

        return is_string($v) ? $v : '';
    }
}
