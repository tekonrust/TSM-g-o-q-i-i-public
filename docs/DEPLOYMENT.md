# Cloud deployment (Task 6)

**Status: designed and documented, not deployed.** Continuous integration is built and runs on every push (`.github/workflows/ci.yml`). The deployment below reuses the Docker images from Task 4 unchanged; only configuration differs between environments.

## Target architecture on AWS

```
                 Internet (HTTPS)
                        │
              ┌─────────▼──────────┐
              │ EC2 instance        │  Security group: 80/443 from anywhere, 22 closed (use SSM Session Manager)
              │  Caddy (TLS, :443)  │  automatic Let's Encrypt certificates
              │   └▶ frontend :8080 │  nginx: React build + /api proxy   ◀─ same images as docker-compose
              │        └▶ backend   │  Apache + PHP API
              └─────────┬──────────┘
                        │ 3306, only from the EC2 security group
              ┌─────────▼──────────┐
              │ RDS for MySQL 8.0   │  automated backups, encryption at rest, not publicly accessible
              └────────────────────┘
   SSM Parameter Store (SecureString): JWT_SECRET, DB_PASSWORD, ANTHROPIC_API_KEY
```

| Concern | Service | Why |
|---|---|---|
| Compute | EC2, small burstable instance running Docker Compose | Runs the exact containers already tested in CI, and stays within free-tier-sized resources |
| Database | RDS for MySQL 8.0, smallest instance class | Managed backups, patching and encryption; the app needs no code change, only `DB_HOST` |
| Secrets | SSM Parameter Store, SecureString | Encrypted with KMS; read by the instance role at start-up, never stored in the repo or the images |
| TLS | Caddy on the instance (or an ALB with an ACM certificate) | HTTPS is required for `COOKIE_SECURE`; Caddy is free, an ALB costs extra but scales out |
| Storage | Not needed | The app stores no files. S3 would hold user uploads if that feature were added |

Check the current AWS Free Tier terms for your account before creating resources: https://aws.amazon.com/free/

## Steps

1. **Database.** Create an RDS MySQL 8.0 instance with public access disabled. Its security group allows 3306 only from the EC2 instance's security group. Load the schema once from the instance:
   ```bash
   for f in backend/database/0*.sql; do mysql -h "$RDS_ENDPOINT" -u admin -p taskmanager < "$f"; done
   ```
   Then create a least-privilege app user with `SELECT, INSERT, UPDATE, DELETE` on `taskmanager.*`, and change or delete the seeded demo accounts.

2. **Secrets.**
   ```bash
   aws ssm put-parameter --name /taskmanager/JWT_SECRET  --type SecureString --value "$(openssl rand -hex 32)"
   aws ssm put-parameter --name /taskmanager/DB_PASSWORD --type SecureString --value '<app user password>'
   aws ssm put-parameter --name /taskmanager/ANTHROPIC_API_KEY --type SecureString --value '<optional>'
   ```
   The EC2 instance role gets `ssm:GetParametersByPath` on `/taskmanager/*` and `kms:Decrypt`. No access keys are stored on the server.

3. **Instance.** Launch Ubuntu 24.04 with Docker installed and the instance role attached. On start-up, a script writes the parameters into a root-only `.env` file (mode 600) next to `docker-compose.yml`, alongside:
   ```
   APP_ENV=production        # enables production guards: no debug output, no placeholder secrets
   DB_HOST=<RDS endpoint>
   COOKIE_SECURE=true
   ```

4. **Run without the local database containers.** Production uses RDS, so only the app services start, and their dependency on the local `db` service is removed in a small override file:
   ```yaml
   # docker-compose.prod.yml   (needs Docker Compose 2.24+ for !reset)
   services:
     backend:
       depends_on: !reset {}
   ```
   ```bash
   docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build backend frontend
   ```
   Caddy terminates TLS with a two-line Caddyfile (`example.com { reverse_proxy localhost:8080 }`). With `TRUST_PROXY=true` already set for the backend, the API sees the real client IP and HTTPS scheme.

## CI/CD

**Built (CI):** every push and pull request runs four jobs:
- the PHP unit tests, plus integration tests against a real MySQL;
- the frontend `npm audit`, tests and production build;
- the Node service tests against a real PostgreSQL;
- a full `docker compose up --wait` with smoke tests through nginx.

Dependabot opens weekly update PRs for npm, Composer, Docker base images and GitHub Actions.

**Designed (CD):** a deploy job runs only when CI passes on `main`:

1. Build the three images and push them to Amazon ECR (or GitHub Container Registry), tagged with the commit SHA.
2. Authenticate to AWS with GitHub's OIDC provider and a narrowly scoped IAM role, so no long-lived AWS keys are stored in GitHub secrets.
3. `aws ssm send-command` tells the instance to `docker compose pull && docker compose up -d`. Rolling back means re-deploying the previous SHA.

## Alternative: Google Cloud

- **Cloud Run** for the frontend and backend containers. They run unchanged, and Cloud Run provides HTTPS.
- **Cloud SQL for MySQL 8.0**, connected through the Cloud SQL connector.
- **Secret Manager** for secrets, mounted as environment variables.
- Cloud Run scales to zero, which keeps a demo inexpensive. The trade-off is more moving parts than one VM, and nginx's `/api` upstream would point at the backend service URL instead of the Compose service name.

## Production checklist

- `APP_ENV=production` and a random `JWT_SECRET`; the API refuses to start otherwise.
- HTTPS only, with `COOKIE_SECURE=true`.
- Demo accounts removed or their passwords changed.
- phpMyAdmin not deployed.
- RDS not publicly accessible; database user limited to DML.
- Container logs shipped to CloudWatch, with alerts on `[security]` events such as `refresh_token_reuse` and spikes in `login_throttled`.
