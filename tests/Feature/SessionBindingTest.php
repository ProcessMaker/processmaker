<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Hash;
use ProcessMaker\Models\User;
use Tests\TestCase;

class SessionBindingTest extends TestCase
{
    public function testSameUserAgentAllowsAccessAfterLogin(): void
    {
        User::factory()->create([
            'username' => 'binding_user',
            'password' => Hash::make('password'),
            'status' => 'ACTIVE',
        ]);

        $agent = 'Mozilla/5.0 SessionBindingTest Original';

        $this->withHeader('User-Agent', $agent)
            ->post('login', ['username' => 'binding_user', 'password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->withHeader('User-Agent', $agent)
            ->get('/tasks')
            ->assertSuccessful();
    }

    public function testDifferentUserAgentTerminatesSession(): void
    {
        User::factory()->create([
            'username' => 'binding_user',
            'password' => Hash::make('password'),
            'status' => 'ACTIVE',
        ]);

        $agent = 'Mozilla/5.0 SessionBindingTest Original';

        $this->withHeader('User-Agent', $agent)
            ->post('login', ['username' => 'binding_user', 'password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->withHeader('User-Agent', 'Mozilla/5.0 SessionBindingTest Other')
            ->get('/tasks')
            ->assertRedirect(route('login'));
    }

    public function testMissingUserAgentTerminatesSession(): void
    {
        User::factory()->create([
            'username' => 'binding_user',
            'password' => Hash::make('password'),
            'status' => 'ACTIVE',
        ]);

        $this->withHeader('User-Agent', 'Mozilla/5.0 SessionBindingTest Original')
            ->post('login', ['username' => 'binding_user', 'password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->withHeader('User-Agent', '')
            ->get('/tasks')
            ->assertRedirect(route('login'));
    }

    public function testDifferentIpWithSameUserAgentStillAllowsAccess(): void
    {
        User::factory()->create([
            'username' => 'binding_user',
            'password' => Hash::make('password'),
            'status' => 'ACTIVE',
        ]);

        $agent = 'Mozilla/5.0 SessionBindingTest Original';

        $this->withHeader('User-Agent', $agent)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->post('login', ['username' => 'binding_user', 'password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->withHeader('User-Agent', $agent)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->get('/tasks')
            ->assertSuccessful();
    }
}