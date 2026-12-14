# Kaly Demo App

A small application that proves Kaly can be used from the outside.

It is intentionally not a demo of every feature and not a project generator: three
modules, one dynamic CMS, one declared route table with a claim, one versioned
JSON API, PostgreSQL, Doctrine DBAL and Migrations, a durable task worker and a
mailer. The goal is to reveal friction in real composition, not to exhibit the
framework.

This application is the 0.8 reference implementation of the Kaly roadmap: it
consumes **published** Kaly packages, and CI also runs it against a candidate
commit of `lekoala/kaly`. It is an application repository, not a Composer
package: it is not published on Packagist and is meant to be cloned and run.

## Stack

- PHP 8.4, PostgreSQL 18
- `lekoala/kaly` 0.20, `lekoala/kaly-di` 0.7, `lekoala/kaly-tasks` 0.8
- `lekoala/kaly-forms` 0.3 for form presentation
- Doctrine DBAL 4 and Doctrine Migrations 3
- Symfony Mailer, Nyholm PSR-7, `lekoala/kaly-tpl` 0.7
- Actual CSS 0.22.0, vendored as local assets, for the page and form theme
- OpenAPI 3.1 contract and `league/openapi-psr7-validator` 0.24 for contract tests
- Sentry 4 and Monolog 3 for the opt-in development telemetry
- `lekoala/kaly-tests` 0.14, `lekoala/kaly-mago` 0.4 (lint rules), Mago 1.66.3 (analysis and Guard)
- Buggregator 2.17.1 and `buggregator/trap` 1.26 in the development environment

`kaly` 0.20, `kaly-forms` 0.3, `kaly-mago` 0.4, `kaly-tests` 0.14 and
`kaly-tpl` 0.7 are consumed from their released lines for this integration.

## Modules

```
modules/
  Pages/                    the CMS, mounted on /
    config.php              composition root
    src/PageResolver.php    ResolverInterface: pages stored in PostgreSQL
    src/PageUrlGenerator.php application-owned url generation
    templates/

  Docs/                     a declared module, mounted on /docs
    config.php              declares the repository convention
    routes.php              route table and /help claim
    src/Controller/         docs, contact and help controllers
    src/Contact/            input, form definition, message, repository, use case
    src/Task/               the persistable acknowledgement task
    templates/

  Api/                      the machine surface, mounted on /api
    config.php              JSON body parser and write policy
    routes.php              /v1 group, contract and docs routes
    openapi.yaml            OpenAPI 3.1 contract
    src/V1/                 page and contact controllers
    templates/              static API documentation
```

`Pages` owns the root and resolves paths through the database. `Docs` declares
its route table and `/help` claim in `routes.php`. Kaly discovers that file next
to `config.php` and runs it after the module configuration, so neither file
needs a manual inclusion. Each module uses `bindConvention()` to resolve its
repository interfaces to their `Dbal` implementations.

The deliberate asymmetry is visible in code:

- `PageResolver` answers whether a url exists, at runtime, without enumerating
  pages;
- `PageUrlGenerator` is an application service that produces those urls. The
  router never generates them. `Docs` injects the generator where it links to a
  CMS page.

## Routes

| Method | Path | Source |
| --- | --- | --- |
| GET | `/` | CMS row (`path = ''`) |
| GET | `/about` | CMS row |
| GET | `/field-notes/hello` | CMS row |
| GET | `/field-notes/café` | CMS row, encoded segment |
| GET | `/docs` | route table `docs:index` |
| GET | `/docs/guides/{slug}` | route table `docs:guide` |
| GET | `/docs/contact` | route table `docs:contact` |
| POST | `/docs/contact` | route table `docs:contact.submit` |
| GET | `/docs/contact/sent` | route table `docs:contact.sent` |
| GET | `/docs/failure` | deliberate 500 for error-behaviour tests |
| GET | `/help` | claim, route `docs:help` |
| GET | `/api/v1/pages/{slug}` | route table `api:v1.page` |
| POST | `/api/v1/contact` | route table `api:v1.contact` |
| GET | `/api/openapi.yaml` | route table `api:openapi` |
| GET | `/api/docs` | route table `api:docs` |

## JSON API

`modules/Api` exposes the CMS and the contact workflow as versioned JSON. It
reuses `Pages\PageRepository`, `ContactInput` and `SubmitContactMessage`; it owns
no second domain, mapping or validation pipeline.

- `POST /api/v1/contact` is JSON-only, maps and validates through Kaly, and
  answers `202` once the message and its task are committed.
