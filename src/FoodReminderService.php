<?php

namespace CookApp;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped by the settings renderer.

/** Per-site, opt-in reminders. No email or cron event is created by default. */
class FoodReminderService extends AbstractService {
    const HOOK = 'cookbook_food_diary_reminder';

    public function settings_key(): string {
        return '_cookbook_food_reminder_' . get_current_blog_id();
    }

    private function attempt_key(): string {
        return $this->settings_key() . '_last_attempt';
    }

    private function sent_key(): string {
        return $this->settings_key() . '_last_sent';
    }

    public function sanitize_settings( array $raw ): array {
        $mode = $raw['mode'] ?? 'off';
        if ( ! in_array( $mode, [ 'off', 'missing', 'daily' ], true ) ) {
            throw new \InvalidArgumentException( __( 'Choose a reminder mode.', 'cook-app' ) );
        }
        $time = $raw['time'] ?? '20:00';
        if ( ! is_string( $time ) || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
            if ( $mode !== 'off' ) {
                throw new \InvalidArgumentException( __( 'Choose a valid reminder time.', 'cook-app' ) );
            }
            $time = '20:00';
        }
        return compact( 'mode', 'time' );
    }

    public function settings( int $user_id = 0 ): array {
        $value = get_user_meta( $user_id ?: get_current_user_id(), $this->settings_key(), true );
        try {
            return $this->sanitize_settings( is_array( $value ) ? $value : [] );
        } catch ( \InvalidArgumentException $error ) {
            return [ 'mode' => 'off', 'time' => '20:00' ];
        }
    }

    public function next_run( \DateTimeImmutable $now, string $time ): \DateTimeImmutable {
        $settings = $this->sanitize_settings( [ 'mode' => 'daily', 'time' => $time ] );
        [ $hour, $minute ] = array_map( 'intval', explode( ':', $settings['time'] ) );
        $next = $now->setTime( $hour, $minute );
        return $next <= $now ? $now->modify( '+1 day' )->setTime( $hour, $minute ) : $next;
    }

    public function should_remind( array $settings, string $date, array $entries, string $last_attempt = '' ): bool {
        $settings = $this->sanitize_settings( $settings );
        if ( $settings['mode'] === 'off' || $last_attempt === $date ) {
            return false;
        }
        if ( $settings['mode'] === 'daily' ) {
            return true;
        }
        foreach ( $entries as $entry ) {
            if ( $entry['date'] === $date && $entry['kind'] === 'eaten' ) {
                return false;
            }
        }
        return true;
    }

    public function sync_schedule( int $user_id ): bool {
        $settings = $this->settings( $user_id );
        $cleared = wp_clear_scheduled_hook( self::HOOK, [ $user_id ], true );
        if ( is_wp_error( $cleared ) || $cleared === false ) {
            return false;
        }
        if ( $settings['mode'] === 'off' ) {
            return true;
        }
        $next = $this->next_run( current_datetime(), $settings['time'] );
        $scheduled = wp_schedule_single_event( $next->getTimestamp(), self::HOOK, [ $user_id ], true );
        return ! is_wp_error( $scheduled ) && $scheduled !== false;
    }

    public function message( string $date ): array {
        $url = add_query_arg( [ 'date' => $date, 'view' => 'eaten' ], home_url( '/cook-app/diary' ) );
        return [
            'subject' => __( 'A reminder to update your food diary', 'cook-app' ),
            'body' => __( 'Take a moment to record what you ate today.', 'cook-app' ) . "\n\n" . $url . "\n\n"
                . __( 'You can change or turn off these reminders in Cook App settings:', 'cook-app' ) . "\n" . home_url( '/cook-app/settings#food-reminders' ),
        ];
    }

