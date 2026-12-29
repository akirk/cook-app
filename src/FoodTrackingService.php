<?php

namespace CookApp;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exceptions become escaped flash messages, never raw output.

/** Personal food library and separate planned/eaten snapshots. */
class FoodTrackingService extends AbstractService {
    const FOOD_TYPE = 'cb-food';
    const ENTRY_TYPE = 'cb-food-entry';
    const META = '_cookbook_food_data';
    const DATE_META = '_cookbook_food_date';
    const TARGET = '_cookbook_calorie_target';

    public function fields(): array {
        return [
            'calories' => __( 'Calories (kcal)', 'cook-app' ),
            'fat' => __( 'Fat (g)', 'cook-app' ),
            'carbs' => __( 'Carbohydrates (g)', 'cook-app' ),
            'protein' => __( 'Protein (g)', 'cook-app' ),
            'fiber' => __( 'Fibre (g)', 'cook-app' ),
            'sugar' => __( 'Sugar (g)', 'cook-app' ),
            'salt' => __( 'Salt (g)', 'cook-app' ),
        ];
    }

    public function register(): void {
        foreach ( [ self::FOOD_TYPE => __( 'Saved foods', 'cook-app' ), self::ENTRY_TYPE => __( 'Food diary', 'cook-app' ) ] as $type => $label ) {
            register_post_type( $type, [
                'label' => $label, 'public' => false, 'publicly_queryable' => false,
                'show_ui' => false, 'show_in_rest' => false, 'rewrite' => false,
                'supports' => [ 'title', 'author' ],
            ] );
        }
    }

