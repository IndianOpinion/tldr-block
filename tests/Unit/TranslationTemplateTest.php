<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The shipped translation template covers every translatable string in the
 * PHP code (#21). When this fails, regenerate languages/tldr-block.pot as
 * CONTRIBUTING.md describes.
 */
final class TranslationTemplateTest extends TestCase
{
    private const POT = __DIR__ . '/../../languages/tldr-block.pot';

    public function testTemplateIsShippedWithTheDomainPath(): void
    {
        self::assertFileExists(self::POT);
        $header = (string) file_get_contents(__DIR__ . '/../../tldr-block.php', false, null, 0, 2000);
        self::assertMatchesRegularExpression('/^ \* Text Domain:\s+tldr-block$/m', $header);
        self::assertMatchesRegularExpression('/^ \* Domain Path:\s+\/languages$/m', $header);
    }

    public function testEveryPhpStringIsInTheTemplate(): void
    {
        $pot = self::msgids();
        $missing = [];
        $found = 0;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../src', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            $pattern = "/\\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*,\\s*'tldr-block'\\s*\\)/";
            preg_match_all($pattern, $code, $m);
            foreach ($m[1] as $raw) {
                $found++;
                $text = str_replace(["\\'", '\\\\'], ["'", '\\'], $raw);
                if (!isset($pot[$text])) {
                    $missing[] = $text;
                }
            }
        }
        self::assertGreaterThan(100, $found, 'the scan found the strings');
        self::assertSame([], $missing, 'regenerate languages/tldr-block.pot');
    }

    /** @return array<string, true> */
    private static function msgids(): array
    {
        $lines = file(self::POT, FILE_IGNORE_NEW_LINES) ?: [];
        $ids = [];
        $current = null;
        foreach ($lines as $line) {
            if (str_starts_with($line, 'msgid "')) {
                $current = self::unquote(substr($line, 6));
            } elseif ($current !== null && str_starts_with($line, '"')) {
                $current .= self::unquote($line);
            } else {
                if ($current !== null && $current !== '') {
                    $ids[$current] = true;
                }
                $current = null;
            }
        }
        if ($current !== null && $current !== '') {
            $ids[$current] = true;
        }

        return $ids;
    }

    private static function unquote(string $quoted): string
    {
        return stripcslashes(substr(trim($quoted), 1, -1));
    }
}
