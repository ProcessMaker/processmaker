<?php

use Laravel\Mcp\Facades\Mcp;

/*
|--------------------------------------------------------------------------
| MCP
|--------------------------------------------------------------------------
|
| Core only provides the OAuth discovery and dynamic client registration that MCP clients use to sign in with a
| ProcessMaker Passport token. The MCP servers (screens, processes, data-connectors, flow-genies, mcp-studio) and
| their tools are provided by the PM Studio MCP plugin, which registers them at /mcp/{name}.
|
*/

Mcp::oauthRoutes();
