# JSON API

The application exposes a machine surface next to the HTML interface. It is a
module (`modules/Api`), not a domain: an API composes existing use cases and owns
the HTTP contract, versioning, media types and error format.

## Surface

| Method | Path | Success | Errors |
| --- | --- | --- | --- |
| `GET` | `/api/v1/pages/{slug}` | `200` JSON | `404`, `405` |
| `POST` | `/api/v1/contact` | `202` JSON | `400`, `415`, `422`, `405` |
| `GET` | `/api/openapi.yaml` | `200` YAML | `404`, `405` |
| `GET` | `/api/docs` | `200` HTML | `404`, `405` |

Versioning is a route group inside one module:

```php
$routes->group('/v1', static function (Routes $routes): void {
    $routes->get('/pages/{slug}', [PageController::class, 'show']);
    $routes->post('/contact', [ContactController::class, 'submit']);
});
```

A future `/v2` can expose another representation without copying the domain. If a
version ever needs a different composition, a separate module mounting its own
segment remains possible.

## One use case, two interfaces

`Api\V1\ContactController` reuses the exact HTML workflow:

```php
public function submit(ContactInput $input): JsonResult
{
    $id = ($this->submit)($input);

    return JsonResult::of(['id' => $id, 'status' => 'accepted'], 202);
}
```

- `ContactInput` stays in `Docs\Contact`; it is the authoritative mapping and
  validation schema.
- `SubmitContactMessage`, the transaction, the task and the worker are untouched.
- The HTML form uses explicit `mapResult()` to re-render values and errors; the
  API uses the dispatcher's automatic mapping, because a failure becomes a
  Problem Details document rather than a form.
- `Api\V1\PageController` reads `Pages\PageRepository`; the API does not resolve
  URLs or own CMS rules.

The second interface is the objective trigger to reconsider moving `Contact` out
of `Docs`. The move is deliberately deferred: the dependency is explicit and
allowed in the Mago Guard perimeter, and there is no second owner yet.

## Request pipeline

```text
incoming      ApiErrorPolicy        /api requests always get JSON errors
routing       404 / 405             route existence and method win first
routed        ApiRequestPolicy      v1 writes: JSON only, no query string
routed        JsonBodyParser        decode JSON into the PSR-7 parsed body
action        InputMapper           400 mapping / 422 validation
controller    use case              array or JsonResult
error         ExceptionHandler      application/problem+json
```

### Why the policy and the parser are split

`ApiErrorPolicy` runs before routing and only rewrites the `Accept` header, then
delegates. `JsonBodyParser` and `ApiRequestPolicy` run after routing, where the
route exists and its method is known.

This ordering is not cosmetic:

- A `POST` on a GET-only route is a **405**, not a 415 because its body is not
  JSON.
- An unknown `/api` URL is a **404**, not a complaint about its representation.
- Kaly's middleware runner rebinds the request on the `HttpContext` when the
  middleware delegates. A middleware that mutates the request and then throws
  before delegating leaves the context on the previous request. Keeping the
  header-only policy and the throwing parser in separate bands avoids that trap.

`ApiErrorPolicy` makes every `/api` error a Problem Details document, even when
the client sends no `Accept` header or a bare `*/*`. That is an API policy, not a
framework default: Kaly follows content negotiation, and a browser surface
should keep that behaviour.

### Write policy

`ApiRequestPolicy` applies to `POST`, `PUT` and `PATCH` under `/api/v1`:

- the `Content-Type` must be `application/json` or `application/*+json`, else
  **415**;
- the query string must be empty, else **400**. Kaly's `InputMapper` merges query
  and body by design, which is useful for HTML forms; an API write should not
  accept half of its contract through the URL.

`JsonBodyParser` is configured with `allowArrays: false`, because every v1 write
body is an object. `{}` is an empty object and reaches `InputMapper` (400 missing
fields); `[]` is refused as a structure error. `null`, strings, numbers and
booleans are refused. Malformed JSON and an empty body are 400.

### Mapping, validation and coercion

| Situation | Status |
| --- | --- |
| route segment does not fit its type | 404 (no route) |
| JSON cannot build the DTO (missing required field, wrong structure) | 400 |
| DTO built, business rules refuse it | 422 |
| accepted | 202 |

`InputMapper` coerces JSON scalars to the declared PHP type. A numeric `name`
becomes the string `"123"`; this is part of Kaly's mapping contract and is
documented in the OpenAPI schema description and covered by a test. The contract
describes the intended shape; the mapper remains the authority on
representability.

## OpenAPI

`modules/Api/openapi.yaml` is the source of truth, written and versioned by hand.
It is served at `/api/openapi.yaml` with `application/yaml`. No generator is
introduced: a generated document would still need contract tests to prove that
the implementation matches it.

The document is OpenAPI **3.1**. The validator is
`league/openapi-psr7-validator` 0.24, a development dependency:

