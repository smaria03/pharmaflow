// E3 GET /api/v1/equipment-demand over real HTTP (INTEGRATION_SPEC section 5; tests T1, T3, T5).
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql, and api.inbound_keys.medasset
// in config.local.php (read here with PHP, so the key is never copied into the tests).
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');

const KEY = execFileSync('php', ['-r',
  'echo (require "config.local.php")["api"]["inbound_keys"]["medasset"] ?? "";'], { encoding: 'utf8' });
const URL = '/api/v1/equipment-demand';

// Same request in every browser project: run it once.
test.skip(({ browserName, isMobile }) => browserName !== 'chromium' || isMobile, 'HTTP only');

async function expectError(response, status, code) {
  expect(response.status()).toBe(status);
  expect(response.headers()['content-type']).toContain('application/json');
  const body = await response.json();
  expect(Object.keys(body)).toEqual(['error']);
  expect(body.error.code).toBe(code);
  expect(typeof body.error.message).toBe('string');
  expect(body.error.message.length).toBeGreaterThan(0);
  return body;
}

test('E3 T1: the response has the documented fields and types', async ({ request }) => {
  expect(KEY.length).toBeGreaterThanOrEqual(32);
  const response = await request.get(`${URL}?type=infusion_pump`, { headers: { 'X-API-Key': KEY } });
  expect(response.status()).toBe(200);
  expect(response.headers()['content-type']).toBe('application/json; charset=utf-8');
  expect(response.headers()['cache-control']).toContain('no-store');

  const body = await response.json();
  expect(Object.keys(body)).toEqual(['type', 'counted_statuses', 'departments', 'total_open_orders', 'generated_at']);
  expect(body.type).toBe('infusion_pump');
  expect(body.counted_statuses).toEqual(['submitted', 'in_preparation', 'partially_sent']);
  expect(body.generated_at).toMatch(/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/);
  expect(Array.isArray(body.departments)).toBe(true);
  expect(body.departments.length).toBeGreaterThan(0);   // the seed has ICU and ONC

  let total = 0;
  for (const department of body.departments) {
    expect(Object.keys(department)).toEqual(['code', 'name', 'open_orders', 'urgent_orders', 'medications']);
    expect(department.code).toMatch(/^[A-Z]{2,10}$/);
    expect(typeof department.name).toBe('string');
    expect(Number.isInteger(department.open_orders) && department.open_orders > 0).toBe(true);
    expect(Number.isInteger(department.urgent_orders)).toBe(true);
    expect(department.urgent_orders).toBeLessThanOrEqual(department.open_orders);
    for (const medication of department.medications) {
      expect(Object.keys(medication)).toEqual(['name', 'quantity_pending']);
      expect(typeof medication.name).toBe('string');
      expect(Number.isInteger(medication.quantity_pending) && medication.quantity_pending > 0).toBe(true);
    }
    total += department.open_orders;
  }
  expect(body.total_open_orders).toBe(total);
  expect(body.departments.map((d) => d.code)).toContain('ICU');
});

test('E3: one department, a department without orders, an unknown type', async ({ request }) => {
  const headers = { 'X-API-Key': KEY };
  const icu = await (await request.get(`${URL}?type=infusion_pump&department=ICU`, { headers })).json();
  expect(icu.departments.map((d) => d.code)).toEqual(['ICU']);

  const neuro = await request.get(`${URL}?type=infusion_pump&department=NEURO`, { headers });
  expect(neuro.status()).toBe(200);
  expect((await neuro.json()).departments).toEqual([]);

  const other = await request.get(`${URL}?type=defibrillator`, { headers });
  expect(other.status()).toBe(200);
  expect((await other.json()).departments).toEqual([]);
});

test('E3 T3: no key or a wrong key gives 401 with the error shape', async ({ request }) => {
  await expectError(await request.get(`${URL}?type=infusion_pump`), 401, 'unauthorized');
  await expectError(await request.get(`${URL}?type=infusion_pump`, { headers: { 'X-API-Key': 'wrong' } }), 401, 'unauthorized');
  await expectError(await request.get(`${URL}?type=infusion_pump`, { headers: { 'X-API-Key': KEY + 'x' } }), 401, 'unauthorized');
  // the key is never accepted from the query string
  await expectError(await request.get(`${URL}?type=infusion_pump&api_key=${encodeURIComponent(KEY)}`), 401, 'unauthorized');
});

test('E3 T5: bad input gives 400 / 404, other methods 405', async ({ request }) => {
  const headers = { 'X-API-Key': KEY };
  await expectError(await request.get(URL, { headers }), 400, 'invalid_parameter');
  await expectError(await request.get(`${URL}?type=`, { headers }), 400, 'invalid_parameter');
  await expectError(await request.get(`${URL}?type[]=infusion_pump`, { headers }), 400, 'invalid_parameter');
  await expectError(await request.get(`${URL}?type=infusion_pump&department=`, { headers }), 400, 'invalid_parameter');
  await expectError(await request.get(`${URL}?type=infusion_pump&department=RAD`, { headers }), 404, 'unknown_department');
  await expectError(await request.get(`${URL}?type=infusion_pump&department=icu`, { headers }), 404, 'unknown_department');

  const post = await request.post(`${URL}?type=infusion_pump`, { headers });
  await expectError(post, 405, 'method_not_allowed');
  expect(post.headers()['allow']).toBe('GET');

  await expectError(await request.get('/api/v1/no-such-thing', { headers }), 404, 'not_found');
});

test('E3: the API never starts a session', async ({ request }) => {
  const response = await request.get(`${URL}?type=infusion_pump`, { headers: { 'X-API-Key': KEY } });
  expect(response.headers()['set-cookie']).toBeUndefined();
});
