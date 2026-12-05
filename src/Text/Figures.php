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

    /** Scripts written without spaces between words. */
    private const NO_SPACE = '\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Bopomofo}'
        . '\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}\p{Tibetan}';

    /**
     * A number: digits with optional separators. Digits glued after a
     * letter of a script that puts spaces between words are part of a name
     * (`COVID19`, `iPhone16`, `G20`, `H5N1`, `PM2.5`), and such names are
     * often written without the digits elsewhere. That whole glued run,
     * with any decimal or digits after a comma, is matched as `glued` and
     * skipped, so no tail of it comes back as a figure; a comma followed by
     * digits and a letter ends it (`iPhone16,256GB` gives 256).
     *
     * In Chinese, Japanese, Korean, Thai and similar scripts a figure
     * follows a character directly (`共有100人`, `2026年12月5日`), so a digit
     * next to one of their characters is a figure.
     *
     * Also figures: an amount straight after a currency short form that
     * starts a word (`Rs500`, `INR500`, `PKR500`, `Tk500`, `Rp5000`,
     * `रु500`), an `x` between two figures (`10x20`), a fiscal or calendar
     * period (`FY24`, `FY2025`, `CY25`, `Q3`, `H1`, `Q3FY25`; see PERIOD),
     * digits followed by letters (`10km`, `5G`, `2nd`) and an amount after
     * a symbol (`₹500`, `$5`).
     */
    /**
     * A fiscal or calendar period whose digits are a figure: `FY` or `CY`
     * with two or four digits, `Q` with 1 to 4, `H` with 1 or 2, and a
     * quarter or half glued to a year (`Q3FY25`). Case-sensitive, whole
     * word only: `fy24`, `XFY24`, `Q7`, `H5N1`, `H1B` and `Q3.5` stay names.
     * Each lookbehind branch has a fixed length.
     */
    private const PERIOD_END = '(?![\p{L}\p{M}\p{Nd}]|[.,]\p{Nd})';

    private const PERIOD = '(?<period>'
        . '(?:(?<=(?<![\p{L}\p{M}\p{Nd}])(?:FY|CY))|(?<=(?<![\p{L}\p{M}\p{Nd}])(?:Q[1-4]|H[12])(?:FY|CY)))'
        . '(?:[0-9]{4}|[0-9]{2})' . self::PERIOD_END
        . '|(?:(?<=(?<![\p{L}\p{M}\p{Nd}])Q)[1-4]|(?<=(?<![\p{L}\p{M}\p{Nd}])H)[12])'
        . '(?:(?=(?:FY|CY)(?:[0-9]{4}|[0-9]{2})' . self::PERIOD_END . ')|' . self::PERIOD_END . ')'
        . ')';

    private const NUMBER = '/(?:'
        . '(?<!\p{Nd})(?:(?<![\p{L}\p{M}])|(?<=[' . self::NO_SPACE . ']))'
        . '(?:(?i:Rs|Re|Tk|Rp|INR|USD|EUR|GBP|AED|PKR|LKR|NPR|BDT)(?=\p{Nd})|(?:रु|रू)(?=\p{Nd}))?'
        . '|(?<=\p{Nd}[xX])'
        . ')(?<figure>\p{Nd}+(?:[,.\x{066B}\x{066C}]\p{Nd}+)*)'
        . '|' . self::PERIOD
        . '|(?<=[\p{L}\p{M}])(?<![' . self::NO_SPACE . '])'
        . '(?<glued>\p{Nd}+(?:[.\x{066B}]\p{Nd}+|[,\x{066C}]\p{Nd}+(?![\p{L}\p{M}\p{Nd}]))*)/u';

    /**
     * @return list<string> normalised numbers, in order of first appearance
     */
    public static function extract(string $text): array
    {
        if (preg_match_all(self::NUMBER, $text, $m, PREG_SET_ORDER) === false) {
            return [];
        }
        $out = [];
        foreach ($m as $match) {
            if (isset($match['glued'])) {
                // A name such as COVID19 or PM2.5: skipped as one piece.
                continue;
            }
            $raw = ($match['period'] ?? '') !== '' ? $match['period'] : ($match['figure'] ?? '');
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
