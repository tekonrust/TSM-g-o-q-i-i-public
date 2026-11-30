import { createApp } from './app.js';
import { createPool } from './db.js';

const pool = createPool();
const port = Number(process.env.PORT ?? 4000);
const server = createApp({ pool, jwtSecret: process.env.JWT_SECRET }).listen(port, () => {
  console.log(`Node task API listening on :${port}`);
});

// Close the pool cleanly so in-flight queries finish on shutdown (docker stop sends SIGTERM).
for (const signal of ['SIGINT', 'SIGTERM']) {
  process.on(signal, () => server.close(() => pool.end().then(() => process.exit(0))));
}
