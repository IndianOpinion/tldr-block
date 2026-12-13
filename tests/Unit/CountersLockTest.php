<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Tests\Unit;

use IndianOpinion\TldrBlock\Clock;
use IndianOpinion\TldrBlock\Counters;
use IndianOpinion\TldrBlock\Tests\Stubs\WpStub;
use IndianOpinion\TldrBlock\Tests\TestCase;

/**
 * The counter lock row carries an owner token, so a holder that overran its
 * expiry and was taken over cannot release the new holder's lock (#27).
 */
final class CountersLockTest extends TestCase
{
    protected function tearDown(): void
    {
        self::setHeld(null);
        parent::tearDown();
    }

    public function testOverrunHolderDoesNotReleaseTheTakeoverHoldersLock(): void
    {
        // Holder A takes the lock, then stalls past the 30 second expiry.
        self::assertTrue(Counters::acquire());
        $a = self::held();
        self::assertIsString($a);
        self::assertSame($a, self::row());

        // Holder B takes it over.
        Clock::freeze(self::NOW + 31);
        self::assertTrue(Counters::acquire());
        $b = self::held();
        self::assertIsString($b);
        self::assertNotSame($a, $b);

        // A finally releases: B's row must survive.
        self::setHeld($a);
        Counters::release();
        self::assertSame($b, self::row());
        self::assertStringContainsString('lock was taken over before release', implode("\n", $this->logLines));

        // C cannot enter while B still holds the lock.
        self::assertFalse(Counters::acquire());

        // B releases its own row, and the lock is free again.
        self::setHeld($b);
        Counters::release();
        self::assertNull(self::row());
        self::assertTrue(Counters::acquire());
        Counters::release();
        self::assertNull(self::row());
    }

    public function testReleaseWithoutHoldingIsANoOp(): void
    {
        WpStub::$options[1][Counters::LOCK] = (string) (self::NOW + 30) . ':someoneelse';
        Counters::release();
        self::assertSame((string) (self::NOW + 30) . ':someoneelse', self::row());
    }

    public function testBareExpiryFromEarlierVersionIsReadAsAnExpiry(): void
    {
        WpStub::$options[1][Counters::LOCK] = (string) (self::NOW + 10);
        self::assertFalse(Counters::acquire());

        WpStub::$options[1][Counters::LOCK] = (string) (self::NOW - 1);
        self::assertTrue(Counters::acquire());
        self::assertMatchesRegularExpression('/^' . (self::NOW + 30) . ':[0-9a-f]{16}$/', (string) self::row());
        Counters::release();
        self::assertNull(self::row());
    }

    public function testFallbackWithoutDatabaseLayerAlsoChecksTheOwner(): void
    {
        $wpdb = $GLOBALS['wpdb'];
        unset($GLOBALS['wpdb']);
        try {
            self::assertTrue(Counters::acquire());
            $a = self::held();
            Clock::freeze(self::NOW + 31);
            self::assertTrue(Counters::acquire());
            $b = self::held();

            self::setHeld($a);
            Counters::release();
            self::assertSame($b, self::row());
            self::assertFalse(Counters::acquire());

            self::setHeld($b);
            Counters::release();
            self::assertNull(self::row());
        } finally {
            $GLOBALS['wpdb'] = $wpdb;
        }
    }

    private static function row(): ?string
    {
        $v = WpStub::$options[1][Counters::LOCK] ?? null;

        return $v === null ? null : (string) $v;
    }

    private static function held(): ?string
    {
        $p = new \ReflectionProperty(Counters::class, 'held');

        /** @var ?string */
        return $p->getValue();
    }

    private static function setHeld(?string $value): void
    {
        (new \ReflectionProperty(Counters::class, 'held'))->setValue(null, $value);
    }
}
