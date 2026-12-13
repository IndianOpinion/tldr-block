<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Tests\Unit;

use IndianOpinion\TldrBlock\Admin\Input;
use IndianOpinion\TldrBlock\Admin\SettingsPage;
use IndianOpinion\TldrBlock\Admin\TermFields;
use IndianOpinion\TldrBlock\Modes;
use IndianOpinion\TldrBlock\Settings;
use IndianOpinion\TldrBlock\Tests\Stubs\WpStub;
use IndianOpinion\TldrBlock\Tests\TestCase;

/**
 * The cost cap is bounded like the other caps, and a request field sent as
 * an array is read as empty without a PHP warning (#24). The suite fails on
 * warnings, so a cast of an array would fail these tests.
 */
final class SettingsBoundsTest extends TestCase
{
    public function testCostCapIsBounded(): void
    {
        WpStub::user(1, ['manage_options']);
        SettingsPage::save(['cost_cap' => '999999999999'], '', false);
        self::assertSame(Settings::COST_CAP_MAX, Settings::get()['cost_cap']);

        Settings::update(['cost_cap' => '1e400']);
        self::assertSame(Settings::COST_CAP_MAX, Settings::get()['cost_cap']);

        Settings::update(['cost_cap' => '2.5']);
        self::assertSame(2.5, Settings::get()['cost_cap']);

        Settings::update(['cost_cap' => ['5']]);
        self::assertSame(2.5, Settings::get()['cost_cap'], 'an array is ignored');

        Settings::update(['cost_cap' => '-1']);
        self::assertSame(2.5, Settings::get()['cost_cap'], 'a negative figure is ignored');

        Settings::update(['cost_cap' => '']);
        self::assertNull(Settings::get()['cost_cap']);
    }

    public function testArrayFieldsReadAsEmpty(): void
    {
        self::assertSame('', Input::text(['k' => ['a', 'b']], 'k'));
        self::assertSame('', Input::text([], 'k'));
        self::assertSame('7', Input::text(['k' => 7], 'k'));
        self::assertSame("it's", Input::text(['k' => "it\\'s"], 'k'));
    }

    public function testArrayValuesInSettingsFormDoNotWarn(): void
    {
        WpStub::user(1, ['manage_options']);
        $fields = [];
        foreach (array_keys(Settings::defaults()) as $k) {
            $fields[$k] = ['x' => 'y'];
        }
        $before = Settings::get();
        SettingsPage::save($fields, '', false);
        $after = Settings::get();
        self::assertSame($before['cost_cap'], $after['cost_cap']);
        self::assertSame($before['daily_cap'], $after['daily_cap']);
        self::assertSame($before['heading'], $after['heading']);
    }

    public function testCategoryFormWithArrayFieldsDoesNotWarn(): void
    {
        $cat = WpStub::addTerm('Opinion');
        WpStub::user(1, ['manage_categories']);
        $_POST = ['_tldr_block_term_nonce' => ['nonce-tldr_block_term'], 'tldr_block_mode' => ['off'], 'tldr_block_min_words' => ['800']];
        try {
            TermFields::save($cat);
        } finally {
            $_POST = [];
        }
        self::assertSame('inherit', Modes::termMode($cat));
    }
}