- Errors under `/api` are always RFC 9457 `application/problem+json`, including
  router 404/405 without an `Accept` header.
- `modules/Api/openapi.yaml` is an OpenAPI 3.1 contract; the test suite validates
  real responses and requests against it with `league/openapi-psr7-validator`.
- `/api/docs` is a static page, readable without JavaScript.

The pipeline, the status policy, the contract choices and the kaly-tests
findings are documented in [`docs/api.md`](docs/api.md). The endpoint is a
demonstration surface: it has no authentication and no rate limiting.

## Quick start

Requirements: PHP 8.4 with `pdo_pgsql`, `dom` and `mbstring`, Composer 2, Docker.

```bash
docker compose up -d postgres
composer install
composer db:reset -- --force     # schema, migrations and seed data
composer serve                   # http://127.0.0.1:8080
```

`composer migrate` applies pending migrations without touching data.
`composer db:reset -- --force` drops the public schema, re-runs the migrations
and seeds the pages. It refuses to run without `--force`.

Environment defaults live in `.env`; `.env.local` overrides them (and is
ignored by Git). `DATABASE_URL` and `MAILER_DSN` are the two values to change
for a real deployment.

Scalar configuration follows the constructor names through
`Definitions::parametersFromEnv()`:

| Object | Prefix | Variables |
| --- | --- | --- |
| `DatabaseConfig` | `DATABASE` | `DATABASE_URL` |
| `MailerConfig` | `MAILER` | `MAILER_DSN`, `MAILER_FROM` |
| `WorkerConfig` | `WORKER` | `WORKER_QUEUES`, `WORKER_LEASE_SECONDS`, `WORKER_TASK_TIMEOUT_SECONDS`, `WORKER_IDLE_SLEEP_MS`, `WORKER_STOP_WHEN_EMPTY` |

Units are part of the name where the value has one. `WORKER_QUEUES` is a list,
so it is supplied explicitly; `EnvParameters` deliberately ignores arrays.

## Tasks and mail

A contact submission is one transaction:

1. `contact_messages` row;
2. `contact.acknowledge` task, on the **same** DBAL connection used by the
   application, therefore in the same transaction.

That makes this composition a transactional outbox: a rollback removes both;
a commit makes both durable. `kaly-tasks` documents this guarantee for a
dispatcher on the application connection; the demo app proves it with a test
that makes the dispatcher fail and asserts the message was rolled back.

A deferred design that splits the acknowledgement into a durable
CRM → email → SMS sequence is recorded in
[`docs/task-sequences-experiment.md`](docs/task-sequences-experiment.md). It is
a proposal, not implemented: the demo keeps the single
`contact.acknowledge` task.

The worker sends through `AcknowledgementSender`, the application service the
task receives in `__invoke()`. Tests replace Symfony's `MailerInterface`, not
the application service, so injection and the task invocation stay real.

```bash
composer worker
WORKER_STOP_WHEN_EMPTY=1 composer worker   # drain the queue once
```

The worker runs with its own connection, as in the production script. Keep it
under a supervisor (systemd, supervisord, a container restart policy); it
recycles itself after `WORKER_*` limits. `deploy/kaly-demo-app-worker.service`
is a systemd example.

## Forms and presentation

The contact form is the reference composition for `lekoala/kaly-forms`:

- `ContactInput` remains the authoritative request schema and validation;
- `Docs\Contact\ContactForm` owns fields, labels and HTML hints, never CSS;
- `ContactController` uses `InputMapper::mapResult()` so an invalid submission
  is answered with 400 or 422 and the same form re-rendered with its values and
  errors;
- a valid submission still runs `SubmitContactMessage` and redirects with 303;
- `App\Forms\FormErrors` is the only bridge from Kaly `Violation` to
  `Kaly\Forms\FormError`, using Kaly's own message resolver;
- `CsrfMiddleware` protects the module and `ContactForm` carries the hidden
  `_csrf` field.

`App\Forms\ActualTheme` maps `kaly-forms` render roles to documented Actual CSS
classes, and `bootstrap.php` installs it as a `RenderProfile`. It consumes
`ThemeContext::controlKind()` instead of inspecting field classes, and
implements `RequiredMarkerProvider` to render the Actual CSS required marker.
The form definition does not know the design system. Actual CSS 0.22.0 is
vendored under `public/assets/vendor/actual-css/0.22.0/`; `public/assets/app.css`
only adds page policy. The page works without JavaScript and follows the
visitor's light/dark preference.

The integration decisions, the mapping and the frictions found are documented
in [`docs/forms.md`](docs/forms.md).

## Tests

```bash
docker compose up -d postgres
composer test
```