- its README advertises 3.0, but it builds on `devizzent/cebe-php-openapi`,
  which supports 3.1; the real contract (type unions, `date-time`, Problem
  Details, nullable `field`) validates correctly;
- `duyler/openapi` 0.11 was evaluated as a more modern alternative (3.1/3.2,
  full JSON Schema 2020-12). It also validates this contract, but it is a young
  0.11 package with a different builder API. League's diagnostics and maturity
  won for this change. The comparison is recorded here rather than hidden.

If the 3.1 features were ever only partially interpreted, the fallback is a
3.0.3 contract that is actually tested, not a 3.1 document that merely parses.

### What the tests validate

- **Responses**: every documented success and client error is validated against
  the contract (`ApiContract::assertResponse()`).
- **Requests**: a routed recorder captures the real PSR-7 request; the valid
  page, contact, contract and docs requests are validated with the same document
  (`ApiContract::assertRequest()`). `TestClient` returns the response only, so
  the recorder is the test-side seam.
- **Negative controls**: a valid page response is mutated one property at a
  time. An integer `slug`, an invalid `updatedAt` and a missing required
  `title` each fail; a Problem Details with `field: null` passes and
  `field: 42` fails. A contact request with `phone: null` passes request-side
  validation. This proves the validator is checking types, formats, `required`
  and the 3.1 nullable union, not merely rejecting a broken document.
- **Served bytes**: `/api/openapi.yaml` must be identical to the repository
  file.
- **Documentation coverage**: every `path` in the contract must appear on
  `/api/docs`.
- **Router behaviour**: 404 and 405 are tested separately, not declared as
  normal responses of the GET/POST operations.

## Documentation without JavaScript

`/api/docs` is a static kaly-tpl page: endpoint table, contact example, Problem
Details example, contract link and scope limits. It contains no `<script>` tag
and a test enforces that. The HTML application remains fully server-first.

The page duplicates the path list. The coverage test catches a missing path; a
future improvement is to generate the table from the YAML at development time,
but that would add a third representation only once the contract grows.

## Scope and security

The contact endpoint is intentionally public, unauthenticated and not rate
limited. It exists to demonstrate the workflow and the contract; it must not be
exposed as is with real delivery services or a production CRM. Authentication,
CORS and rate limiting belong to a deployment-specific composition.

v1 exposes single-segment CMS pages only (`about`). Nested paths such as
`field-notes/hello` stay on the HTML site: a multi-segment wildcard does not map
cleanly to an OpenAPI path parameter, and a dedicated tree representation would
be a different API.

## kaly-tests: what was exercised

The API suite is `tests/Api`:

```text
31 tests, 108 assertions
```

It exercises:

- named datasets (`withNamed`) for the contract matrix;
- `expectResponse()` for status and exact media type;
- typed JSON decoding through a small helper, because `toHaveJson()` is a strict
  whole-document comparison and `toHaveKey()` is top-level only;
- `check()` (kaly-tests 0.5.1) for the external OpenAPI validator;
- a worker-scoped `ApiContract` resource: the validator is compiled once per
  worker, not once per case;
- `--json` and `--junit` reports;
- parallel execution with one PostgreSQL database per worker.

### External assertions

`check()` is the integration point added to kaly-tests for this experiment:

```php
check('the response matches the OpenAPI contract', static function () use ($contract, $address, $method, $response): void {
    $contract->assertResponse($address, $method, $response);
});
```

`ApiContract` wraps the validator's `ValidationFailed` in `CheckFailure`. Any
other throwable stays an execution error. A passing external check counts as an
assertion, so the case is not risky. A failure points at the test line, not at
the adapter, and the description prefixes the message.

### Worker resource

`ApiContract` is registered with `Scope::Worker`:

```php
->factory(ApiContract::class, static fn (): ApiContract => ApiContract::create(), scope: Scope::Worker)
```

The JSON report shows one acquisition per worker while `Witness` is rebuilt
for every scenario: the validator is immutable and safely shared inside a
worker.

### Report excerpt

```text
Tests: 31, passed: 31, failed: 0, errors: 0, skipped: 0, risky: 0, assertions: 108
```

`--json` reports `kind: "run"`, `scope.inventoryRestricted: true` (because
`--tests=tests/Api` was used) and per-resource acquisition counts. `--junit`
groups cases by logical file, not by worker.

### Parallel workers and PostgreSQL

The first probe exposed the gap: with one shared test database, two workers both
called `TestDatabase::prepare()`, both saw a missing database, and one lost the
`CREATE DATABASE` race.

`TestDatabase` now derives its name from both execution contexts:

```text
kaly_demo_app_test_r<runId>_w<workerId>
```

- `RunContext::$id` separates two concurrent runs;
- `WorkerContext::$id` separates two workers of one run;
- the database is created, migrated and seeded once per worker;
- the resource release drops it with `DROP DATABASE ... WITH (FORCE)`;
- a failed preparation drops the partial database before rethrowing;
- `Witness` and `BuggregatorProbe` inject the worker URL through
  `DatabaseConfig` instead of mutating the process environment.

