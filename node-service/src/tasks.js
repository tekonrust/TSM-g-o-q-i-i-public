import { Router } from 'express';
import { HttpError } from './auth.js';

const STATUSES = ['todo', 'in-progress', 'done'];

function parseListQuery(query) {
  const fields = {};
  const status = query.status && query.status !== 'all' ? String(query.status) : null;
  if (status && !STATUSES.includes(status)) fields.status = `Status must be one of: ${STATUSES.join(', ')}.`;

  const page = query.page === undefined ? 1 : Number(query.page);
  if (!Number.isInteger(page) || page < 1) fields.page = 'Page must be a positive integer.';

  const perPage = query.per_page === undefined ? 10 : Number(query.per_page);
  if (!Number.isInteger(perPage) || perPage < 1 || perPage > 100) fields.per_page = 'per_page must be between 1 and 100.';

  let userId = null;
  if (query.user_id !== undefined && query.user_id !== '') {
    userId = Number(query.user_id);
    if (!Number.isInteger(userId) || userId < 1) fields.user_id = 'user_id must be a positive integer.';
  }

  if (Object.keys(fields).length) throw new HttpError(422, 'Some fields are invalid.', fields);
  return { status, page, perPage, userId };
}

const present = (row) => ({
  id: row.id,
  title: row.title,
  description: row.description,
  status: row.status,
  priority: row.priority,
  due_date: row.due_date,
  user_id: row.user_id,
  owner: { id: row.user_id, name: row.owner_name, email: row.owner_email },
  created_at: row.created_at.toISOString(),
  updated_at: row.updated_at.toISOString(),
});

export function tasksRouter(pool) {
  const router = Router();

  // GET /api/tasks?status=&page=&per_page=&user_id=  (same contract as the PHP API)
  router.get('/', async (req, res, next) => {
    try {
      const query = parseListQuery(req.query);
      const isAdmin = req.user.role === 'admin';
      if (!isAdmin && query.userId !== null && query.userId !== req.user.id) {
        throw new HttpError(403, 'You can only view your own tasks.');
      }
      const ownerFilter = isAdmin ? query.userId : req.user.id;

      // Numbered placeholders ($1, $2) instead of PDO's ? / :name.
      const where = [];
      const params = [];
      if (ownerFilter !== null) {
        params.push(ownerFilter);
        where.push(`t.user_id = $${params.length}`);
      }
      if (query.status) {
        params.push(query.status);
        where.push(`t.status = $${params.length}`);
      }
      const whereSql = where.length ? `WHERE ${where.join(' AND ')}` : '';

      // Two independent queries run in parallel on two pooled connections.
      const [rows, count] = await Promise.all([
        pool.query(
          `SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority, t.due_date,
                  t.created_at, t.updated_at, u.name AS owner_name, u.email AS owner_email
             FROM tasks t
             JOIN users u ON u.id = t.user_id
             ${whereSql}
            ORDER BY t.id DESC
            LIMIT $${params.length + 1} OFFSET $${params.length + 2}`,
          [...params, query.perPage, (query.page - 1) * query.perPage],
        ),
        pool.query(`SELECT COUNT(*)::int AS total FROM tasks t ${whereSql}`, params),
      ]);

      const total = count.rows[0].total;
      res.json({
        data: rows.rows.map(present),
        meta: { page: query.page, per_page: query.perPage, total, total_pages: Math.ceil(total / query.perPage) },
      });
    } catch (error) {
      next(error);
    }
  });

  return router;
}
