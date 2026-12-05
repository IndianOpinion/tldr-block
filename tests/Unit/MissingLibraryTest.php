<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Tests\Unit;

use Composer\Autoload\ClassLoader;
use IndianOpinion\TldrBlock\Admin\SettingsPage;
use IndianOpinion\TldrBlock\Admin\SiteHealth;
use IndianOpinion\TldrBlock\Eligibility;
use IndianOpinion\TldrBlock\Generator;
use IndianOpinion\TldrBlock\PostState;
use IndianOpinion\TldrBlock\Queue;
use IndianOpinion\TldrBlock\Settings;
use IndianOpinion\TldrBlock\Tests\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * A key and a model are saved but llm-json-php is not loaded, as happens
 * when the plugin is installed with Composer and the site does not load the
 * library. No call can be made, and every screen must say so.
 */
final class MissingLibraryTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMissingLibraryIsReportedAndNothingIsQueued(): void
    {
        $this->hideLibrary();
        remove_all_filters('tldr_block_client');
        Settings::saveApiKey('k-123456');
        Settings::update(['models' => 'vendor/model-a']);

        self::assertFalse(Settings::libraryLoaded());
        self::assertFalse(Settings::providerConfigured());

        $health = SiteHealth::test();
        self::assertSame('recommended', $health['status']);
        self::assertStringContainsString('llm-json-php library is not loaded', $health['description']);
        self::assertStringNotContainsString('A model provider is configured', $health['description']);

        $html = SettingsPage::html();
        self::assertStringContainsString('llm-json-php library is not loaded', $html);
        self::assertStringNotContainsString('Generation is off until an API key', $html);

        $id = $this->post(800);
        self::assertSame('no_provider', Eligibility::reason($id));
        $manual = Queue::manual($id);
        self::assertInstanceOf(\WP_Error::class, $manual);
        self::assertSame('no_provider', $manual->get_error_code());
        self::assertStringContainsString('llm-json-php library is not loaded', $manual->get_error_message());

        // A job already in the queue is skipped, not failed and retried.
        self::assertSame('skipped', Generator::run($id));
        self::assertArrayNotHasKey('last_error_class', PostState::job($id));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testOwnCallerNeedsNoLibrary(): void
    {
        $this->hideLibrary();
        // setUp() supplies a caller through the filter.
        self::assertFalse(Settings::libraryLoaded());
        self::assertTrue(Settings::providerConfigured());
        $health = SiteHealth::test();
        self::assertSame('good', $health['status']);
        self::assertStringNotContainsString('llm-json-php', $health['description']);
        self::assertStringNotContainsString('llm-json-php', SettingsPage::html());
    }

    /** Make the Composer autoloader forget llm-json-php for this process. */
    private function hideLibrary(): void
    {
        foreach (spl_autoload_functions() as $loader) {
            if (is_array($loader) && $loader[0] instanceof ClassLoader) {
                $loader[0]->setPsr4('IndianOpinion\\LlmJson\\', []);
            }
        }
        self::assertFalse(class_exists(\IndianOpinion\LlmJson\Client::class));
    }
}