The result on the whole non-Buggregator suite:

```text
Worker #1: 31 cases
Worker #2: 38 cases
Tests: 69, passed: 69, failed: 0, errors: 0, skipped: 0, risky: 0, assertions: 311
```

No `kaly_demo_app_test_r*` database remains after the run. The recipe lives in
the test composition, not in kaly-tests: the engine supplies the contexts, the
application owns the external state.

## Frictions

### Confirmed gaps, now addressed in the libraries

- **Kaly 0.16.1**: `Kaly\Http\Middleware\JsonBodyParser` parses JSON request
  bodies for typed `RequestInput` actions on any runtime. Before it, the
  framework documented JSON APIs and `RequestInput` but no SAPI filled the parsed
  body for JSON. The middleware is opt-in and routed, so 404/405 keep priority.
  The patch keeps a non-seekable body readable through an injected PSR-17 stream
  factory and refuses before consuming it when no factory is configured.
- **kaly-tests 0.5.1**: `check()` integrates third-party assertions without
  exposing `Assertions::increment()`. The external validator no longer needs a
  placeholder assertion to avoid a risky case, and a broken validator stays an
  execution error.

### Application responsibilities

These are normal composition decisions, not framework defects:

- per-path error format (`ApiErrorPolicy`);
- accepted media types and the 415 exception;
- rejecting the query string for API writes;
- static documentation;
- the choice to keep `Contact` in `Docs` until a real second owner exists.

### Deliberately absent

- **OpenAPI generation**: the contract is explicit; response validation is the
  guarantee.
- **Native 415/406 exceptions**: the application can raise an `HttpException`;
  a framework-wide taxonomy is not justified yet.
- **Partial JSON assertions / JSONPath**: `toHaveJson()` is strict and complete.
  A tiny typed decoder covers this suite; JSONPath is not needed.
- **Soft assertions**: the first failure still stops a case.
- **HTTP client in kaly-tests**: `expectResponse()` stays PSR-7; `TestClient`
  belongs to Kaly.
- **`beforeAll` / `afterAll`**: worker resources cover the need.
- **Coverage**: a separate concern.
- **Parallel PostgreSQL isolation**: engine gives contexts, the application must
  use them.
- **Generated docs from the contract**: a coverage test is enough for four
  paths.

## Selection

`tests/selection.php` now declares modules and dependencies instead of one map
per directory:

```php
->moduleRoot('modules')
->module('Api', 'Docs', 'Pages')
->module('Docs', 'Pages')
```

Consequences:

- a change in `modules/Api` (including `openapi.yaml`) selects `tests/Api`;
- a change in `modules/Docs` selects `tests/Docs` and its consumer `tests/Api`;
- a change in `modules/Pages` selects `tests/Pages`, `tests/Docs` and
  `tests/Api`.

This is conservative but accurate: the selection model knows who consumes whom.
`invalidateOn('src')` still forces a full run for shared infrastructure, so the
former `src/Notifications` maps were redundant and removed.

Observed plans on the committed tree:

| Change | Selected |
| --- | --- |
| `modules/Api/openapi.yaml` | 3 files in `tests/Api` |
| `modules/Docs/src/Contact/ContactInput.php` | 3 `tests/Api` + 3 `tests/Docs` |
| `modules/Pages/src/Page.php` | 3 `tests/Api` + 3 `tests/Docs` + `tests/Pages/Routing.test.php` |

Module dependencies are whole-module: a `Docs` change selects every `tests/Api`
file, including `Pages.test.php`, which does not consume `Docs`. It is
conservative and cheap here (31 API cases); per-file maps would be more precise
but would have to be maintained by hand.

`--filter='contact validation error'` selects a single contract case; `--plan`
prints the same inventory without acquiring resources.

## Verification

- `composer test`: 69 tests, 311 assertions (Mago analysis, Guard, Kaly lint and
  the full kaly-tests suite).
- `composer test:buggregator`: 2 tests, 88 assertions.
- Docker `dev`: `/api/v1/pages/about` 200 JSON, unknown page 404 problem+json
  without `Accept`, `POST` on a GET route 405 + `Allow`, contact 202, form body
  415, query string 400, `/api/docs` without `<script>`, `/api/openapi.yaml`
  3.1.
- Docker `prod`: same statuses with `APP_DEBUG=false` and no debug trace; the
  image contains `modules/Api/openapi.yaml`, Kaly 0.16.1 and
  `JsonBodyParser`, and excludes `league/openapi-psr7-validator`, `tests/` and
  `private/`.
- CI: Stable Kaly, Candidate Kaly and Buggregator integration are green.

## Updating the contract

1. Change the controller and `openapi.yaml` in the same commit.
2. Add or adjust the response/request case in `tests/Api/Contract.test.php`.
3. Update `/api/docs`; the coverage test fails if a path is missing.
4. Run `composer test` (contract validation is part of it).
5. If a client already depends on v1, add v2 rather than changing a published
   representation.
