// Integration tests against a real PostgreSQL loaded with db/schema.sql.
//   DATABASE_URL=postgres://user:pass@localhost:5432/taskmanager npm test
import assert from 'node:assert/strict';
import { after, before, describe, it } from 'node:test';
import jwt from 'jsonwebtoken';
import { createApp } from '../src/app.js';
import { createPool } from '../src/db.js';

const SECRET = 'node-test-secret-0123456789abcdef0123456789';
const skip = !process.env.DATABASE_URL && 'Set DATABASE_URL to run';

// Tokens shaped exactly like the PHP API's (sub as string, role, iss).
const token = (sub, role, expiresIn = '5m') => jwt.sign({ sub: String(sub), role, name: 'Test' }, SECRET, { issuer: 'task-manager', expiresIn });

describe('GET /api/tasks (Node/Postgres)', { skip }, () => {
  let pool;
  let server;
  let base;

  before(async () => {
    pool = createPool();
    server = createApp({ pool, jwtSecret: SECRET }).listen(0);
    base = `http://127.0.0.1:${server.address().port}/api`;
  });

  after(async () => {
    server.close();
    await pool.end();
  });

  const get = async (path, bearer) => {
    const res = await fetch(base + path, { headers: bearer ? { Authorization: `Bearer ${bearer}` } : {} });
    return { status: res.status, body: await res.json() };
  };

  it('rejects missing, forged and expired tokens with 401', async () => {
    assert.equal((await get('/tasks')).status, 401);
    assert.equal((await get('/tasks', jwt.sign({ sub: '2', role: 'admin' }, 'x'.repeat(32), { issuer: 'task-manager' }))).status, 401);
    assert.equal((await get('/tasks', token(2, 'user', '-1s'))).status, 401);
  });

  it('returns only the caller’s tasks for a regular user, newest first', async () => {
    const { status, body } = await get('/tasks', token(2, 'user'));
    assert.equal(status, 200);
    assert.ok(body.data.length > 0);
    assert.ok(body.data.every((t) => t.user_id === 2));
    const ids = body.data.map((t) => t.id);
    assert.deepEqual(ids, [...ids].sort((a, b) => b - a));
    assert.match(body.data[0].created_at, /^\d{4}-\d{2}-\d{2}T/);
  });

  it('filters by status and paginates with the same meta shape as PHP', async () => {
    const { body } = await get('/tasks?status=done&per_page=1&page=1', token(2, 'user'));
    assert.ok(body.data.every((t) => t.status === 'done'));
    assert.deepEqual(Object.keys(body.meta), ['page', 'per_page', 'total', 'total_pages']);
    assert.equal(body.meta.per_page, 1);
  });

  it('returns DATE columns as plain YYYY-MM-DD strings', async () => {
    const { body } = await get('/tasks?per_page=100', token(1, 'admin'));
    const dated = body.data.find((t) => t.due_date !== null);
    assert.match(dated.due_date, /^\d{4}-\d{2}-\d{2}$/);
  });

  it('forbids a user from listing someone else’s tasks (403)', async () => {
    assert.equal((await get('/tasks?user_id=1', token(2, 'user'))).status, 403);
  });

  it('lets an admin see everyone’s tasks and filter by owner', async () => {
    const all = await get('/tasks?per_page=100', token(1, 'admin'));
    assert.ok(new Set(all.body.data.map((t) => t.user_id)).size > 1);
    const one = await get('/tasks?user_id=2', token(1, 'admin'));
    assert.ok(one.body.data.every((t) => t.owner.id === 2));
  });

  it('validates query parameters (422)', async () => {
    const { status, body } = await get('/tasks?status=bogus&per_page=0', token(2, 'user'));
    assert.equal(status, 422);
    assert.deepEqual(Object.keys(body.error.fields).sort(), ['per_page', 'status']);
  });
});