The suite covers:

- CMS resolution from PostgreSQL, accented path segments, application-owned
  generation;
- declared routes, the claim island, 404 and 405, canonical 307 redirects;
- a failed request followed by a healthy one on the same booted application;
- many sequential requests on one boot, and two interleaved requests with
  Fibers on the same boot;
- contact validation, transactional storage, real worker execution, retry after
  a delivery failure, optional SMS and CRM notification, and deduplication;
- the kaly-forms definition, re-rendered values and errors, mapping versus
  validation statuses, CSRF rejection, escaping and request isolation;
- the JSON API, its 400/415/422/202 policy, router priority over body policy,
  OpenAPI response and request conformance, and the static no-JS docs;
- the schema and the seed.

The suite is defined with `kaly-tests`: each `.test.php` file returns test
definitions, and `tests/resources.php` composes the environment. The `Witness`
test harness boots the real application once per case, resets the database, and
exposes the in-process `TestClient`, the real container and the recording
mailer. The `TestDatabase` resource is worker-scoped: the schema, migrations and
seed run once per kaly-tests worker. Response checks use the optional
`expectResponse()` surface from kaly-tests for exact status, header and body
assertions.

`tests/Docs/ContactWeb.test.php` pilots the optional semantic `WebClient`: it
follows a rendered link, extracts the contact form instead of duplicating its
action or CSRF token, checks field-specific accessibility and input semantics,
submits browser-shaped values and proves the database, task and mailer effects.
Browser-constraint-violating submissions stay in the explicit HTTP tests; the
semantic suite uses a browser-valid phone value that only server validation can
reject. This level sits between the lower-level `TestClient` contracts and a
real browser; it does not execute JavaScript or compute layout.

Current totals: **86 tests, 402 assertions**. The API suite alone is 32 tests
and 114 assertions. It uses `check()` and `toHaveJsonSubset()` from kaly-tests,
`TestClient::createRequest()`/`send()` to validate the initial request, and
a worker-scoped `ApiContract` resource so the contract is compiled once per
worker.

**Database reset strategy.** One migration run per worker, then a
truncate-and-seed before every test. Transaction rollback is deliberately not
used: an HTTP request commits, the worker opens another connection, and a
mailer or any external effect is outside the transaction. A rollback would
only pretend to reset those.

Route tables compile on first use, per module. The demo app reaches every table
it declares, but it does not claim that a table nobody reaches was validated:
`tests/Application/TableCompilation.test.php` proves the detection itself on
invalid declarations.

The test database is `kaly_demo_app_test`. `tests/bootstrap.php` sets the
environment explicitly (including `IGNORE_DOT_ENV=1`), so `.env.local` cannot
change a test result. Docker's init script also creates the database on first
start.

**Targeted mutation proof.** `--mutate` is a local, opt-in proof tool rather
than a CI score. It challenged the CRM status boundary in
`src/Notifications/HttpCrmNotifier.php`; the surviving `>` and `<=` mutations
showed that the exact 200/300 boundaries were missing. Adding those cases made
all seven generated mutations detectable under `--require-detected`. The
status policy is now a named dataset covering those boundaries plus the
retryable 408, 425 and 429 statuses. A proof of the retryable branch kills its
operator mutations but leaves `in_array(..., true) -> false` undetected: all
compared statuses are integers, so strict and loose comparison are equivalent
in that input domain. Strict proof output therefore needs domain analysis, not
automatic scorekeeping. Run mutation mode only with exclusive access to the
working tree because the tool briefly edits and restores the target file.

**Selection.** `tests/selection.php` declares the module root and the
dependencies between modules:

```bash
composer test:changed        # select from the working tree
composer test:plan           # print the selection without running
```

`moduleRoot('modules')` and `module('Api', 'Docs', 'Pages')` /
`module('Docs', 'Pages')` replace the per-directory maps. A change in `Pages`
selects the CMS tests and its consumers, `Docs` and `Api`; a change in `Api`,
including `openapi.yaml`, selects `tests/Api`. Changes under `src/`,
`templates/` or `migrations/` intentionally force a full run: those paths cross
module boundaries.

`kaly-tests` 0.12 selects tests and also provides the experimental opt-in
`--incremental` file-level validation reuse workflow. This suite does not use
that mode as release evidence: its cases exercise mutable PostgreSQL, task,
mailer and worker effects, while incremental reuse remains local development
provenance rather than production-proven validation. Full fresh validation
stays authoritative here.

