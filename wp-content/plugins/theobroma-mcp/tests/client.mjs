#!/usr/bin/env node
/** Live DEV smoke test. Never prints bearer credentials, cart contents, or customer data. */
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { spawn } from 'node:child_process';

const endpoint = new URL(process.env.MCP_URL || 'https://theobroma.uit-dev.ru/mcp');
assert(!endpoint.username && !endpoint.password && !endpoint.search && !endpoint.hash, 'Endpoint must not contain credentials, query parameters, or a fragment.');
assert(endpoint.protocol === 'https:' || (endpoint.protocol === 'http:' && ['localhost', '127.0.0.1', '[::1]'].includes(endpoint.hostname)), 'Use HTTPS for remote MCP.');
const sdkRequire = createRequire(path.resolve(process.env.MCP_SDK_ROOT || process.cwd(), 'package.json'));
const { Client } = await import(pathToFileURL(sdkRequire.resolve('@modelcontextprotocol/sdk/client/index.js')));
const { StreamableHTTPClientTransport } = await import(pathToFileURL(sdkRequire.resolve('@modelcontextprotocol/sdk/client/streamableHttp.js')));
const token = process.env.MCP_TOKEN_FILE ? (await readFile(process.env.MCP_TOKEN_FILE, 'utf8')).trim() : (process.env.MCP_TOKEN || '');
if (token) assert(/^thm_[a-f0-9]{64}$/.test(token), 'Unexpected credential format.');

