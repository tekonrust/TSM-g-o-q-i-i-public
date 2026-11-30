import express from 'express';
import { HttpError, requireAuth } from './auth.js';
import { tasksRouter } from './tasks.js';

export function createApp({ pool, jwtSecret }) {
  if (!jwtSecret || jwtSecret.length < 32) throw new Error('JWT_SECRET must be at least 32 characters.');

  const app = express();
  app.disable('x-powered-by');

  // Same response hardening as the PHP API (OWASP A02).
  app.use((_req, res, next) => {
    res.set({
      'X-Content-Type-Options': 'nosniff',
      'X-Frame-Options': 'DENY',
      'Content-Security-Policy': "default-src 'none'; frame-ancestors 'none'",
      'Referrer-Policy': 'no-referrer',
      'Cache-Control': 'no-store',
    });
    next();
  });

  app.get('/api/health', async (_req, res, next) => {
    try {
      await pool.query('SELECT 1');
      res.json({ status: 'ok', db: true });
    } catch (error) {
      next(error);
    }
  });

  // Middleware chain: auth runs before every /api/tasks handler.
  app.use('/api/tasks', requireAuth(jwtSecret), tasksRouter(pool));

  app.use((_req, _res, next) => next(new HttpError(404, 'Route not found.')));

  // Central error handler, same JSON error shape as the PHP API.
  // eslint-disable-next-line no-unused-vars
  app.use((error, _req, res, _next) => {
    const status = error instanceof HttpError ? error.status : 500;
    if (status === 500) console.error(error);
    const body = { message: status === 500 ? 'Something went wrong on the server.' : error.message };
    if (error.fields) body.fields = error.fields;
    res.status(status).json({ error: body });
  });

  return app;
}
