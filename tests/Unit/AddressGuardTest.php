<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Tests\Unit;

use IndianOpinion\TldrBlock\Admin\SettingsPage;
use IndianOpinion\TldrBlock\Admin\SiteHealth;
use IndianOpinion\TldrBlock\Llm\AddressGuard;
use IndianOpinion\TldrBlock\Llm\ClientFactory;
use IndianOpinion\TldrBlock\Settings;
use IndianOpinion\TldrBlock\Tests\Stubs\WpStub;
use IndianOpinion\TldrBlock\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The OpenAI-compatible base URL receives the API key from the server, so
 * local and private addresses are refused unless the site opts in (#26).
 */
final class AddressGuardTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function refused(): array
    {
        return [
            'loopback' => ['https://127.0.0.1:8956/tldr-block'],
            'loopback 2' => ['https://127.0.0.2/v1'],
            'localhost name' => ['https://localhost/v1'],
            'private 10' => ['https://10.0.0.5/v1'],
            'private 172' => ['https://172.16.3.4/v1'],
            'private 192' => ['https://192.168.1.10/v1'],
            'link-local metadata' => ['https://169.254.169.254/latest'],
            'this network' => ['https://0.0.0.0/v1'],
            'shared address space' => ['https://100.64.0.1/v1'],
            'ipv6 loopback' => ['https://[::1]/v1'],
            'ipv6 unique local' => ['https://[fd00::1]/v1'],
            'ipv6 link-local' => ['https://[fe80::1]/v1'],
            'ipv4-mapped loopback' => ['https://[::ffff:127.0.0.1]/v1'],
            'plain http to a LAN host' => ['http://10.0.0.5:8956/tldr'],
            'plain http to a public host' => ['http://8.8.8.8/v1'],
            'unresolvable host' => ['https://no-such-host.invalid/v1'],
        ];
    }

    #[DataProvider('refused')]
    public function testRefusedByDefault(string $url): void
    {
        self::assertNotSame('', AddressGuard::refusal($url));
    }

    public function testPublicHttpsAddressIsAllowed(): void
    {
        self::assertSame('', AddressGuard::refusal('https://8.8.8.8/v1'));
        self::assertSame('', AddressGuard::refusal('https://[2001:4860:4860::8888]/v1'));
        self::assertSame('', AddressGuard::refusal(''));
    }

    public function testOptInAllowsALocalProvider(): void
    {
        add_filter('tldr_block_allow_local_base_url', fn (bool $allow, string $url): bool => str_contains($url, '10.0.0.5'), 10, 2);
        self::assertSame('', AddressGuard::refusal('http://10.0.0.5:8956/tldr'));
        self::assertNotSame('', AddressGuard::refusal('https://127.0.0.1/v1'), 'the opt-in is per URL');
    }

    public function testSaveDoesNotStoreARefusedUrlAndSaysWhy(): void
    {
        Settings::update(['provider' => 'compatible', 'base_url' => 'https://8.8.8.8/v1']);
        WpStub::$userId = 1;
        SettingsPage::save(['provider' => 'compatible', 'base_url' => 'https://127.0.0.1:8956/tldr-block'], '', false);
        self::assertSame('https://8.8.8.8/v1', Settings::get()['base_url']);
        $notice = get_transient(SettingsPage::NOTICE . '_1');
        self::assertIsString($notice);
        self::assertStringContainsString('The base URL was not saved.', $notice);

        Settings::update(['base_url' => 'https://169.254.169.254/latest']);
        self::assertSame('https://8.8.8.8/v1', Settings::get()['base_url']);
    }

    public function testStoredLocalUrlFromAnEarlierVersionIsNotCalled(): void
    {
        remove_all_filters('tldr_block_client');
        Settings::saveApiKey('test-key');
        // Written straight to the option, as 0.1.0 would have stored it.
        WpStub::$options[1][Settings::OPTION] = array_merge(
            (array) get_option(Settings::OPTION, []),
            ['provider' => 'compatible', 'base_url' => 'https://127.0.0.1:8956/tldr-block', 'models' => ['m-1']]
        );
        self::assertNull(ClientFactory::caller());
        self::assertStringContainsString('client configuration failed', implode("\n", $this->logLines));
        self::assertStringContainsString('loopback', implode("\n", SiteHealth::test()['problems']));
        self::assertStringContainsString('notice-error', SettingsPage::html());

        add_filter('tldr_block_allow_local_base_url', fn (): bool => true);
        self::assertNotNull(ClientFactory::caller());
    }
}
