# Monitor Web

Standalone React + TypeScript SPA for PC Monitor. Laravel API and PostgreSQL live in the sibling `monitor-api` project.

## Local Docker workflow

Run commands from `monitor-api`:

```powershell
docker compose up --build -d
docker compose ps
```

Open `https://monitor.localhost`. The web application is served by Nginx, while Caddy routes `/admin/api/*` and `/api/*` to Laravel. Both are on the same origin so administrator login can use Laravel's session and CSRF cookies.

## Frontend development

```powershell
npm install
npm run dev
```

For the complete local stack, run Docker Compose because the API and database must be available. The production container builds this directory into static assets and serves SPA routes through Nginx.
