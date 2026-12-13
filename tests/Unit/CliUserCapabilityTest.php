<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Tests\Unit;

use IndianOpinion\TldrBlock\Cli\Command;
use IndianOpinion\TldrBlock\Queue;
use IndianOpinion\TldrBlock\Settings;
use IndianOpinion\TldrBlock\Tests\Stubs\WpStub;
use IndianOpinion\TldrBlock\Tests\TestCase;

/**
 * WP-CLI without --user is trusted like the shell; with --user, the named
 * user's capabilities apply to the commands that change state (#25).
 */
final class CliUserCapabilityTest extends TestCase
{
    private const SUBSCRIBER = 7;

    public function testSubscriberCannotPauseOrResume(): void
    {
        WpStub::user(self::SUBSCRIBER, ['read']);
        $cmd = new Command();

        self::assertStopped(fn () => $cmd->pause());
        self::assertSame('on', Settings::get()['generation']);

        Settings::update(['generation' => 'off']);
        self::assertStopped(fn () => $cmd->resume());
        self::assertSame('off', Settings::get()['generation']);
        self::assertStringContainsString('manage_options', implode("\n", \WP_CLI::$lines));
    }

    public function testSubscriberCannotRunBackfillOrGenerate(): void
    {
        $id = $this->post(800);
        WpStub::$cron = [];
        WpStub::user(self::SUBSCRIBER, ['read']);
        $cmd = new Command();

        self::assertStopped(fn () => $cmd->backfill([], []));
        self::assertStopped(fn () => $cmd->run([], []));
        self::assertStopped(fn () => $cmd->generate([(string) $id], []));
        self::assertSame([], WpStub::events(Queue::EVENT));
    }

    public function testEditorMayGenerateButNotForce(): void
    {
        $id = $this->post(800);
        WpStub::$cron = [];
        WpStub::user(3, ['read', 'edit_posts', 'edit_others_posts']);
        $cmd = new Command();

        try {
            $cmd->generate([(string) $id], ['force' => true]);
            self::fail('expected --force to be refused');
        } catch (\WP_CLI_Stop) {
        }
        self::assertStringContainsString('Error: forbidden', implode("\n", \WP_CLI::$lines));
        self::assertSame([], WpStub::events(Queue::EVENT));
    }

    public function testAdministratorAndTheTrustedShellStillWork(): void
    {
        $cmd = new Command();
        WpStub::user(1, ['read', 'edit_posts', 'edit_others_posts', 'manage_options']);
        $cmd->pause();
        self::assertSame('off', Settings::get()['generation']);
        $cmd->resume();
        self::assertSame('on', Settings::get()['generation']);

        WpStub::$userId = 0;
        $cmd->pause();
        self::assertSame('off', Settings::get()['generation']);
        $cmd->resume();
        self::assertSame('on', Settings::get()['generation']);
        self::assertStringNotContainsString('Error:', implode("\n", \WP_CLI::$lines));
    }

    private static function assertStopped(callable $fn): void
    {
        try {
            $fn();
        } catch (\WP_CLI_Stop $e) {
            self::assertStringContainsString('Nothing was changed', $e->getMessage());
            return;
        }
        self::fail('expected the command to stop with an error');
    }
}
