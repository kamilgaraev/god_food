# Customer MCP transport

The plugin requires explicit server configuration and the administrator option theobroma_mcp_enabled. DEV uses THEOBROMA_MCP_DEV; production requires the exact theobroma.one hostname, THEOBROMA_ENVIRONMENT=production and a separate THEOBROMA_MCP_LIVE=true. A DEV constant cannot enable production. Installation alone never enables the public endpoint. See README.md for live deployment, backup and maintenance.

The canonical endpoint is `https://theobroma.one/mcp`. `https://theobroma.one/wp-json/theobroma-mcp/v1/mcp` is an alias. Both use the same permission checks; `/mcp` does not need a rewrite-rule flush. WordPress must route non-file paths to its front controller. HTTPS is required for remote deployment, and request-body limits and rate limits should also be enforced at the reverse proxy.

## Client connection

For the enabled guest-shopping mode, connect a remote MCP client to `/mcp` using **No authentication**. All ten tools are discoverable; `create_cart` automatically returns a private, one-hour `cart_key` alongside `cart_id`. Pass that key as a tool argument for update/read/quote/confirm/status. No purchaser login or consent page is opened. Never display or log the capability. Missing/invalid capabilities return a tool error, not an OAuth challenge. A key can only operate its own cart and cannot bootstrap another cart. Public delivery reference operations have request-specific contexts. Issuance is bounded by per-peer burst and active/global quotas under a named lock. The option `theobroma_mcp_guest_checkout` is configurable in Settings → Theobroma MCP and can restore the original OAuth-only cart behavior.

Optional OAuth remains supported for existing clients. Connect a remote MCP client to the canonical `/mcp` URL. The server advertises OAuth authorization-server and protected-resource metadata at `/.well-known/oauth-authorization-server` and `/.well-known/oauth-protected-resource`. OAuth uses dynamic public-client registration, authorization code with mandatory PKCE S256, WordPress login, explicit purchaser consent, and short-lived scoped bearer tokens. This is a guest-purchase grant, never WordPress administrator access. The initial implementation has no refresh tokens: reconnect and consent again after expiry. The purchaser identity is bound to the WordPress user and registered client, so reauthorization of the same pair can resume its own MCP carts while a different user/client pair cannot access them. Ordinary website orders are not exposed.

For a private DEV smoke test, an administrator can generate a separate one-hour credential per purchaser/client under **Settings → Theobroma MCP**. Copy it once to the client's secure credential/header configuration as `Authorization: Bearer …`. Do not paste it in chat, commit it, put it in a query string, or use one shared customer key. Only SHA-256 digests are retained. The administrator can immediately revoke any token on that settings page. OAuth clients should normally use the authorization flow instead of this manual path.

When guest mode is disabled, anonymous access exposes only `search_products` and `get_product`; every cart, delivery, checkout and order-status tool then requires an OAuth/private purchaser token. An expired or invalid bearer returns `401` with protected-resource discovery in `WWW-Authenticate`. Browser cookies and request arguments cannot select another purchaser.

## Supported protocol versions

The JSON response form of Streamable HTTP is supported. Each request is a separate POST with `Content-Type: application/json` and `Accept: application/json, text/event-stream`. The server does not offer asynchronous server-initiated operations or SSE; GET and DELETE return `405`. There are no transport session IDs. Cart IDs are explicit application handles and are not authorization credentials.

For legacy MCP `2025-11-25`, `2025-06-18`, or `2025-03-26`, use the usual `initialize` handshake and `notifications/initialized`. Subsequent requests should send `MCP-Protocol-Version`. Initialization requests using another legacy revision receive a supported negotiated version (`2025-11-25`), allowing the client to decide whether it can continue.

For MCP `2026-07-28`, every request includes `params._meta["io.modelcontextprotocol/protocolVersion"]` and an object at `params._meta["io.modelcontextprotocol/clientCapabilities"]`. The `MCP-Protocol-Version` header must match the body; `Mcp-Method` must match `method`; `Mcp-Name` must match `params.name` for tool calls. `server/discover` advertises versions and capabilities. Results include `resultType: "complete"` and server identity metadata. Missing or conflicting headers return `-32020`; unsupported versions return `-32022`. There is no modern initialization handshake.

Accepted legacy notifications return `202` with an empty body, as required by Streamable HTTP. A `tools/call` without an ID is rejected and cannot silently place an order. Successful tool calls include both `structuredContent` and serialized JSON text. Business validation errors use `isError: true`; unexpected exception details are never sent to the client.

