<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server;
use Laravel\Passport\Client;
use ProcessMaker\Mcp\Http\McpProbeController;
use Tests\TestCase;

/**
 * Core owns the OAuth discovery for MCP servers, not the servers themselves (they ship with the PM Studio MCP plugin).
 * A stub server stands in for them here, so these tests do not depend on any plugin being installed.
 */
class McpOAuthTest extends TestCase
{
    private const SERVER_PATH = 'mcp/oauth-test';

    protected function setUp(): void
    {
        parent::setUp();

        Mcp::web('/' . self::SERVER_PATH, McpOAuthTestServer::class)->middleware(['auth:api']);
        Route::get('/' . self::SERVER_PATH, McpProbeController::class);
    }

    public function testProtectedResourceMetadataIsAdvertised(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource/' . self::SERVER_PATH)
            ->assertOk()
            ->assertJsonPath('scopes_supported.0', 'mcp:use')
            ->assertJsonStructure([
                'resource',
                'authorization_servers',
                'scopes_supported',
            ]);
    }

    public function testAuthorizationServerMetadataIncludesRegistration(): void
    {
        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJsonPath('scopes_supported.0', 'mcp:use')
            ->assertJsonStructure([
                'issuer',
                'authorization_endpoint',
                'token_endpoint',
                'registration_endpoint',
                'code_challenge_methods_supported',
            ]);
    }

    public function testDynamicClientRegistrationCreatesPassportClient(): void
    {
        $response = $this->postJson('/oauth/register', [
            'client_name' => 'Cursor MCP',
            'redirect_uris' => ['cursor://anysphere.cursor-mcp/oauth/callback'],
        ]);

        $response->assertOk()
            ->assertJsonPath('scope', 'mcp:use')
            ->assertJsonPath('token_endpoint_auth_method', 'none')
            ->assertJsonStructure([
                'client_id',
                'grant_types',
                'redirect_uris',
            ]);

        $this->assertNotNull(Client::query()->where('name', 'Cursor MCP')->first());
    }

    public function testMcpHttpUnauthorizedIncludesResourceMetadataHeader(): void
    {
        $response = $this->postJson('/' . self::SERVER_PATH, [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [],
        ]);

        $response->assertUnauthorized();

        $wwwAuthenticate = (string) $response->headers->get('WWW-Authenticate');
        $this->assertStringContainsString('Bearer realm="mcp"', $wwwAuthenticate);
        $this->assertStringContainsString('resource_metadata=', $wwwAuthenticate);
    }

    public function testMcpGetProbeReturnsUnauthorizedWithResourceMetadata(): void
    {
        $response = $this->getJson('/' . self::SERVER_PATH);

        $response->assertUnauthorized()
            ->assertJsonPath('error', 'Unauthorized');

        $wwwAuthenticate = (string) $response->headers->get('WWW-Authenticate');
        $this->assertStringContainsString('Bearer realm="mcp"', $wwwAuthenticate);
        $this->assertStringContainsString('oauth-protected-resource/' . self::SERVER_PATH, $wwwAuthenticate);
    }
}

class McpOAuthTestServer extends Server
{
}
