<?php

namespace Tests\Feature\Api;

use ProcessMaker\Models\SecurityLog;
use ProcessMaker\Models\User;
use Tests\Feature\Shared\RequestHelper;
use Tests\TestCase;

class SecurityLogControllerTest extends TestCase
{
    use RequestHelper;

    public function test_index(): void
    {
        $user = User::factory()->create([
            'status' => 'ACTIVE',
            'is_administrator' => true,
        ]);

        // Create 20 records
        SecurityLog::factory()->count(20)->create([
            'event' => 'login',
            'user_id' => $user->id,
            'meta' => [
                'os' => [
                    'name' => 'OS X',
                ],
                'browser' => [
                    'name' => 'Firefox',
                ],
            ],
        ]);

        // Get 10 items (default per page)
        $response = $this->apiCall('GET', route('api.security-logs.index'));
        $response->assertStatus(200);
        $response->assertJsonCount(10, 'data');

        // Get 2 items, page 1
        $response = $this->apiCall('GET', route('api.security-logs.index'), ['per_page' => 2]);
        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
        $response->assertJsonFragment(['total_pages' => 10]);
        $response->assertJsonFragment(['current_page' => 1]);

        // Get 2 items, page 2
        $response = $this->apiCall('GET', route('api.security-logs.index'), ['per_page' => 2, 'page' => 2]);
        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
        $response->assertJsonFragment(['total_pages' => 10]);
        $response->assertJsonFragment(['current_page' => 2]);
    }

    public function test_index_orders_by_whitelisted_columns(): void
    {
        $user = User::factory()->create([
            'status' => 'ACTIVE',
            'is_administrator' => true,
        ]);

        SecurityLog::factory()->create([
            'event' => 'logout',
            'user_id' => $user->id,
            'ip' => '10.0.0.2',
            'meta' => [
                'os' => ['name' => 'Linux'],
                'browser' => ['name' => 'Chrome'],
            ],
        ]);
        SecurityLog::factory()->create([
            'event' => 'login',
            'user_id' => $user->id,
            'ip' => '10.0.0.1',
            'meta' => [
                'os' => ['name' => 'Windows'],
                'browser' => ['name' => 'Firefox'],
            ],
        ]);

        $response = $this->apiCall('GET', route('api.security-logs.index'), [
            'order_by' => 'event',
            'order_direction' => 'asc',
            'per_page' => 15,
        ]);
        $response->assertStatus(200);
        $this->assertEquals('login', $response->json('data.0.event'));
        $this->assertEquals('logout', $response->json('data.1.event'));

        $response = $this->apiCall('GET', route('api.security-logs.index'), [
            'order_by' => 'meta.browser.name',
            'order_direction' => 'asc',
            'per_page' => 15,
        ]);
        $response->assertStatus(200);
        $this->assertEquals('Chrome', $response->json('data.0.meta.browser.name'));
        $this->assertEquals('Firefox', $response->json('data.1.meta.browser.name'));
    }

    public function test_index_rejects_untrusted_order_by(): void
    {
        $user = User::factory()->create([
            'status' => 'ACTIVE',
            'is_administrator' => true,
        ]);

        SecurityLog::factory()->create([
            'event' => 'login',
            'user_id' => $user->id,
        ]);

        // Untrusted values must be ignored by the whitelist and never reach SQL.
        $response = $this->apiCall('GET', route('api.security-logs.index'), [
            'order_by' => 'not_a_real_column',
            'order_direction' => 'not_a_direction',
        ]);

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');

        $response = $this->apiCall('GET', route('api.security-logs.index'), [
            'order_by' => "meta.browser.name') ASC, event",
            'order_direction' => 'asc',
        ]);

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
    }
}