The server validates supplied Origin against its configured site origin. An absent Origin is accepted for native/server clients. Cross-origin browser applications must use a supported server-side connection; arbitrary origins are not implicitly trusted. Request bodies are capped at 64 KiB, JSON nesting at 32 levels, and requests are limited by socket peer plus purchaser. Proxy forwarding headers do not establish caller identity. No credentials or full requests are logged by this plugin.

## Verification

Run `php wp-content/plugins/theobroma-mcp/tests/transport.php` for transport and auth tests, plus `php wp-content/plugins/theobroma-mcp/tests/oauth.php` for redirect/PKCE validation. These are isolated contract tests; run real WordPress/WooCommerce and client interoperability smoke checks before publishing a DEV URL.

For live SDK checks, install `@modelcontextprotocol/sdk` in a separate test directory and run:

```sh
MCP_SDK_ROOT=/path/to/sdk-test-directory node wp-content/plugins/theobroma-mcp/tests/client.mjs
```

`MCP_URL` overrides the DEV endpoint. With Node versions whose native fetch does not honor the existing network proxy, add `MCP_CURL_FETCH=1`; the adapter uses standard curl and the existing proxy environment. The default public test covers the original OAuth-only mode. Set `MCP_GUEST_MODE=1` for the enabled no-login mode: initialization, all tools, search/product, automatic cart capability, owned read, missing-key tool error without OAuth and modern discovery. Optional `MCP_GUEST_ARTIFACT=/absolute/private/file` saves its own cart capability for operator cleanup with mode0600, without printing it. Optional `MCP_TOKEN_FILE=/absolute/path/to/credential` additionally creates/reads an empty purchaser cart. Keep the credential file outside the repository with mode `0600`; the harness never prints its contents or serializes transport errors. It never submits an order.

Credential issue/revoke operations use a connection-owned MySQL named lock. Other requests cannot steal the lock from a delayed write; process/connection death releases it automatically. If lock acquisition exceeds two seconds, issuance fails and can be retried. Existing credential authentication remains available.

## Explicit DEV shopping sandbox

The optional sandbox additionally requires all of: `THEOBROMA_MCP_DEV === true`, the exact host `theobroma.uit-dev.ru`, `THEOBROMA_ENVIRONMENT=staging`, and the option `theobroma_mcp_sandbox=true`. It cannot activate on a production hostname or outside staging. Normal staging network, email, scheduler and payment safeguards remain installed.

Inside the MCP shopping context only, selected read/calculation CDEK paths return local fixtures: Moscow city and clearly labelled test pickup point, tariff modes 2/4, and a simulated 350 RUB carrier price. Product prices still come from WooCommerce. Fixtures do not contact CDEK, authenticate against its API, or create shipments. Non-fixture HTTP paths, other hosts, provider mutations and real financial requests retain the staging block. Responses and checkout summaries identify the scenario as test mode.

`theobroma_mcp_test` is restored as the only available payment gateway for the sandbox MCP context or a matching native WooCommerce `order-pay` page. The order must carry the sandbox and completed-MCP-creation markers and use that gateway; the native order key remains mandatory. Its visible title is **Тестовая оплата — без списания**. Submitting the native payment form saves only `_theobroma_mcp_test_payment_checked=yes`, then redirects to the native order-received page. It never calls `payment_complete`, changes the order to paid, calls a payment API or creates a shipment. The thank-you notice explicitly states that no charge occurred and the order remains unpaid. This tests the complete user journey without pretending that a financial payment succeeded.

Run `php wp-content/plugins/theobroma-mcp/tests/sandbox.php` and repeat with `--dev-constant-off` to verify fixture scope, production gates, key checks, unchanged unpaid status and the absence of real payment effects.

Protocol references: [legacy Streamable HTTP](https://modelcontextprotocol.io/specification/2025-11-25/basic/transports), [current Streamable HTTP](https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http), [versioning](https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning), [discovery](https://modelcontextprotocol.io/specification/2026-07-28/server/discover), [tool results](https://modelcontextprotocol.io/specification/2026-07-28/server/tools).

In production the native20-minute start-payment URL does not define the lifetime of an already-created provider redirect. Stock reservation and cancellation of unpaid MCP orders follow the ordinary WooCommerce60-minute store policy; maintenance never calls a financial cancellation API or releases live stock at the native URL deadline.
