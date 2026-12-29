<?php

use CookApp\App;
use CookApp\ServiceContainer;
use PHPUnit\Framework\TestCase;

/** @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class BackupServiceRestoreTest extends TestCase {
    protected function setUp(): void {
        require __DIR__ . '/fixtures/backup-wordpress.php';
        $GLOBALS['backup_next_post'] = 100;
        $GLOBALS['backup_next_term'] = 200;
        $GLOBALS['backup_posts'] = [ 99 => [ 'post_title' => 'Existing recipe' ] ];
        $GLOBALS['backup_meta'] = [];
        $GLOBALS['backup_terms'] = [];
        $GLOBALS['backup_users'] = [];
    }

    private function data(): array {
        $post = [ 'type' => App::POST_TYPE, 'title' => 'Pancakes', 'content' => '', 'parent' => 0,
            'meta' => [ App::META_INGREDIENTS => [ [ 'name' => 'flour', 'amount' => '200', 'unit' => 'g', 'term_id' => 8 ] ] ],
            'terms' => [ App::TAX_INGREDIENT => [ 8 ] ], 'image_url' => '' ];
        $post['id'] = 1;
        $variation = $post;
        $variation['id'] = 2;
        $variation['parent'] = 1;
        return [ 'format' => 'cook-app-backup', 'version' => 1,
            'posts' => [ $post, $variation,
                [ 'id' => 3, 'type' => App::WEEK_PLAN_POST_TYPE, 'title' => 'Week', 'meta' => [ App::META_WEEK_MEALS => [ '2026-10-01' => [ 'lunch' => 1 ] ] ], 'terms' => [] ],
                [ 'id' => 4, 'type' => App::COOKED_ENTRY_POST_TYPE, 'title' => 'Cooked', 'meta' => [ App::META_COOKED_RECIPE_ID => 2 ], 'terms' => [] ],
                [ 'id' => 5, 'type' => App::SHOPPING_LIST_POST_TYPE, 'title' => 'List', 'meta' => [], 'terms' => [] ],
                [ 'id' => 6, 'type' => App::SHOPPING_LIST_POST_TYPE, 'title' => 'flour', 'parent' => 5, 'status' => App::SHOPPING_ITEM_STATUS_CHECKED,
                    'meta' => [ App::META_SHOPPING_ITEM_SOURCE_RECIPES => [ [ 'id' => 1, 'title' => 'Pancakes' ] ] ], 'terms' => [ App::TAX_INGREDIENT => [ 8 ] ] ],
            ],
            'terms' => [ [ 'id' => 8, 'taxonomy' => App::TAX_INGREDIENT, 'name' => 'flour', 'parent' => 0 ] ],
            'preferences' => [ 'units' => 'imperial', 'household' => [ 8 ] ],
        ];
    }

    public function test_restore_keeps_existing_content_and_reconnects_copies(): void {
        $backups = ( new ServiceContainer() )->backups();
        $data = $backups->decode_backup( json_encode( $backups->to_document( $this->data() ) ) );
        $this->assertSame( 6, $backups->restore_data( $data, 7 ) );
        $this->assertSame( 'Existing recipe', $GLOBALS['backup_posts'][99]['post_title'] );
        $this->assertSame( 101, $GLOBALS['backup_posts'][102]['post_parent'] );
        $this->assertSame( 105, $GLOBALS['backup_posts'][106]['post_parent'] );
        $this->assertSame( App::SHOPPING_ITEM_STATUS_CHECKED, $GLOBALS['backup_posts'][106]['post_status'] );
        $this->assertSame( 7, $GLOBALS['backup_posts'][101]['post_author'] );
        $this->assertSame( 101, $GLOBALS['backup_meta'][103][App::META_WEEK_MEALS]['2026-10-01']['lunch'] );
        $this->assertSame( 102, $GLOBALS['backup_meta'][104][App::META_COOKED_RECIPE_ID] );
        $this->assertSame( 101, $GLOBALS['backup_meta'][106][App::META_SHOPPING_ITEM_SOURCE_RECIPES][0]['id'] );
        $this->assertSame( 201, $GLOBALS['backup_meta'][101][App::META_INGREDIENTS][0]['term_id'] );
        $this->assertSame( [ 201 ], $GLOBALS['backup_users'][7][App::USER_HOUSEHOLD_INGREDIENTS] );
        $this->assertSame( 'imperial', $GLOBALS['backup_users'][7][App::USER_PREF_UNITS] );
    }

    public function test_food_backup_preserves_label_snapshots_and_remaps_diary_links(): void {
        $tracking = ( new ServiceContainer() )->foodTracking();
        $nutrition = $tracking->nutrition( [ 'calories' => 624, 'fat' => 16.8, 'saturated_fat' => 6.4, 'sugar' => 10.4, 'carbs' => 66.4, 'protein' => 44.8 ] );
        $food = [ 'serving' => '1 package (400 g)', 'source_url' => 'https://example.com/meal', 'nutrition' => $nutrition,
            'score' => [ 'category' => 'general', 'portion_amount' => 400, 'energy_kj_100' => 656, 'plants_percent' => null, 'sweeteners' => '' ], 'image_url' => 'https://example.com/food.jpg' ];
        $plan = [ 'date' => '2026-12-30', 'slot' => 'lunch', 'kind' => 'planned', 'name' => 'Lentil bolognese', 'quantity' => 0.5,
            'food_id' => 10, 'source_entry_id' => 0, 'serving' => $food['serving'], 'nutrition' => $nutrition ];
        $eaten = array_merge( $plan, [ 'kind' => 'eaten', 'source_entry_id' => 11 ] );
        $data = [ 'format' => 'cook-app-backup', 'version' => 1, 'terms' => [],
            'preferences' => [ 'units' => 'metric', 'household' => [], 'calorie_target' => 2100 ], 'posts' => [
                [ 'id' => 10, 'type' => 'cb-food', 'title' => 'Lentil bolognese', 'meta' => [ '_cookbook_food_data' => $food ], 'terms' => [] ],
                [ 'id' => 11, 'type' => 'cb-food-entry', 'title' => 'Lunch plan', 'meta' => [ '_cookbook_food_data' => $plan, '_cookbook_food_date' => '2026-12-30' ], 'terms' => [] ],
                [ 'id' => 12, 'type' => 'cb-food-entry', 'title' => 'Lunch eaten', 'parent' => 11, 'meta' => [ '_cookbook_food_data' => $eaten, '_cookbook_food_date' => '2026-12-30' ], 'terms' => [] ],
            ],
        ];
        $backups = ( new ServiceContainer() )->backups();
        $decoded = $backups->decode_backup( json_encode( $backups->to_document( $data ) ) );
        $this->assertSame( 3, $backups->restore_data( $decoded, 7 ) );
        $this->assertSame( 'private', $GLOBALS['backup_posts'][101]['post_status'] );
        $this->assertSame( 'private', $GLOBALS['backup_posts'][103]['post_status'] );
        $restored = $GLOBALS['backup_meta'][103]['_cookbook_food_data'];
        $this->assertSame( 101, $restored['food_id'] );
        $this->assertSame( 102, $restored['source_entry_id'] );
        $this->assertSame( 102, $GLOBALS['backup_posts'][103]['post_parent'] );
        $this->assertSame( '1 package (400 g)', $restored['serving'] );
        $this->assertSame( 0.5, $restored['quantity'] );
        $this->assertSame( 624, $restored['nutrition']['calories'] );
        $this->assertSame( 6.4, $restored['nutrition']['saturated_fat'] );
        $this->assertSame( 10.4, $restored['nutrition']['sugar'] );
        $this->assertNull( $GLOBALS['backup_meta'][101]['_cookbook_food_data']['score']['plants_percent'] );
        $this->assertSame( 400, $GLOBALS['backup_meta'][101]['_cookbook_food_data']['score']['portion_amount'] );
        $this->assertSame( 'https://example.com/food.jpg', $GLOBALS['backup_meta'][101]['_cookbook_food_data']['image_url'] );
        $this->assertNull( $restored['nutrition']['salt'] );
        $this->assertSame( 2100, $GLOBALS['backup_users'][7]['_cookbook_calorie_target'] );
    }

    public function test_recipe_only_import_uses_existing_ingredient_storage(): void {
        $backups = ( new ServiceContainer() )->backups();
        $data = $backups->decode_backup( json_encode( [ '@context' => 'https://schema.org', '@graph' => [
            [ '@type' => 'Recipe', 'name' => 'Soup', 'recipeIngredient' => [ '200 g carrots' ], 'recipeInstructions' => [ 'Simmer.' ], 'recipeCategory' => 'Dinner' ],
            [ '@type' => 'Recipe', 'name' => 'Salad', 'recipeIngredient' => [ '100 g carrots' ] ],
        ] ] ) );
        $this->assertSame( 2, $backups->restore_data( $data, 7 ) );
        $ingredient = $GLOBALS['backup_meta'][101][App::META_INGREDIENTS][0];
        $this->assertSame( 'carrots', $ingredient['name'] );
        $this->assertGreaterThan( 0, $ingredient['term_id'] );
        $this->assertSame( $ingredient['term_id'], $GLOBALS['backup_meta'][102][App::META_INGREDIENTS][0]['term_id'] );
        $this->assertSame( [ $ingredient['term_id'] ], $GLOBALS['backup_assignments'][101][App::TAX_INGREDIENT] );
        $this->assertSame( [ 'Simmer.' ], $GLOBALS['backup_meta'][101][App::META_INSTRUCTIONS] );
        $this->assertSame( 'Dinner', $GLOBALS['backup_terms'][201]['name'] );
    }

    public function test_failed_restore_removes_new_entries_and_terms(): void {
        $backups = ( new ServiceContainer() )->backups();
        $GLOBALS['backup_posts'][99]['post_content'] = 'Existing recipe body';
        $GLOBALS['backup_meta'][99] = [ App::META_NOTES => 'Existing recipe notes' ];
        $GLOBALS['backup_terms'] = [ 88 => [ 'name' => 'flour', 'taxonomy' => App::TAX_INGREDIENT ] ];
        $GLOBALS['backup_users'][7] = [ App::USER_PREF_UNITS => 'metric', App::USER_HOUSEHOLD_INGREDIENTS => [ 88 ] ];
        $before = [
            'posts' => $GLOBALS['backup_posts'],
            'meta' => $GLOBALS['backup_meta'],
            'terms' => $GLOBALS['backup_terms'],
            'users' => $GLOBALS['backup_users'],
        ];
        $data = $this->data();
        // Reuse the existing flour term, but create a new category that must be rolled back.
        $data['terms'][] = [ 'id' => 9, 'taxonomy' => App::TAX_CATEGORY, 'name' => 'Dinner', 'parent' => 0 ];
        $data['posts'][0]['terms'][App::TAX_CATEGORY] = [ 9 ];
        $data = $backups->decode_backup( json_encode( $backups->to_document( $data ) ) );
        $GLOBALS['backup_fail_terms'] = true;
        try {
            $backups->restore_data( $data, 7 );
            $this->fail( 'Restore should fail.' );
        } catch ( RuntimeException $error ) {
            $this->assertSame( 'Simulated taxonomy failure', $error->getMessage() );
        }
        $this->assertSame( $before['posts'], $GLOBALS['backup_posts'] );
        $this->assertSame( $before['meta'], $GLOBALS['backup_meta'] );
        $this->assertSame( $before['terms'], $GLOBALS['backup_terms'] );
        $this->assertSame( $before['users'], $GLOBALS['backup_users'] );
    }
}
