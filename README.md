# DevKala CRM

Responsive lead management built with HTML, CSS and vanilla JavaScript, backed by PHP 8.1+ and MySQL 8 / MariaDB 10.4+. Designed for Hostinger shared hosting.

## Features

- Authentication with server sessions, password hashing, CSRF protection and login throttling.
- Shared lead pipeline, contact details, follow-up scheduling, ownership, opportunity values and activity history.
- Search, status/source/owner filters, configurable table columns, pagination and card view.
- Tasks, source/campaign attribution reports, INR pipeline reporting, custom fields and administrator-managed team accounts.
- Validated CSV import (1,000 rows per batch) and spreadsheet-safe CSV export.
- Light/dark appearance, responsive navigation and reduced-motion support.
- Company name and logo managed by administrators in Settings, shared across the workspace and sign-in screen. Logos support PNG, JPEG and WebP up to 500 KB and 2048 × 2048 pixels.
- Optimistic version checks prevent stale lead edits from overwriting changes.

## Install

1. Deploy [index.html](index.html), [assets](assets/), [api.php](api.php), [schema.sql](schema.sql) and [.htaccess](.htaccess).
2. Create a dedicated MySQL database. Copy [config.example.php](config.example.php) to `config.php` **on the server only**. Set database credentials and a random one-time setup key. `config.php` is excluded from Git and denied by Apache.
3. Read `api.php?action=session` to establish a CSRF session, then POST to `api.php?action=setup` with the `X-CSRF-Token` header and JSON `{key,name,email,password}`. Setup runs the schema and creates the first administrator; it refuses after any user exists. Password minimum is 12 characters.
4. Remove the setup key from the server configuration after initialization. Require HTTPS using Hostinger SSL settings.
5. Sign in and change the initial password in Settings. Create team members in Users & Roles.

## Development and validation

Run `npm run check` and `npm test`. PHP requires `pdo_mysql` and `mbstring`. Use `php -S localhost:8080` with a local configuration/database for development. Apache `.htaccess` protections do not apply to PHP's development server; never expose it publicly.

## Sync and data

Company branding is stored in the `workspace_settings` table. New installations include it in the schema; existing installations create it on the first administrator save. If the runtime database account cannot create tables, run the `CREATE TABLE IF NOT EXISTS workspace_settings` statement from [schema.sql](schema.sql) with a migration account before saving branding.

GitHub stores source code, not customer data. Hostinger automatically deploys `jabberdhami/CRM` branch `main` into the `app` directory. The server-only `config.php` lives in the parent document root, so deployments cannot erase it. The root Apache router in [.hostinger/router.htaccess](.hostinger/router.htaccess) serves the deployed app at the subdomain root. The API supports both a same-directory configuration for local development and a parent-directory configuration in production.

Leads, tasks, activities and users live in MySQL and are shared by signed-in team members. The visible workspace refreshes every 30 seconds when no form is being edited; Refresh also fetches changes immediately. Do not deploy a blank database on code updates. Hostinger account backups are managed separately from Git; CSV export is not a complete database backup.

The first administrator is `admin@devkala.com`. The temporary login is saved privately in `.local/CRM-login.txt` and may have been changed by the owner. Setup is disabled in the deployed configuration after initialization.

## Scope and limits

All team members can view and update shared leads and tasks. Administrators manage users/custom fields and delete leads. Campaigns summarize lead sources; they do not send bulk messages. Call, WhatsApp and email buttons open external communication apps, with manual activity logging. No file attachments, automated reminders, password-reset email, or spreadsheet binary import is implemented. The workspace loads the 10,000 most recently updated leads and displays a notice at that limit. Follow-up dates use the team's local wall-clock time; use a consistent time zone. Database activity timestamps use Asia/Kolkata (UTC+05:30). Production acceptance includes authenticated CRUD, CSRF enforcement, CSV validation, HTTPS and responsive browser checks.
