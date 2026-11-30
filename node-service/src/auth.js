import jwt from 'jsonwebtoken';

export class HttpError extends Error {
  constructor(status, message, fields) {
    super(message);
    this.status = status;
    this.fields = fields;
  }
}

/**
 * Express middleware: verifies the same HS256 access tokens the PHP API issues
 * (shared JWT_SECRET), so one login works against both services.
 */
export function requireAuth(secret) {
  return (req, _res, next) => {
    const match = /^Bearer\s+(\S+)$/i.exec(req.get('authorization') ?? '');
    if (!match) return next(new HttpError(401, 'Authentication required.'));
    try {
      const claims = jwt.verify(match[1], secret, { algorithms: ['HS256'], issuer: 'task-manager' });
      req.user = { id: Number(claims.sub), role: claims.role, name: claims.name };
      return next();
    } catch (error) {
      return next(new HttpError(401, error.name === 'TokenExpiredError' ? 'Token has expired.' : 'Invalid token.'));
    }
  };
}
