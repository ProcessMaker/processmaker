<?php

namespace Tests\Browser;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Hash;
use Laravel\Dusk\Browser;
use ProcessMaker\Models\User;
use Tests\Browser\Pages\LoginPage;
use Tests\Browser\Pages\RequestsPage;
use Tests\DuskTestCase;

class RequestsTest extends DuskTestCase
{
    private function setuser()
    {
        $user = User::where('username', 'testuser')->first();

        if (!$user) {
            $user = User::factory()->create([
                'username' => 'testuser',
                'password' => Hash::make('secret'),
                'status' => 'ACTIVE',
            ]);
        }

        return $user;
    }

    public function test_request_route_protected()
    {
        $this->browse(function (Browser $browser): void {
            $browser->visit('/requests')
                ->assertPathIs('/login');
        });
    }

    public function test_request_route_loads()
    {
        $user = $this->setuser();

        $this->browse(function ($first) use ($user): void {
            $first->loginAs($user)
                ->visit(new RequestsPage)
                ->assertRouteIs('requests.index')
                ->assertSee('My Requests');
        });
    }

    public function test_pmql_initial_load()
    {
        $user = $this->setuser();

        $this->browse(function ($first) use ($user): void {
            $first->loginAs($user)
                ->visit(new RequestsPage)
                ->assertVue('pmql', '(status = "In Progress") AND (requester = "' . $user->username . '")', '#requests-listing');
        });
    }

    public function test_vuetable_initial_load()
    {
        // Initial load of the site would have no requests started
        $user = $this->setuser();

        $this->browse(function ($first) use ($user): void {
            $first->loginAs($user)
                ->visit(new RequestsPage)
                ->waitUntilMissing('.vuetable')
                ->assertVue('data', '', '@container');
        });
    }

    public function test_start_request()
    {
        $user = $this->setuser();

        $this->browse(function ($first) use ($user): void {
            $first->loginAs($user)
                ->visit(new RequestsPage)
                ->waitFor('#navbar')
                ->click('#navbar-request-button')
                ->whenAvailable('#requests-modal', function ($modal): void {
                    $modal->assertSee('New Request')
                        ->waitFor('.no-requests')
                        ->assertSee("You don't have any Processes.");
                });
        });
    }
}
