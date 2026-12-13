<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock;

use IndianOpinion\TldrBlock\Integrations\GenQueue;

/**
 * Activation and deactivation. Deactivation removes the plugin's scheduled
 * events, so nothing fires while the plugin is off, and keeps every setting
 * and summary. Posts that were waiting in the queue are parked as deferred;
 * activation schedules the sweep that queues them again.
 */
final class Lifecycle
{
    public const BATCH = 500;
    /** Seconds after activation before the sweep re-queues parked posts. */
    public const RESUME_DELAY = 60;

    public static function register(string $file): void
    {
        if (!function_exists('register_deactivation_hook')) {
            return;
        }
        register_activation_hook($file, [self::class, 'activate']);
        register_deactivation_hook($file, [self::class, 'deactivate']);
    }

    public static function deactivate(mixed $networkWide = false): void
    {
        self::each((bool) $networkWide, [self::class, 'deactivateSite']);
    }

    public static function activate(mixed $networkWide = false): void
    {
        self::each((bool) $networkWide, [self::class, 'activateSite']);
    }

    public static function deactivateSite(): void
    {
        do {
            $ids = self::idsWithStatus('queued');
            foreach ($ids as $id) {
                GenQueue::cancel($id);
                PostState::patchJob($id, ['next_run' => null]);
                PostState::setStatus($id, 'deferred');
            }
        } while (count($ids) === self::BATCH);
        wp_unschedule_hook(Queue::EVENT);
        wp_unschedule_hook(Queue::SWEEP_EVENT);
    }

    public static function activateSite(): void
    {
        if (self::idsWithStatus('deferred', 1) === []) {
            return;
        }
        if (wp_next_scheduled(Queue::SWEEP_EVENT) === false) {
            wp_schedule_single_event(Clock::now() + self::RESUME_DELAY, Queue::SWEEP_EVENT);
        }
    }

    /** @param callable(): void $fn */
    private static function each(bool $networkWide, callable $fn): void
    {
        if (!$networkWide || !is_multisite()) {
            $fn();
            return;
        }
        $offset = 0;
        do {
            $sites = get_sites(['fields' => 'ids', 'number' => 100, 'offset' => $offset]);
            foreach ($sites as $siteId) {
                switch_to_blog((int) $siteId);
                $fn();
                restore_current_blog();
            }
            $offset += 100;
        } while (count($sites) === 100);
    }

    /** @return list<int> */
    private static function idsWithStatus(string $status, int $limit = self::BATCH): array
    {
        $ids = get_posts([
            'post_type' => 'any', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => $limit,
            'no_found_rows' => true, 'meta_key' => PostState::STATUS, 'meta_value' => $status, 'suppress_filters' => true,
        ]);

        return array_values(array_map('intval', $ids));
    }
}