// Node 20 native fetch ignores ALL_PROXY. This optional adapter delegates to stock curl,
// which honors the existing proxy environment. Credentials and bodies go through stdin,
// never command arguments or logs. No custom proxy endpoint or bypass is configured.
async function curlFetch(input, init = {}) {
  const url = input instanceof Request ? input.url : String(input);
  const quote = value => '"' + String(value).replaceAll('\\', '\\\\').replaceAll('"', '\\"').replaceAll('\r', '\\r').replaceAll('\n', '\\n') + '"';
  const lines = [`url = ${quote(url)}`, `request = ${quote(init.method || 'GET')}`];
  for (const [name, value] of new Headers(init.headers || {})) lines.push(`header = ${quote(`${name}: ${value}`)}`);
  if (init.body !== undefined && init.body !== null) {
    assert(typeof init.body === 'string', 'Only JSON-string bodies are supported by the proxy adapter.');
    lines.push(`data = ${quote(init.body)}`);
  }
  const output = await new Promise((resolve, reject) => {
    const child = spawn('curl', ['--silent', '--show-error', '--include', '--max-time', '30', '--config', '-'], { stdio: ['pipe', 'pipe', 'pipe'], signal: init.signal });
    const chunks = [];
    child.stdout.on('data', chunk => chunks.push(chunk));
    child.stderr.resume(); // curl diagnostics may include request URLs; do not forward them.
    child.on('error', reject);
    child.on('exit', code => code === 0 ? resolve(Buffer.concat(chunks).toString('utf8')) : reject(new Error(`curl transport exited with status ${code}`)));
    child.stdin.on('error', () => {});
    child.stdin.end(lines.join('\n') + '\n');
  });
  let rest = output;
  let status = 0;
  let headers = new Headers();
  do {
    const boundary = rest.indexOf('\r\n\r\n');
    assert(boundary >= 0, 'Invalid HTTP response headers.');
    const block = rest.slice(0, boundary).split('\r\n');
    const match = block.shift().match(/^HTTP\/\S+ (\d{3})/);
    assert(match, 'Invalid HTTP status.');
    status = Number(match[1]);
    headers = new Headers();
    for (const line of block) {
      const colon = line.indexOf(':');
      if (colon > 0) headers.append(line.slice(0, colon), line.slice(colon + 1).trim());
    }
    rest = rest.slice(boundary + 4);
  } while (rest.startsWith('HTTP/')); // Includes a proxy CONNECT acknowledgement, if any.
  return new Response([101, 204, 205, 304].includes(status) ? null : rest, { status, headers });
}
const fetchImpl = process.env.MCP_CURL_FETCH === '1' ? curlFetch : globalThis.fetch;
const guestMode = process.env.MCP_GUEST_MODE === '1';
const clients = [];
let checks = 0;
function passed(label) { ++checks; console.log(`PASS ${label}`); }
function toolData(result) {
  assert(result.isError !== true, 'Shop reported a tool execution error.');
  if (result.structuredContent) return result.structuredContent;
  return JSON.parse(result.content.find(item => item.type === 'text').text);
}
async function connect(credential = '') {
  const client = new Client({ name: 'theobroma-dev-verification', version: '1.0.0' });
  clients.push(client);
  await client.connect(new StreamableHTTPClientTransport(endpoint, {
    fetch: fetchImpl,
    requestInit: { headers: credential ? { Authorization: `Bearer ${credential}` } : {} },
  }));
  return client;
}
try {
  const client = await connect();
  assert.equal(client.getServerVersion()?.name, 'theobroma-customer-shop');
  passed('official SDK initialize');
  const tools = await client.listTools();
  if (guestMode) { assert.equal(tools.tools.length, 10); assert(tools.tools.find(t => t.name === 'get_cart').inputSchema.properties.cart_key); }
  else assert.deepEqual(tools.tools.map(tool => tool.name).sort(), ['get_product', 'search_products']);
  passed(guestMode ? 'all shopping tools discoverable without login' : 'anonymous tool list contains public catalog only');
  const search = toolData(await client.callTool({ name: 'search_products', arguments: { limit: 1 } }));
  assert(Array.isArray(search.products));
  assert(search.products.length > 0, 'DEV catalog must contain at least one published product.');
  passed('official SDK product search');
  const product = toolData(await client.callTool({ name: 'get_product', arguments: { product_id: search.products[0].product_id } }));
  assert.equal(product.product_id, search.products[0].product_id);
  passed('official SDK product read');
  if (guestMode) {
    const cart = toolData(await client.callTool({ name: 'create_cart', arguments: {} }));
    assert.match(cart.cart_key, /^thm_[a-f0-9]{64}$/);
    const own = toolData(await client.callTool({ name: 'get_cart', arguments: { cart_id: cart.cart_id, cart_key: cart.cart_key } }));
    assert.equal(own.cart_id, cart.cart_id);
    passed('no-auth guest creates and reads isolated cart');
    const missing = await client.callTool({ name: 'get_cart', arguments: { cart_id: cart.cart_id } });
    assert.equal(missing.isError, true);
    passed('missing cart capability is a tool error without OAuth challenge');
    if (process.env.MCP_GUEST_ARTIFACT) {
      const { writeFile } = await import('node:fs/promises');
      await writeFile(process.env.MCP_GUEST_ARTIFACT, JSON.stringify({ cart }), { mode: 0o600 });
    }
  } else {
    let unauthorized = false;
    try { await client.callTool({ name: 'create_cart', arguments: {} }); }
    catch (error) { unauthorized = error.name === 'UnauthorizedError' || error.code === 401 || /401|unauthorized/i.test(error.message); }
    assert(unauthorized, 'Anonymous cart creation must require authorization.');
    passed('anonymous cart access returns authorization challenge');
  }

  const metadata = { 'io.modelcontextprotocol/protocolVersion': '2026-07-28', 'io.modelcontextprotocol/clientCapabilities': {} };
  const modern = await fetchImpl(endpoint, {
    method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream', 'MCP-Protocol-Version': '2026-07-28', 'Mcp-Method': 'server/discover' },
    body: JSON.stringify({ jsonrpc: '2.0', id: 'modern-discovery', method: 'server/discover', params: { _meta: metadata } }),
  });
  assert.equal(modern.status, 200);
  const discovery = await modern.json();
  assert.equal(discovery.result?.resultType, 'complete');
  assert(discovery.result.supportedVersions.includes('2026-07-28'));
  passed('modern per-request protocol discovery');
  if (token) {
    const purchaser = await connect(token);
    const authorized = await purchaser.listTools();
    assert(authorized.tools.some(tool => tool.name === 'create_cart'));
    const cart = toolData(await purchaser.callTool({ name: 'create_cart', arguments: {} }));
    assert.match(cart.cart_id, /^[a-f0-9]{32}$/);
    const read = toolData(await purchaser.callTool({ name: 'get_cart', arguments: { cart_id: cart.cart_id } }));
    assert.equal(read.cart_id, cart.cart_id);
    passed('authorized purchaser creates and reads isolated cart');
  }
  console.log(`Client smoke: ${checks} checks passed (${token ? 'with purchaser credential' : 'public access'}).`);
} catch (error) {
  // Avoid serializing SDK error objects: they may carry request/transport state.
  const message = String(error.message || 'Client smoke failed.').replaceAll(token || '\0', '[REDACTED]');
  console.error(`FAIL ${message}`);
  process.exitCode = 1;
} finally {
  await Promise.allSettled(clients.map(client => client.close()));
}
