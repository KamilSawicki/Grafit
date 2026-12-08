# Grafit

## About

A note-taking app. Notes are written in Markdown, organized in a tree and can be linked to each other. An AI agent can access notes through an MCP server, with per-note access modes and masking of private data. Notes can be styled with CSS and exported to PDF.

Stack: Symfony 8.1 on PHP 8.6 (PHP-FPM), Caddy, PostgreSQL, Vue 3 (Vite). The app ships as a single container image; the database runs outside of it.

### The name

*Grafit* is Polish for graphite, the core of a pencil, the plainest tool for taking notes. Graphite is also built from stacked layers, much like notes nested in a tree, and the word echoes *graf* (Polish for graph), which is what linked notes form.

## Run

Every push to the `latest` branch runs the pipeline in GitHub Actions: it installs the PHP and frontend dependencies, lints and builds the assets, runs the Symfony linters and PHPUnit against PostgreSQL and, if everything passes, builds the image with the built assets and publishes it to GitHub Container Registry, tagged `latest` and with the build date (`YYMMDD`, e.g. `261206`):

```sh
podman run -d -p 8080:8080 \
  -e APP_SECRET=<secret> \
  -e DATABASE_URL='postgresql://user:password@host:5432/db?serverVersion=19&charset=utf8' \
  -v grafit-data:/app/var/share \
  ghcr.io/kamilsawicki/grafit:latest
```

The image expects the production PHP dependencies (`vendor`) and the built frontend assets (`public/build`) to be in place beforehand, so to build it locally install and build them first and use `grafit` as the image name above:

```sh
composer install --no-dev --no-scripts --no-autoloader
yarn install --immutable && yarn build
podman build -t grafit .
```

This replaces a development `vendor`; run `composer install` again afterwards to get the dev dependencies back.

On every start the container waits for the database (up to a minute) and runs pending Doctrine migrations before starting the server.

AI agents connect to the MCP server at `/mcp` with OAuth: each user registers a service in the settings and enters its client ID and secret in the agent. `APP_SECRET` also encrypts the OAuth refresh tokens and authorization codes, so changing it makes agents ask for access again.

The app is available at <http://localhost:8080>.

All persistent data, including notes and images, is stored in PostgreSQL. `var/share` holds only data that should survive restarts and image updates but is safe to lose: generated PDFs of shared notes, rate-limit counters and the key pair that signs OAuth access tokens for MCP clients. On start the container creates the key pair if it is missing. Losing the directory is harmless (PDFs are regenerated on the next request, MCP clients get new access tokens with their refresh tokens), but mount a volume there to keep it. Don't mount the whole `var/`: `var/cache` holds the cache built into the image and must be replaced with each new image. When using a host directory instead of a named volume, add `:U,Z` (e.g. `-v ./data:/app/var/share:U,Z`) so the container user can write to it (`Z` sets the SELinux label).

## Run dev mode

```sh
podman-compose build
podman-compose run --rm app composer install
podman-compose up -d
```

This starts the app at <http://localhost:8080> with PostgreSQL (user, password and database: `app`) and the Vite dev server on port `5173`, which serves the frontend with hot reload. Source code is mounted from the host, so changes are visible without rebuilding.

Run Symfony commands with `podman-compose exec app php bin/console <command>` and Yarn commands with `podman-compose exec node yarn <command>`, e.g. `yarn lint` (ESLint) and `yarn format` (Prettier).

Xdebug connects to your IDE on port `9003`. Map `/app` to the project directory and start a session with the `XDEBUG_TRIGGER=1` query parameter (or environment variable for CLI). Disable it with `XDEBUG_MODE=off podman-compose up -d`.