`TestDatabase` now derives one disposable database per worker from
`RunContext::$id` and `WorkerContext::$id`, migrates and seeds it once, and
drops it when the worker resource is released. The whole non-Buggregator suite
runs with `--workers=2`: **86 passed, 402 assertions**, no residual
`kaly_demo_app_test_r*` database. Worker scope supplies the contexts; the
application owns the external state. See [`docs/api.md`](docs/api.md).

**Static analysis.** `composer analyse` is the fast native Mago loop, while
`composer analyse:architecture` also enforces the two application-owned
kaly-mago contracts: the contact write primitive restricted to its transactional
use case, and the recording test doubles restricted to test sources.
`composer guard` checks the module perimeter and controller structure, and
`composer lint:kaly` runs the opt-in kaly-mago rules including the template
escaping policy. The adopted options, rejected options and mutation proofs are
documented in [`docs/static-analysis.md`](docs/static-analysis.md). The full
checks run in `composer test`; `composer test:quick` keeps the non-architectural
loop explicit.

**Template docblocks.** Mago scans `.phtml` templates as well as `.php` files.
Each template carries a kaly-tpl managed header marked `@kaly-template`, with
precise `@var` lines for `$v` and its render data. The marker lets
`TemplateDocblocker::syncManaged()` refresh that block in development while
keeping the written array shapes and callable signatures.

## Observability

The demo app doubles as a reference application for a realistic development
stack. `compose.dev.yaml` starts Buggregator next to PostgreSQL, the
application and the worker. A one-shot `migrate` service runs the migrations,
and both the application and the worker wait for it to complete successfully:

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d
```

On a fresh database, seed the CMS pages once:

```bash
docker compose -f compose.yaml -f compose.dev.yaml run --rm app php bin/db-reset.php --force
```

The contact form is the vertical scenario: HTTP trace, structured logs,
transactional persistence, a `kaly-tasks` job, a CRM webhook through the mock
server, an email through the SMTP catcher and an optional SMS through the
gateway. The same correlation id is carried across all of them. The full
protocol map, the correlation rules, the Excimer/Trap profiling setup and the
test strategy are documented in [`docs/buggregator.md`](docs/buggregator.md).

Observability is opt-in: without the `SENTRY_DSN`, `MONOLOG_SOCKET_URL`,
`PROFILER_ENDPOINT`, `SMS_ENDPOINT` and `CRM_ENDPOINT` values, the application
uses a `NullLogger`, a no-op tracer, no profiler and in-memory/no-op channels.
`composer test` is hermetic; `composer test:buggregator` is the opt-in suite
that proves the real delivery.

## Migrations

The schema is a real Doctrine migration in `migrations/`. The queue DDL is
taken from `PostgresTaskStore::schema()`, so the migration cannot drift from
the engine's own definition. `bin/migrate.php` runs the Doctrine Migrations API
without a console bundle.

## FrankenPHP

The image boots PHP 8.4, installs `pdo_pgsql` and runs the application with two
FrankenPHP workers:

```bash
docker compose --profile frankenphp up --build -d
docker compose --profile frankenphp exec app php bin/migrate.php
```

On a fresh database, seed the pages once with
`docker compose --profile frankenphp exec app php bin/db-reset.php --force`.

The Caddyfile is `Caddyfile`; `public/worker.php` boots the application once and
serves every request from the same instance. `public/index.php` is the classic
entry point for PHP-FPM and the built-in server. The Dockerfile copies the
Caddyfile to `/etc/frankenphp/Caddyfile` and the runtime starts two workers.

Run migrations as a release step, before switching traffic. The web process
and the task worker deploy together with the same `vendor/` tree; restart the
worker after a deployment (its process is crash-only by design).

## CI

`.github/workflows/ci.yml` has three jobs:

- **stable** installs the published `lekoala/kaly` matching `composer.json`;
- **candidate** checks out `lekoala/kaly` at `master` (or a `workflow_dispatch`
  ref), installs it as `dev-master`, then verifies the commit Composer
  recorded in `composer.lock` (`source.reference`) against the checkout's SHA
  with `bin/verify-installed-kaly.php`;
- **buggregator** runs the opt-in integration suite against a pinned
  Buggregator container, with `ext-excimer` installed for the profiling path.

The stable and candidate jobs run `composer test`: Mago analysis, the Guard
perimeter, then the hermetic kaly-tests suite. The Buggregator job runs
`composer test:buggregator` only.

The verification is the point: `composer show` can display a version while a
path/dist cache serves another tree. `source.reference` is what will be built.

## Not included

No CRUD, no admin panel, no Kaly console, no project generator. Those would
turn the reference application into a feature tour and hide the friction it
exists to expose.
