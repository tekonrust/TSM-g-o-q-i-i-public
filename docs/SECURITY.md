# Security review: OWASP Top 10:2025

This maps each OWASP Top 10:2025 category (https://owasp.org/Top10/2025/) to the controls in this project, what was found and fixed during review, and the risks deliberately left open.

## Findings fixed in this review

| # | Finding | Category | Fix |
|---|---|---|---|
| 1 | 7 known vulnerabilities in frontend dependencies (2 critical, in dev tooling) and 4 in the Node service, including an open redirect in React Router's `useNavigate`, which the login page uses | A03 | Upgraded to patched, pinned versions (React Router 7.18.5, Vite 6.4.5, Vitest 4.1.12, Express 4.22.3), each released at least two weeks earlier. `npm audit`: 0 vulnerabilities in both projects. |
| 2 | Unlimited password guessing | A06, A07 | 5 failures per email or 50 per IP in 15 minutes lock login with `429` and `Retry-After`. A successful login resets the email counter. |
| 3 | No security headers; `X-Powered-By: PHP/8.3.6` disclosed the runtime version | A02 | `nosniff`, `X-Frame-Options: DENY`, `default-src 'none'` CSP, `no-referrer` and `no-store` on every API response (PHP and Node); `X-Powered-By` removed. |
| 4 | Debug error messages enabled in `.env.example`, and the example JWT secret was long enough to pass validation | A02, A04 | Debug output is impossible when `APP_ENV=production`. A missing `APP_ENV` counts as production. Production refuses to start with a placeholder secret. |
| 5 | JSON endpoints accepted `text/plain` bodies, which cross-site forms can send without a CORS preflight | A01, A06 | Bodies must be `application/json` (`415` otherwise) and at most 64 KB (`413`). |
| 6 | Refresh cookie `Secure` flag depended only on manual configuration | A04 | Set automatically when the request arrived over HTTPS, directly or through a trusted proxy. |
| 7 | No record of failed logins, lockouts, token theft or denied access | A09 | Structured `[security]` JSON log lines: `login_failed`, `login_throttled`, `refresh_token_reuse`, `access_denied`, `rate_limited`. |
| 8 | Unbounded calls to the paid AI API | A06 | 20 suggestions per user per 10 minutes. |

Each fix has a test: `tests/Integration/SecurityApiTest.php` and `tests/Unit/AppSecurityTest.php`.

## Controls by category

**A01: Broken Access Control**
- Every task route goes through the authentication middleware. Admin routes add a role check (`App.php`).
- Ownership is checked on every single-task operation: `TaskController::authorizedTask()` returns 404 if the task is missing and 403 if it isn't yours.
- Users can't list another user's tasks, or create or reassign tasks for them.
- Self-registration always creates the `user` role.
- The role is re-read from the database on each request, so demotions and deleted accounts take effect immediately, not when the token expires.
- SSRF, which is now part of this category: the only outbound call goes to a fixed API URL. No user-supplied URL is ever fetched.

**A02: Security Misconfiguration.** Hardening headers on the API, and on the app's nginx a strict Content-Security-Policy (`default-src 'self'`, no inline scripts, `frame-ancestors 'none'`), `server_tokens off` and Apache `ServerTokens Prod`. Also: a generic 500 response in production, and config read from the environment (nothing baked into images). CORS is off by default and allows only an exact origin match when enabled.

**A03: Software Supply Chain Failures**
- Exact version pins with committed lockfiles.
- `npm audit` is clean in both Node projects.
- The PHP backend has no runtime dependencies at all; PHPUnit is dev-only.

**A04: Cryptographic Failures**
- Passwords: bcrypt via `password_hash`, with automatic rehash on login when the algorithm changes.
- JWTs: HS256 with the algorithm pinned on verify, signatures compared in constant time, and a secret of at least 32 characters required.
- Refresh tokens: 256-bit random values, stored only as SHA-256 hashes.

**A05: Injection**
- Every query uses server-side prepared statements, including integer-bound `LIMIT`/`OFFSET`.
- Column names in dynamic `INSERT`/`UPDATE` come from a fixed allow-list, never from request keys.
- React escapes all output, and `dangerouslySetInnerHTML` is not used.
- Prompt injection into the priority suggester is handled by escaping and tagging user text (see `docs/AI_FEATURE.md`).

**A06: Insecure Design**
- Rate limits on login and on AI calls.
- Mass-assignment protection: unknown fields are ignored.
- `per_page` is capped at 100.
- Refresh tokens rotate, and reuse of an old one revokes all of that user's sessions.

**A07: Authentication Failures**
- Password policy: at least 8 characters with a letter and a digit; bcrypt's 72-byte limit is enforced rather than silently truncating.
- Login error messages are generic, and login timing is the same whether or not the email exists.
- Access tokens last 15 minutes and live only in browser memory.
- The refresh token sits in an `HttpOnly`, `SameSite=Strict` cookie scoped to `/api/auth`.
- Logout revokes the refresh token on the server.

**A08: Software or Data Integrity Failures**
- JSON is the only input format, so no native deserialization of untrusted data.
- JWT `alg` is fixed server-side, so `alg: none` is rejected; there's a test for it.
- Model output is re-validated against the enum before use.

**A09: Logging and Alerting Failures**
- Security event log as described above.
- Admin changes to tasks go to the `audit_logs` table.
- Passwords and tokens are never logged.

**A10: Mishandling of Exceptional Conditions**
- One global handler turns every exception into a JSON error; stack traces go only to the server log.
- Auth fails closed: any token or decoding problem gives 401.
- The AI path degrades to keyword rules instead of failing.
- Configuration errors fail closed in production.

## Accepted risks and next steps

- **Account enumeration on registration.** `409 Email already exists` reveals registered emails. Login doesn't leak this. Fixing it properly needs email verification ("check your inbox" for both cases), which is out of scope.
- **No CAPTCHA or registration rate limit.** Add one before opening sign-up publicly.
- **Stolen access tokens stay valid up to 15 minutes after logout.** That's the trade-off for stateless JWTs, limited by the short lifetime. A denylist of token IDs would close it, at the cost of a lookup per request.
- **No MFA and no password reset flow.**
- **Google Fonts** is a third-party request; self-host the font to remove it.
- **`composer.lock`** should be generated with `composer install` and committed, so PHP dev tools are pinned like the npm packages.
- **Login failure logs include email addresses** (personal data). Set log retention accordingly.
