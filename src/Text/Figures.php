<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Text;

/**
 * Figure check (PRD case 41): numbers in the summary must appear in the
 * source text after both are normalised to ASCII digits with thousands
 * separators removed.
 *
 * Separators are read by the shape of the number, never by locale:
 *
 * - A comma or full stop is a thousands separator only where it fits a
 *   Western (`1,234,567`, `1.234.567`) or Indian (`1,00,000`) grouping.
 * - A number with both marks takes the last one as the decimal point when
 *   the rest fits a grouping: `1,234.56` and `1.234,56` are both 1234.56.
 * - A single comma that cannot be a separator (`3,5`, `0,75`) is a decimal
 *   comma. A single full stop is a decimal point.
 * - `3,500` cannot be told apart from a decimal comma with three decimals.
 *   It is read as 3500, the usual reading in English and Indian copy.
 * - Anything else (`3,5,7`, `1.2.3`) keeps its full stops and loses its
 *   commas, the same on both sides, as before.
 *
 * The Arabic decimal and thousands separators (U+066B, U+066C) are not
 * ambiguous and are always read as such.
 */
final class Figures
{
    /** Code points of the digit zero in the common decimal digit blocks. */
    private const ZEROS = [
        0x0660, 0x06F0, 0x07C0, 0x0966, 0x09E6, 0x0A66, 0x0AE6, 0x0B66, 0x0BE6, 0x0C66,
        0x0CE6, 0x0D66, 0x0DE6, 0x0E50, 0x0ED0, 0x0F20, 0x1040, 0x17E0, 0x1810, 0xFF10,
    ];

    /**
     * @return list<string> normalised numbers, in order of first appearance
     */
    public static function extract(string $text): array
    {
        if (preg_match_all('/\p{Nd}+(?:[,.\x{066B}\x{066C}]\p{Nd}+)*/u', $text, $m) === false) {
            return [];
        }
        $out = [];
        foreach ($m[0] as $raw) {
            $n = self::normalise($raw);
            if ($n !== '' && !in_array($n, $out, true)) {
                $out[] = $n;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $summaryParts
     * @return list<string> numbers in the summary that are not in the source
     */
    public static function unverified(array $summaryParts, string $source): array
    {
        $known = array_flip(self::extract($source));
        $missing = [];
        foreach ($summaryParts as $part) {
            foreach (self::extract($part) as $n) {
                if (!isset($known[$n]) && !in_array($n, $missing, true)) {
                    $missing[] = $n;
                }
            }
        }

        return $missing;
    }

    public static function normalise(string $raw): string
    {
        $chars = preg_split('//u', $raw, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return '';
        }
        // ASCII digits first, separators kept as they are.
        $ascii = '';
        foreach ($chars as $ch) {
            $ascii .= in_array($ch, [',', '.', "\u{066B}", "\u{066C}"], true) ? $ch : (string) self::digitValue($ch);
        }
        if (preg_match('/[\x{066B}\x{066C}]/u', $ascii) === 1) {
            return str_replace([',', "\u{066C}", "\u{066B}"], ['', '', '.'], $ascii);
        }

        return self::readSeparators($ascii);
    }

    /**
     * Read the commas and full stops of a number made of ASCII digits.
     */
    private static function readSeparators(string $n): string
    {
        $hasComma = str_contains($n, ',');
        $hasDot = str_contains($n, '.');
        if (!$hasComma && !$hasDot) {
            return $n;
        }
        if ($hasComma && $hasDot) {
            $decimal = strrpos($n, ',') > strrpos($n, '.') ? ',' : '.';
            $group = $decimal === ',' ? '.' : ',';
            $cut = (int) strrpos($n, $decimal);
            $integer = substr($n, 0, $cut);
            if (!str_contains($integer, $decimal) && self::isGrouped($integer, $group)) {
                return str_replace($group, '', $integer) . '.' . substr($n, $cut + 1);
            }

            return str_replace(',', '', $n);
        }
        $mark = $hasComma ? ',' : '.';
        // A lone full stop (`1.234`) is a decimal point, never a grouping.
        if (($mark === ',' || substr_count($n, '.') > 1) && self::isGrouped($n, $mark)) {
            return str_replace($mark, '', $n);
        }
        if (substr_count($n, $mark) === 1) {
            return str_replace($mark, '.', $n);
        }

        return str_replace(',', '', $n);
    }

    /**
     * True when every $mark in $n is a thousands separator: Western groups of
     * three (`1,234,567`) or Indian groups of two before a final three
     * (`12,34,567`). A leading zero (`0,500`) is never a grouping.
     */
    private static function isGrouped(string $n, string $mark): bool
    {
        $q = preg_quote($mark, '/');
        if (preg_match('/^[1-9]\d{0,2}(?:' . $q . '\d{3})+$/', $n) === 1) {
            return true;
        }

        return $mark === ',' && preg_match('/^[1-9]\d?(?:,\d{2})+,\d{3}$/', $n) === 1;
    }

    private static function digitValue(string $ch): int
    {
        if (class_exists(\IntlChar::class)) {
            $v = \IntlChar::charDigitValue($ch);
            if (is_int($v) && $v >= 0) {
                return $v;
            }
        }
        $cp = mb_ord($ch, 'UTF-8');
        if ($cp >= 0x30 && $cp <= 0x39) {
            return $cp - 0x30;
        }
        foreach (self::ZEROS as $zero) {
            if ($cp >= $zero && $cp <= $zero + 9) {
                return $cp - $zero;
            }
        }

        return 0;
    }
}
