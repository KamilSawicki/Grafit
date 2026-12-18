# Grafit

## About

A note-taking app. Notes are written in Markdown, organized in a tree and can be linked to each other. An AI agent can access notes through an MCP server, with per-note access modes and masking of private data. Notes can be styled with CSS and exported to PDF.

Stack: Symfony 8.1 on PHP 8.6 (PHP-FPM), Caddy, PostgreSQL, Vue 3 (Vite). The app ships as a single container image; the database runs outside of it.

### The name

*Grafit* is Polish for graphite, the core of a pencil, the plainest tool for taking notes. Graphite is also built from stacked layers, much like notes nested in a tree, and the word echoes *graf* (Polish for graph), which is what linked notes form.

## Run

Grafit ships as a single container image: `ghcr.io/kamilsawicki/grafit`. How you run it (Docker, Podman, Compose, rootless or not, which reverse proxy) is up to you. This section describes what the image needs.

### Requirements

- **PostgreSQL**, reachable from the container. Tested with PostgreSQL 19.
- **HTTPS** for anything beyond local testing. The container serves plain HTTP on port `8080`; terminate TLS in your reverse proxy. AI agents connecting over MCP require HTTPS.

### Configuration

| Variable | Required | Description |
| --- | --- | --- |
| `APP_SECRET` or `APP_SECRET_FILE` | yes | Application secret, at least 32 characters. `APP_SECRET_FILE` reads it from a file, e.g. a Docker or Podman secret. |
| `DATABASE_URL` | yes | `postgresql://user:password@host:5432/db?serverVersion=19&charset=utf8` |
| `SYMFONY_TRUSTED_PROXIES` | behind a reverse proxy | Addresses of your reverse proxy (comma-separated IPs or CIDR ranges, or `private_ranges`), so the app trusts its `X-Forwarded-*` headers. Without it the app generates `http` links and refuses some requests from the browser. |

Generate the secret once:

```sh
openssl rand -hex 32
```

The container refuses to start when the secret is missing, shorter than 32 characters or equal to the development value. Keep it stable and back it up. The secret signs "remember me" cookies and links, and encrypts OAuth authorization data and the AI provider API keys stored in the database. Changing it logs out all users, makes AI agents ask for access again and requires entering the API keys again. Change it only if it leaks.

The reverse proxy must pass `X-Forwarded-For`, `X-Forwarded-Host`, `X-Forwarded-Proto` and `X-Forwarded-Port` and connect to the container from a private address (it does when it runs in a container network or on the same host).

### Persistent data

- **Database**: notes, versions, images, users, shares, OAuth clients and sessions.
- **Volume at `/app/var/share`**: generated PDFs of shared notes, rate-limit counters and the key pair that signs OAuth access tokens for MCP clients (created on first start). Losing it is harmless: PDFs are regenerated and MCP clients get new access tokens with their refresh tokens. Mount only this directory, not the whole `/app/var`: `var/cache` holds the cache built into the image. When using a host directory instead of a named volume, add `:U,Z` (e.g. `-v ./data:/app/var/share:U,Z`) so the container user can write to it (`Z` sets the SELinux label).

### First run

Open the app in the browser. The setup wizard (`/setup`) asks for the language and the domain and creates the first administrator account.

AI agents connect to the MCP server at `/mcp` with OAuth: each user registers a service in the settings and enters its client ID and secret in the agent.

### Updating

Images are tagged `latest` and with the build date (`YYMMDD`, e.g. `261206`). Pin a date tag in production and update it deliberately:

1. Back up the database.
2. Change the image tag and recreate the container.

On every start the container waits for the database (up to a minute) and runs pending database migrations. Run a single instance of the app at a time.

### Backups

Back up the database (e.g. `pg_dump`), the `/app/var/share` volume and the application secret.

### Examples

Docker:

```sh
openssl rand -hex 32 > app_secret
docker run -d --name grafit -p 8080:8080 \
  -e APP_SECRET_FILE=/run/secrets/app_secret \
  -v ./app_secret:/run/secrets/app_secret:ro \
  -e DATABASE_URL='postgresql://grafit:password@db-host:5432/grafit?serverVersion=19&charset=utf8' \
  -e SYMFONY_TRUSTED_PROXIES=private_ranges \
  -v grafit-data:/app/var/share \
  ghcr.io/kamilsawicki/grafit:latest
```

Podman with a secret:

```sh
openssl rand -hex 32 | podman secret create grafit_app_secret -
podman run -d --name grafit -p 8080:8080 \
  --secret grafit_app_secret \
  -e APP_SECRET_FILE=/run/secrets/grafit_app_secret \
  -e DATABASE_URL='postgresql://grafit:password@db-host:5432/grafit?serverVersion=19&charset=utf8' \
  -e SYMFONY_TRUSTED_PROXIES=private_ranges \
  -v grafit-data:/app/var/share \
  ghcr.io/kamilsawicki/grafit:latest
```

Compose with PostgreSQL:

```yaml
services:
  grafit:
    image: ghcr.io/kamilsawicki/grafit:latest
    ports:
      - "8080:8080"
    environment:
      APP_SECRET_FILE: /run/secrets/app_secret
      DATABASE_URL: postgresql://grafit:password@database:5432/grafit?serverVersion=19&charset=utf8
      SYMFONY_TRUSTED_PROXIES: private_ranges
    secrets:
      - app_secret
    volumes:
      - grafit-data:/app/var/share
    depends_on:
      database:
        condition: service_healthy

  database:
    image: docker.io/library/postgres:19-alpine
    environment:
      POSTGRES_DB: grafit
      POSTGRES_USER: grafit
      POSTGRES_PASSWORD: password
    volumes:
      - database-data:/var/lib/postgresql
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U grafit -d grafit"]
      interval: 5s
      timeout: 5s
      retries: 10

secrets:
  app_secret:
    file: ./app_secret

volumes:
  grafit-data:
  database-data:
```

## Run dev mode

```sh
podman-compose build
podman-compose run --rm app composer install
podman-compose up -d
```

This starts the app at <http://localhost:8080> with PostgreSQL (user, password and database: `app`) and the Vite dev server on port `5173`, which serves the frontend with hot reload. Source code is mounted from the host, so changes are visible without rebuilding.

Run Symfony commands with `podman-compose exec app php bin/console <command>` and Yarn commands with `podman-compose exec node yarn <command>`, e.g. `yarn lint` (ESLint) and `yarn format` (Prettier).

Xdebug connects to your IDE on port `9003`. Map `/app` to the project directory and start a session with the `XDEBUG_TRIGGER=1` query parameter (or environment variable for CLI). Disable it with `XDEBUG_MODE=off podman-compose up -d`.

### Building the image

Every push to the `latest` branch runs the pipeline in GitHub Actions: it installs the PHP and frontend dependencies, lints and builds the assets, runs the Symfony linters and PHPUnit against PostgreSQL and, if everything passes, builds the image with the built assets and publishes it to GitHub Container Registry, tagged `latest` and with the build date.

The image expects the production PHP dependencies (`vendor`) and the built frontend assets (`public/build`) to be in place beforehand, so to build it locally install and build them first:

```sh
composer install --no-dev --no-scripts --no-autoloader
yarn install --immutable && yarn build
podman build -t grafit .
```

This replaces a development `vendor`; run `composer install` again afterwards to get the dev dependencies back.