    public function date( string $value ): string {
        $date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
        if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
            throw new \InvalidArgumentException( __( 'Choose a valid date.', 'cook-app' ) );
        }
        return $value;
    }

    public function number( $value, bool $positive = false ): ?float {
        if ( $value === '' || $value === null ) {
            if ( $positive ) {
                throw new \InvalidArgumentException( __( 'Enter a quantity greater than zero.', 'cook-app' ) );
            }
            return null;
        }
        if ( ! is_scalar( $value ) ) {
            throw new \InvalidArgumentException( __( 'Enter a valid number.', 'cook-app' ) );
        }
        $value = str_replace( ',', '.', (string) $value );
        if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) || (float) $value < 0 || ( $positive && (float) $value <= 0 ) || (float) $value > 1000000 ) {
            throw new \InvalidArgumentException( __( 'Enter a valid non-negative number (quantity must be greater than zero).', 'cook-app' ) );
        }
        return (float) $value;
    }

    public function nutrition( array $raw ): array {
        $values = [];
        foreach ( $this->fields() as $key => $label ) {
            $values[ $key ] = $this->number( $raw[ $key ] ?? null );
        }
        return $values;
    }

    public function scale( array $nutrition, float $quantity ): array {
        $result = [];
        foreach ( $this->fields() as $key => $label ) {
            $result[ $key ] = isset( $nutrition[ $key ] ) ? round( $nutrition[ $key ] * $quantity, 3 ) : null;
        }
        return $result;
    }

    /** Unknown values remain unknown; known subtotals are explicitly marked incomplete. */
    public function totals( array $entries ): array {
        $values = array_fill_keys( array_keys( $this->fields() ), 0.0 );
        $missing = array_fill_keys( array_keys( $this->fields() ), 0 );
        foreach ( $entries as $entry ) {
            $scaled = $this->scale( $entry['nutrition'], $entry['quantity'] );
            foreach ( $scaled as $key => $value ) {
                if ( $value === null ) {
                    $missing[ $key ]++;
                } else {
                    $values[ $key ] += $value;
                }
            }
        }
        return [ 'values' => $values, 'missing' => $missing ];
    }

    /** Reject malformed imported records before backup restore writes anything. */
    public function validate_record( array $data ): void {
        if ( ! is_string( $data['serving'] ?? null ) || trim( $data['serving'] ) === '' || ! is_array( $data['nutrition'] ?? null ) ) {
            throw new \InvalidArgumentException( __( 'Invalid food record in backup.', 'cook-app' ) );
        }
        $this->nutrition( $data['nutrition'] );
        if ( isset( $data['date'] ) ) {
            $this->date( is_string( $data['date'] ) ? $data['date'] : '' );
            if ( ! is_string( $data['name'] ?? null ) || ! in_array( $data['kind'] ?? '', [ 'planned', 'eaten' ], true )
                || ! in_array( $data['slot'] ?? '', [ 'breakfast', 'lunch', 'dinner', 'snack' ], true )
                || ! is_int( $data['food_id'] ?? null ) || ! is_int( $data['source_entry_id'] ?? null ) ) {
                throw new \InvalidArgumentException( __( 'Invalid diary entry in backup.', 'cook-app' ) );
            }
            $this->number( $data['quantity'] ?? null, true );
        } elseif ( ! is_string( $data['source_url'] ?? null ) ) {
            throw new \InvalidArgumentException( __( 'Invalid food source in backup.', 'cook-app' ) );
        }
    }

    public function foods(): array {
        return get_posts( [ 'post_type' => self::FOOD_TYPE, 'post_status' => 'private', 'author' => get_current_user_id(), 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ] );
    }

    public function data( int $id ): array {
        $data = get_post_meta( $id, self::META, true );
        return is_array( $data ) ? $data : [];
    }

    public function entries( string $start, string $end = '' ): array {
        $posts = get_posts( [
            'post_type' => self::ENTRY_TYPE, 'post_status' => 'private', 'author' => get_current_user_id(),
            'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- personal diary date range.
            'meta_query' => [ [ 'key' => self::DATE_META, 'value' => [ $this->date( $start ), $this->date( $end ?: $start ) ], 'compare' => 'BETWEEN', 'type' => 'DATE' ] ],
        ] );
        $entries = [];
        foreach ( $posts as $post ) {
            $data = $this->data( $post->ID );
            if ( $data ) {
                $entries[ $post->ID ] = $data;
            }
        }
        return $entries;
    }

    public function owned( int $id, string $type ): \WP_Post {
        $post = get_post( $id );
        if ( ! $post || $post->post_type !== $type || (int) $post->post_author !== get_current_user_id() || $post->post_status !== 'private' ) {
            throw new \InvalidArgumentException( __( 'This food or diary entry is unavailable.', 'cook-app' ) );
        }
        return $post;
    }

    public function save_food( array $raw, int $id = 0 ): int {
        if ( $id ) {
            $this->owned( $id, self::FOOD_TYPE );
        }
        $name = sanitize_text_field( $raw['name'] ?? '' );
        $serving = sanitize_text_field( $raw['serving'] ?? '' );
        if ( $name === '' || $serving === '' ) {
            throw new \InvalidArgumentException( __( 'Enter a food name and describe one portion, for example “1 package (400 g)” or “100 g”.', 'cook-app' ) );
        }
        $data = [ 'serving' => $serving, 'source_url' => esc_url_raw( $raw['source_url'] ?? '' ), 'nutrition' => $this->nutrition( $raw ) ];
        $result = wp_insert_post( wp_slash( [ 'ID' => $id, 'post_type' => self::FOOD_TYPE, 'post_status' => 'private', 'post_author' => get_current_user_id(), 'post_title' => $name ] ), true );
        if ( is_wp_error( $result ) || ! $result ) {
            throw new \RuntimeException( __( 'Could not save food.', 'cook-app' ) );
        }
        update_post_meta( $result, self::META, wp_slash( $data ) );
        return (int) $result;
    }

    public function save_entry( array $raw, int $id = 0 ): int {
        $old = [];
        if ( $id ) {
            $this->owned( $id, self::ENTRY_TYPE );
            $old = $this->data( $id );
        }
        $date = $this->date( $raw['date'] ?? '' );
        $slot = $raw['slot'] ?? '';
        $kind = $id ? $old['kind'] : ( $raw['kind'] ?? '' );
        if ( ! in_array( $slot, [ 'breakfast', 'lunch', 'dinner', 'snack' ], true ) || ! in_array( $kind, [ 'planned', 'eaten' ], true ) ) {
            throw new \InvalidArgumentException( __( 'Choose a meal and whether it is planned or eaten.', 'cook-app' ) );
        }
        $quantity = $this->number( $raw['quantity'] ?? '', true );
        $food_id = absint( $raw['food_id'] ?? 0 );
        if ( $id && $food_id === (int) ( $old['food_id'] ?? 0 ) && $food_id ) {
            // Editing a historical portion does not replace its saved label values.
            $name = $old['name'];
            $serving = $old['serving'];
            $nutrition = $old['nutrition'];
        } elseif ( $food_id ) {
            $food = $this->owned( $food_id, self::FOOD_TYPE );
            $data = $this->data( $food_id );
            $name = $food->post_title;
            $serving = $data['serving'];
            $nutrition = $data['nutrition'];
        } else {
            $name = sanitize_text_field( $raw['name'] ?? '' );
            $serving = sanitize_text_field( $raw['serving'] ?? '' ) ?: __( '1 portion', 'cook-app' );
            $nutrition = $this->nutrition( $raw );
        }
        if ( $name === '' ) {
            throw new \InvalidArgumentException( __( 'Choose a saved food or enter a meal description.', 'cook-app' ) );
        }
        $data = compact( 'date', 'slot', 'kind', 'quantity', 'food_id', 'name', 'serving', 'nutrition' );
        $data['source_entry_id'] = (int) ( $old['source_entry_id'] ?? 0 );
        $result = wp_insert_post( wp_slash( [ 'ID' => $id, 'post_type' => self::ENTRY_TYPE, 'post_status' => 'private', 'post_author' => get_current_user_id(), 'post_title' => $name, 'post_parent' => $data['source_entry_id'] ] ), true );
        if ( is_wp_error( $result ) || ! $result ) {
            throw new \RuntimeException( __( 'Could not save diary entry.', 'cook-app' ) );
        }
        update_post_meta( $result, self::META, wp_slash( $data ) );
        update_post_meta( $result, self::DATE_META, $date );
        return (int) $result;
    }

    public function mark_eaten( int $id ): void {
        $this->owned( $id, self::ENTRY_TYPE );
        $data = $this->data( $id );
        if ( $data['kind'] !== 'planned' ) {
            throw new \InvalidArgumentException( __( 'Only planned entries can be marked as eaten.', 'cook-app' ) );
        }
        $existing = get_posts( [
            'post_type' => self::ENTRY_TYPE, 'post_status' => 'private', 'author' => get_current_user_id(),
            'post_parent' => $id, 'posts_per_page' => 1, 'fields' => 'ids',
        ] );
        if ( $existing ) {
            return;
        }
        $data['kind'] = 'eaten';
        $data['source_entry_id'] = $id;
        $new_id = wp_insert_post( wp_slash( [ 'post_type' => self::ENTRY_TYPE, 'post_status' => 'private', 'post_author' => get_current_user_id(), 'post_title' => $data['name'], 'post_parent' => $id ] ), true );
        if ( is_wp_error( $new_id ) || ! $new_id ) {
            throw new \RuntimeException( __( 'Could not record this meal.', 'cook-app' ) );
        }
        update_post_meta( $new_id, self::META, wp_slash( $data ) );
        update_post_meta( $new_id, self::DATE_META, $data['date'] );
    }

    public function import_url( string $url ): array {
        if ( ! wp_http_validate_url( $url ) ) {
            throw new \InvalidArgumentException( __( 'Enter a public food page URL.', 'cook-app' ) );
        }
        $response = wp_safe_remote_get( $url, [ 'timeout' => 15, 'redirection' => 3, 'limit_response_size' => 2097152 ] );
        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            throw new \RuntimeException( __( 'Could not fetch this page. You can enter the label values manually.', 'cook-app' ) );
        }
        return ( new FoodNutritionParser() )->parse( wp_remote_retrieve_body( $response ), $url );
    }

    public function handle(): void {
        if ( ! is_user_logged_in() ) {
            wp_die( esc_html__( 'Not allowed.', 'cook-app' ), 403 );
        }
        check_admin_referer( 'cookbook_food_tracking' );
        $raw = isset( $_POST['food'] ) && is_array( $_POST['food'] ) ? wp_unslash( $_POST['food'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by operation below.
        $operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
        $id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
        $page = in_array( $operation, [ 'save_food', 'import', 'delete_food' ], true ) ? 'foods' : 'diary';
        $args = [];
        $flash = [];
        try {
            if ( $page === 'diary' ) {
                $args['date'] = $this->date( $raw['date'] ?? current_time( 'Y-m-d' ) );
            }
            switch ( $operation ) {
                case 'save_food':
                    $this->save_food( $raw, $id );
                    break;
                case 'import':
                    $flash['draft'] = $this->import_url( esc_url_raw( $raw['source_url'] ?? '' ) );
                    $flash['message'] = __( 'Review the imported values and portion size, then save this food. Nothing has been saved yet.', 'cook-app' );
                    break;
                case 'save_entry':
                    $this->save_entry( $raw, $id );
                    break;
                case 'eat':
                    $this->mark_eaten( $id );
                    break;
                case 'delete_food':
                case 'delete_entry':
                    $this->owned( $id, $operation === 'delete_food' ? self::FOOD_TYPE : self::ENTRY_TYPE );
                    wp_trash_post( $id );
                    break;
                case 'target':
                    update_user_meta( get_current_user_id(), self::TARGET, $this->number( $raw['target'] ?? '' ) );
                    break;
                default:
                    throw new \InvalidArgumentException( __( 'Unknown food action.', 'cook-app' ) );
            }
            $flash['message'] = $flash['message'] ?? __( 'Saved.', 'cook-app' );
        } catch ( \Exception $error ) {
            $flash = [ 'error' => $error->getMessage(), 'draft' => $raw ];
            if ( $id ) {
                $args['edit'] = $id;
            }
        }
        set_transient( 'cookbook_food_flash_' . get_current_user_id(), $flash, 300 );
        wp_safe_redirect( add_query_arg( $args, home_url( '/cook-app/' . $page ) ) );
        exit;
    }
}
