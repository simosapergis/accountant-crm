# Accountant CRM

Accountant CRM is a PHP and MariaDB web application for managing accounting office clients, tasks, appointments, and related records.
It includes task and client management, recurring tasks, reusable task titles and payment methods, a personal diary, and PDF/Excel exports.

## Run locally with Docker Compose

Requirements: Docker Desktop or Docker Engine with the Compose plugin.

1. Copy `.env.example` to `.env` if you have not already created it.
2. Add a private signing key of at least 32 characters to `.env`:

   ```bash
   printf 'CRM_SECURITY_HMAC_KEY=%s\n' "$(openssl rand -hex 32)" >> .env
   ```

3. Start the application and database:

   ```bash
   docker compose up --build -d
   ```

4. Open <http://localhost:8080>.
5. Create an administrator account from the project root:

   ```bash
   docker compose exec -it app php create_user.php
   ```

The database is initialized from `accountant_crm.sql` on its first startup.
The SQL file creates the schema but does not create login accounts.
The account creation command runs interactively and accepts the `admin` or `user` role.

To stop the containers, run `docker compose down`.
The database is stored in a Docker volume and remains available when containers are stopped.
To permanently delete the local database volume and its data, run `docker compose down -v`.

The example database credentials in `.env.example` are for local development only.
Use private credentials and a unique signing key for any shared or hosted environment.

## Local development without Docker

The application requires PHP 8.3, MariaDB 10.11, and the PHP `mysqli`, `gd`, `mbstring`, and `zip` extensions.
Configure the application using a private PHP configuration file outside the web root, as described in [the deployment guide](docs/crm-specs/deployment.md).
Install the PHP dependencies from the application directory with `composer install`.

## Project structure

- `ACCOUNTANT_CRM/` contains the PHP application, assets, exports, imports, migrations, and CLI commands.
- `accountant_crm.sql` contains the initial database schema used by Docker Compose.
- `docs/crm-specs/` contains requirements, design decisions, acceptance criteria, development workflow, deployment guidance, and implementation status.
- `tests/` contains the automated test harness and browser tests.
- `COMMANDS.md` documents useful local Docker and database commands.

## Development and tests

Read [the specification entry point](docs/crm-specs/START_HERE.md) before making substantial feature, security, schema, or deployment changes.
It links to the canonical requirements and acceptance criteria and describes the test workflow.
The test harness has separate dependencies under `tests/`; consult the documented test setup before running tests.

## Deployment

Deployment requires environment-specific configuration, database migration, web-root and subdirectory setup, and scheduler configuration for recurring tasks.
Follow [the deployment guide](docs/crm-specs/deployment.md) and verify its hosting-specific requirements before deploying.
