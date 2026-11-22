<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class HelpersTest extends TestCase
{
    public function testEscapesHtmlAndQuotes(): void
    {
        $this->assertSame('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', e('<script>alert("x")</script>'));
        $this->assertSame('O&apos;Neil', e("O'Neil"));
        $this->assertSame('', e(null));
        $this->assertSame('42', e(42));
    }

    /** #33: a time always says which day; times are Europe/Lisbon (NF8). */
    private static function lisbon(string $local): DateTimeImmutable
    {
        return new DateTimeImmutable($local, new DateTimeZone('Europe/Lisbon'));
    }

    public function testFormatTimeSaysTodayYesterdayOrTheDate(): void
    {
        $now = self::lisbon('2026-11-22 00:05');   // just after midnight
        $this->assertSame('Today 00:01', format_time(self::lisbon('2026-11-22 00:01'), $now));
        $this->assertSame('Yesterday 23:59', format_time(self::lisbon('2026-11-21 23:59'), $now));
        $this->assertSame('Yesterday 00:00', format_time(self::lisbon('2026-11-21 00:00'), $now));
        $this->assertSame('20 Nov 23:59', format_time(self::lisbon('2026-11-20 23:59'), $now));
        $this->assertSame('3 Jan 09:15', format_time(self::lisbon('2026-01-03 09:15'), $now));
        $this->assertSame('31 Dec 2025 21:40', format_time(self::lisbon('2025-12-31 21:40'), $now), 'other year: with the year');
    }

    public function testFormatTimeUsesLisbonDaysNotUtc(): void
    {
        // Summer time: Lisbon is UTC+1, so 23:30 UTC on 1 July is 00:30 on 2 July in Lisbon: today, not yesterday.
        $now = self::lisbon('2026-07-02 09:00');
        $this->assertSame('Today 00:30', format_time(new DateTimeImmutable('2026-07-01 23:30:00+00'), $now));
        $this->assertSame('Yesterday 23:29', format_time(new DateTimeImmutable('2026-07-01 22:29:00+00'), $now));
    }

    /** Inside a sentence: "Sent today at 15:00", "since yesterday at 21:40", "on 20 Nov at 09:15". */
    public function testFormatTimeInASentence(): void
    {
        $now = self::lisbon('2026-11-22 15:30');
        $this->assertSame('today at 15:00', format_time(self::lisbon('2026-11-22 15:00'), $now, inSentence: true));
        $this->assertSame('yesterday at 21:40', format_time(self::lisbon('2026-11-21 21:40'), $now, inSentence: true));
        $this->assertSame('on 20 Nov at 09:15', format_time(self::lisbon('2026-11-20 09:15'), $now, inSentence: true));
        $this->assertSame('on 20 Nov 2025 at 09:15', format_time(self::lisbon('2025-11-20 09:15'), $now, inSentence: true));
    }

    public function testTimeTagCarriesTheFullDateAndTime(): void
    {
        $now = self::lisbon('2026-11-22 15:30');
        $this->assertSame(
            '<time datetime="2026-11-22T15:00:00+00:00" title="Sunday 22 November 2026, 15:00">Today 15:00</time>',
            time_tag(new DateTimeImmutable('2026-11-22 15:00:00+00'), now: $now),
        );
        $this->assertSame(
            '<time datetime="2026-07-02T00:30:00+01:00" title="Thursday 2 July 2026, 00:30">today at 00:30</time>',
            time_tag(new DateTimeImmutable('2026-07-01 23:30:00+00'), inSentence: true, now: self::lisbon('2026-07-02 09:00')),
        );
    }

    public function testCsrfValidOnlyForMatchingToken(): void
    {
        $_SESSION = [];
        $token = csrf_token();
        $this->assertSame(64, strlen($token));
        $this->assertSame($token, csrf_token(), 'token is stable within a session');
        $this->assertTrue(csrf_valid($token));
        $this->assertFalse(csrf_valid('wrong'));
        $this->assertFalse(csrf_valid(null));
        $this->assertStringContainsString('name="csrf_token"', csrf_field());
        $_SESSION = [];
        $this->assertFalse(csrf_valid(''), 'no session token means nothing is valid');
    }

    public function testFlashMessagesAreReturnedOnce(): void
    {
        $_SESSION = [];
        flash('success', 'Order #1042 submitted.');
        $this->assertSame([['type' => 'success', 'message' => 'Order #1042 submitted.']], take_flashes());
        $this->assertSame([], take_flashes());
    }

    public function testUrlUsesBaseUrl(): void
    {
        $saved = $GLOBALS['__pharmaflow_config'] ?? [];
        config_set(['base_url' => 'https://example.org/~u/pharmaflow/public/']);
        $this->assertSame('https://example.org/~u/pharmaflow/public/ward/orders.php', url('/ward/orders.php'));
        config_set($saved);
    }

    /** Ids from the request: positive and within PostgreSQL's INTEGER range, else null (no HTTP 500). */
    public function testParseIdAcceptsOnlyDatabaseIds(): void
    {
        $this->assertSame(1, parse_id('1'));
        $this->assertSame(7, parse_id(7));
        $this->assertSame(2147483647, parse_id('2147483647'));
        foreach (['2147483648', '99999999999', '0', '-1', 'abc', '1abc', ' 1', '1.0', '', null, ['1']] as $bad) {
            $this->assertNull(parse_id($bad), var_export($bad, true));
        }
    }

    public function testFragmentVersionChangesOnlyWhenTheHtmlChanges(): void
    {
        $this->assertSame(fragment_version('<li>#1004</li>'), fragment_version('<li>#1004</li>'));
        $this->assertNotSame(fragment_version('<li>#1004</li>'), fragment_version('<li>#1005</li>'));
    }
}
