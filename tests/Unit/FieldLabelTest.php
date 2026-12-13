<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Tests\Unit;

use IndianOpinion\TldrBlock\Admin\PostsColumn;
use IndianOpinion\TldrBlock\Admin\ReviewScreen;
use IndianOpinion\TldrBlock\Admin\SettingsPage;
use IndianOpinion\TldrBlock\Settings;
use IndianOpinion\TldrBlock\Tests\TestCase;

/**
 * Every visible form field on the admin screens has an accessible name: a
 * label whose for matches its id, a wrapping label, or aria-label (#22).
 */
final class FieldLabelTest extends TestCase
{
    public function testEverySettingsFieldIsLabelled(): void
    {
        $fields = self::unlabelled(SettingsPage::html());
        self::assertSame([], $fields['unlabelled']);
        self::assertGreaterThanOrEqual(30, $fields['count'], 'the whole form was parsed');
    }

    public function testSettingsFieldsAreLabelledWithTheRowHeading(): void
    {
        $html = SettingsPage::html();
        self::assertStringContainsString('<label for="tldr-block-min-words">Minimum words</label>', $html);
        self::assertStringContainsString('id="tldr-block-min-words"', $html);
        self::assertStringContainsString('<label for="tldr-block-api-key">API key</label>', $html);
    }

    public function testKeyFromConstantHasNoDanglingLabel(): void
    {
        putenv('TLDR_BLOCK_API_KEY=env-key-1234');
        try {
            $html = SettingsPage::html();
        } finally {
            putenv('TLDR_BLOCK_API_KEY');
        }
        self::assertStringNotContainsString('for="tldr-block-api-key"', $html);
        self::assertSame([], self::unlabelled($html)['unlabelled']);
    }

    public function testReviewAndPostsListFiltersAreLabelled(): void
    {
        self::assertSame([], self::unlabelled(ReviewScreen::html())['unlabelled']);
        Settings::update(['post_types' => ['post']]);
        ob_start();
        PostsColumn::dropdown('post');
        $html = (string) ob_get_clean();
        $r = self::unlabelled($html);
        self::assertSame(1, $r['count']);
        self::assertSame([], $r['unlabelled']);
    }

    /**
     * @return array{count: int, unlabelled: list<string>}
     */
    private static function unlabelled(string $html): array
    {
        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xpath = new \DOMXPath($doc);

        $for = [];
        foreach ($xpath->query('//label[@for]') ?: [] as $label) {
            if ($label instanceof \DOMElement) {
                $for[$label->getAttribute('for')] = true;
            }
        }
        $ids = [];
        $count = 0;
        $missing = [];
        foreach ($xpath->query('//input|//select|//textarea') ?: [] as $field) {
            if (!$field instanceof \DOMElement) {
                continue;
            }
            $type = strtolower($field->getAttribute('type'));
            if (in_array($type, ['hidden', 'submit', 'button'], true)) {
                continue;
            }
            $count++;
            $id = $field->getAttribute('id');
            if ($id !== '') {
                self::assertArrayNotHasKey($id, $ids, 'ids are unique: ' . $id);
                $ids[$id] = true;
            }
            $wrapped = $xpath->query('ancestor::label', $field);
            $named = $field->getAttribute('aria-label') !== ''
                || ($id !== '' && isset($for[$id]))
                || ($wrapped !== false && $wrapped->length > 0);
            if (!$named) {
                $missing[] = $field->getAttribute('name');
            }
        }

        return ['count' => $count, 'unlabelled' => $missing];
    }
}
