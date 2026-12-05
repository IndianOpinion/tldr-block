<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Text;

/**
 * Splits text into words the way the plugin counts them (PRD case 2).
 *
 * A word is a run of letters, combining marks and digits (Unicode classes
 * L, M and N). Combining marks stay with the word they follow, so an Indic
 * word counts once. The zero width joiner and non-joiner (U+200D, U+200C)
 * are part of the spelling of many words in Malayalam, Hindi, Bengali,
 * Kannada, Sinhala, Persian and other scripts, so they stay inside the word
 * too; on their own they are not a word. Scripts written without spaces
 * (Han, Hiragana, Katakana, Thai, Lao, Khmer, Myanmar) count one word per
 * two characters.
 */
final class WordCounter
{
    private const NO_SPACE = '\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}';

    /** Zero width non-joiner and zero width joiner. */
    private const JOINERS = '\x{200C}\x{200D}';

    /**
     * @return list<string>
     */
    public static function words(string $text): array
    {
        if ($text === '') {
            return [];
        }
        // Fast path: no script written without spaces.
        if (preg_match('/[' . self::NO_SPACE . ']/u', $text) !== 1) {
            $simple = '/[\p{L}\p{M}\p{N}][\p{L}\p{M}\p{N}' . self::JOINERS . ']*/u';

            return preg_match_all($simple, $text, $found) === false ? [] : $found[0];
        }
        // A no-space run is one character class repeated, not a repeated
        // group: a group like (?:[...]\p{M}*)+ uses stack for every
        // character and fails on a long run (from about 8,600 characters
        // with the JIT), and a failed match would count as 0 words. Joiners
        // go inside the class, so they neither break a run nor count.
        $pattern = '/[' . self::NO_SPACE . '][' . self::NO_SPACE . '\p{M}' . self::JOINERS . ']*'
            . '|(?![' . self::NO_SPACE . '])[\p{L}\p{M}\p{N}]'
            . '(?:(?![' . self::NO_SPACE . '])[\p{L}\p{M}\p{N}' . self::JOINERS . '])*/u';
        if (preg_match_all($pattern, $text, $matches) === false) {
            return [];
        }
        $words = [];
        foreach ($matches[0] as $run) {
            if (preg_match('/^[' . self::NO_SPACE . ']/u', $run) === 1) {
                foreach (self::pairs($run) as $pair) {
                    $words[] = $pair;
                }
                continue;
            }
            $words[] = $run;
        }

        return $words;
    }

    public static function count(string $text): int
    {
        return count(self::words($text));
    }

    /**
     * Cut a run of a no-space script into two-character words. A character
     * is a base letter plus any combining marks and joiners that follow it.
     *
     * @return list<string>
     */
    private static function pairs(string $run): array
    {
        $char = '/[^\p{M}' . self::JOINERS . '][\p{M}' . self::JOINERS . ']*/u';
        if (preg_match_all($char, $run, $chars) === false) {
            return [$run];
        }
        $out = [];
        foreach (array_chunk($chars[0], 2) as $chunk) {
            $out[] = implode('', $chunk);
        }

        return $out;
    }
}