    public function run( int $user_id ): void {
        $user = get_userdata( $user_id );
        $settings = $this->settings( $user_id );
        if ( ! $user || ! user_can( $user, 'read' ) || $settings['mode'] === 'off' ) {
            return;
        }
        $now = current_datetime();
        // Recompute the next local time each day so DST does not shift the reminder hour.
        if ( ! wp_next_scheduled( self::HOOK, [ $user_id ] ) ) {
            wp_schedule_single_event( $this->next_run( $now, $settings['time'] )->getTimestamp(), self::HOOK, [ $user_id ] );
        }
        if ( $now->format( 'H:i' ) < $settings['time'] || ! is_email( $user->user_email ) ) {
            return;
        }
        $date = $now->format( 'Y-m-d' );
        $entries = $this->services->foodTracking()->entries( $date, '', $user_id );
        $lock_key = 'cookbook_food_reminder_lock_' . $user_id;
        $now_timestamp = $now->getTimestamp();
        $old_lock = (int) get_option( $lock_key, 0 );
        if ( $old_lock && $old_lock < $now_timestamp - 600 ) {
            delete_option( $lock_key );
        }
        // Options have unique names, unlike user-meta rows: concurrent cron requests cannot both send.
        if ( ! add_option( $lock_key, $now_timestamp, '', false ) ) {
            return;
        }
        try {
            wp_cache_delete( $user_id, 'user_meta' );
            $settings = $this->settings( $user_id );
            $last_attempt = (string) get_user_meta( $user_id, $this->attempt_key(), true );
            if ( ! $this->should_remind( $settings, $date, $entries, $last_attempt ) ) {
                return;
            }
            // Record before handing off to mail, so retries cannot spam the same day.
            if ( ! update_user_meta( $user_id, $this->attempt_key(), $date ) ) {
                return;
            }
            $message = $this->message( $date );
            if ( wp_mail( $user->user_email, $message['subject'], $message['body'] ) ) {
                update_user_meta( $user_id, $this->sent_key(), $date );
            }
        } finally {
            delete_option( $lock_key );
        }
    }

    public function status( int $user_id = 0 ): array {
        $user_id = $user_id ?: get_current_user_id();
        return [
            'next' => wp_next_scheduled( self::HOOK, [ $user_id ] ),
            'attempt' => (string) get_user_meta( $user_id, $this->attempt_key(), true ),
            'sent' => (string) get_user_meta( $user_id, $this->sent_key(), true ),
        ];
    }

    public function handle_settings(): void {
        if ( ! is_user_logged_in() ) {
            wp_die( esc_html__( 'Not allowed.', 'cook-app' ), 403 );
        }
        check_admin_referer( 'cookbook_food_reminders' );
        $raw = isset( $_POST['reminder'] ) && is_array( $_POST['reminder'] ) ? wp_unslash( $_POST['reminder'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by sanitize_settings().
        $flash = [];
        try {
            $settings = $this->sanitize_settings( $raw );
            $user_id = get_current_user_id();
            update_user_meta( $user_id, $this->settings_key(), $settings );
            if ( $this->settings( $user_id ) !== $settings ) {
                throw new \RuntimeException( __( 'Could not save reminder settings. Please try again.', 'cook-app' ) );
            }
            if ( ! $this->sync_schedule( $user_id ) ) {
                throw new \RuntimeException( __( 'Reminder settings saved, but WordPress could not update the schedule. Save again to retry.', 'cook-app' ) );
            }
            $flash['message'] = __( 'Reminder settings saved.', 'cook-app' );
        } catch ( \Exception $error ) {
            $flash['error'] = $error->getMessage();
        }
        set_transient( 'cookbook_food_flash_' . get_current_user_id(), $flash, 300 );
        wp_safe_redirect( home_url( '/cook-app/settings#food-reminders' ) );
        exit;
    }

    public function delete_user_schedule( int $user_id ): void {
        wp_clear_scheduled_hook( self::HOOK, [ $user_id ] );
    }

    public function deactivate(): void {
        wp_unschedule_hook( self::HOOK );
    }

    public function activate(): void {
        $users = get_users( [ 'meta_key' => $this->settings_key(), 'fields' => 'ID' ] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only runs on activation to restore explicitly enabled reminders.
        foreach ( $users as $user_id ) {
            if ( $this->settings( (int) $user_id )['mode'] !== 'off' ) {
                $this->sync_schedule( (int) $user_id );
            }
        }
    }
}
