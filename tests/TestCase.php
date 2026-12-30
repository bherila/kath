<?php

namespace Tests;

use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Base TestCase for all feature tests.
 *
 * Extends SafeTestCase which enforces SQLite in-memory database usage,
 * ensuring tests never accidentally connect to MySQL (even if .env has credentials).
 *
 * Usage:
 *   - Feature tests should extend this class
 *   - Use RefreshDatabase trait for tests that need a clean database
 *   - Use DatabaseTransactions trait for tests that should rollback changes
 *
 * Example:
 *   class MyFeatureTest extends TestCase
 *   {
 *       use RefreshDatabase;
 *
 *       public function test_something(): void
 *       {
 *           // Database is guaranteed to be SQLite in-memory
 *           $user = User::factory()->create();
 *           // ...
 *       }
 *   }
 */
abstract class TestCase extends SafeTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
            // Model factories need an explicit owner before the first HTTP request.
            request()->attributes->set(Site::class, Site::resolve(request()->getHost()));
        }
    }
}
