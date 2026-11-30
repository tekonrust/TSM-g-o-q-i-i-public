import pg from 'pg';

// Return DATE columns as 'YYYY-MM-DD' strings. By default node-postgres turns
// them into JS Date objects at local midnight, which can shift the day when
// serialised to JSON in another time zone.
pg.types.setTypeParser(1082, (value) => value);

/**
 * One pool per process, created at startup and shared by every request.
 * PHP opens a connection per request; a long-lived Node process reuses a
 * small set of connections instead.
 */
export function createPool(connectionString = process.env.DATABASE_URL) {
  return new pg.Pool({ connectionString, max: Number(process.env.PG_POOL_MAX ?? 10), idleTimeoutMillis: 30_000 });
}
