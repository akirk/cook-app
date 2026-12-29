<?php

use CookApp\ServiceContainer;
use PHPUnit\Framework\TestCase;

class FoodReminderServiceTest extends TestCase {
    /** @dataProvider reminder_cases */
    public function test_reminders_respect_consent_logged_food_and_daily_deduplication( string $mode, array $entries, string $attempt, bool $expected ): void {
        $reminders = ( new ServiceContainer() )->foodReminders();
        $this->assertSame( $expected, $reminders->should_remind( [ 'mode' => $mode, 'time' => '20:00' ], '2026-12-29', $entries, $attempt ) );
    }

    public static function reminder_cases(): array {
        $planned = [ 'date' => '2026-12-29', 'kind' => 'planned' ];
        $eaten = [ 'date' => '2026-12-29', 'kind' => 'eaten' ];
        return [
            'off is never consent' => [ 'off', [], '', false ],
            'empty diary' => [ 'missing', [], '', true ],
            'planning is not eating' => [ 'missing', [ $planned ], '', true ],
            'logged food suppresses conditional reminder' => [ 'missing', [ $eaten ], '', false ],
            'retrospective food does not suppress today' => [ 'missing', [ [ 'date' => '2026-12-28', 'kind' => 'eaten' ] ], '', true ],
            'explicit every day mode' => [ 'daily', [ $eaten ], '', true ],
            'already attempted today' => [ 'daily', [], '2026-12-29', false ],
        ];
    }

    /** @dataProvider local_time_cases */
    public function test_next_reminder_keeps_the_local_hour_across_daylight_saving_changes( string $now, string $expected ): void {
        $reminders = ( new ServiceContainer() )->foodReminders();
        $next = $reminders->next_run( new DateTimeImmutable( $now, new DateTimeZone( 'Europe/Berlin' ) ), '20:00' );
        $this->assertSame( $expected, $next->format( 'Y-m-d H:i P' ) );
    }

    public static function local_time_cases(): array {
        return [
            'same day before reminder' => [ '2026-12-29 19:59:00', '2026-12-29 20:00 +01:00' ],
            'exact time schedules next day' => [ '2026-12-29 20:00:00', '2026-12-30 20:00 +01:00' ],
            'spring forward is a 23-hour day' => [ '2026-03-28 20:01:00', '2026-03-29 20:00 +02:00' ],
            'fall back is a 25-hour day' => [ '2026-10-24 20:01:00', '2026-10-25 20:00 +01:00' ],
        ];
    }

    public function test_disabling_is_possible_even_if_the_time_field_is_invalid(): void {
        $reminders = ( new ServiceContainer() )->foodReminders();
        $this->assertSame( [ 'mode' => 'off', 'time' => '20:00' ], $reminders->sanitize_settings( [ 'mode' => 'off', 'time' => 'invalid' ] ) );
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Choose a valid reminder time.' );
        $reminders->sanitize_settings( [ 'mode' => 'daily', 'time' => '24:00' ] );
    }
}
