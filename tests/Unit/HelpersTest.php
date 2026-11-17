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

    public function testFormatTimeTodayShowsOnlyHoursAndMinutes(): void
    {
        $now = new DateTimeImmutable('2026-11-12 15:00', new DateTimeZone('Europe/Lisbon'));
        $this->assertSame('10:42', format_time('2026-11-12 10:42:13+00', $now));
    }

    public function testFormatTimeOtherDayShowsDate(): void
    {
        $now = new DateTimeImmutable('2026-11-12 15:00', new DateTimeZone('Europe/Lisbon'));
        $this->assertSame('11/11 23:59', format_time('2026-11-11 23:59:00+00', $now));
    }

    public function testFormatTimeConvertsToLisbon(): void
    {
        // Summer time: Lisbon is UTC+1, so 23:30 UTC on 1 July is 00:30 on 2 July in Lisbon.
        $now = new DateTimeImmutable('2026-07-02 09:00', new DateTimeZone('Europe/Lisbon'));
        $this->assertSame('00:30', format_time(new DateTimeImmutable('2026-07-01 23:30:00+00'), $now));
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
