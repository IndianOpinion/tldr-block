<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Tests\Unit;

use IndianOpinion\TldrBlock\Lifecycle;
use IndianOpinion\TldrBlock\PostState;
use IndianOpinion\TldrBlock\Queue;
use IndianOpinion\TldrBlock\Settings;
use IndianOpinion\TldrBlock\Tests\Stubs\WpStub;
use IndianOpinion\TldrBlock\Tests\TestCase;

/**
 * Deactivation removes the plugin's scheduled events and parks queued
 * posts; activation brings them back through the sweep (#23).
 */
final class LifecycleTest extends TestCase
{
    private const FILE = '/plugins/tldr-block/tldr-block.php';

    public function testDeactivationUnschedulesEverythingAndActivationResumes(): void
    {
        Lifecycle::register(self::FILE);
        $a = $this->post(800, [], [], 1);
        $b = $this->post(800, [], [], 2);
        $this->save($a);
        $this->save($b);
        Queue::scheduleSweep();
        self::assertCount(2, WpStub::events(Queue::EVENT));
        self::assertNotSame([], WpStub::events(Queue::SWEEP_EVENT));
        self::assertSame('queued', PostState::status($a));

        do_action('deactivate_' . plugin_basename(self::FILE), false);

        self::assertSame([], WpStub::events(Queue::EVENT));
        self::assertSame([], WpStub::events(Queue::SWEEP_EVENT));
        self::assertSame('deferred', PostState::status($a));
        self::assertSame('deferred', PostState::status($b));
        self::assertSame('on', Settings::get()['default_mode'], 'settings are kept');

        do_action('activate_' . plugin_basename(self::FILE), false);
        $sweep = WpStub::events(Queue::SWEEP_EVENT);
        self::assertCount(1, $sweep);
        self::assertSame(self::NOW + Lifecycle::RESUME_DELAY, $sweep[0]['ts']);

        // The sweep queues both posts again.
        Queue::sweep();
        self::assertCount(2, WpStub::events(Queue::EVENT));
        self::assertSame('queued', PostState::status($a));
    }

    public function testActivationWithNothingParkedSchedulesNothing(): void
    {
        Lifecycle::activate(false);
        self::assertSame([], WpStub::events(Queue::SWEEP_EVENT));
    }

    public function testNetworkDeactivationCoversEverySite(): void
    {
        WpStub::$multisite = true;
        WpStub::$sites = [1, 2];
        foreach ([1, 2] as $blog) {
            switch_to_blog($blog);
            Settings::update(['default_mode' => 'on']);
            $this->save($this->post(800, [], [], 10 + $blog));
            self::assertCount(1, WpStub::events(Queue::EVENT), "blog $blog before");
            restore_current_blog();
        }
        Lifecycle::deactivate(true);
        foreach ([1, 2] as $blog) {
            switch_to_blog($blog);
            self::assertSame([], WpStub::events(Queue::EVENT), "blog $blog");
            restore_current_blog();
        }
    }
}
