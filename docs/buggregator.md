# Buggregator: a full-stack development scenario

Buggregator is the development companion of this demo app. The application
itself only speaks standard protocols; Buggregator is never a production
dependency and no Kaly package knows about it.

## Run it

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d
```

The overlay declares a one-shot `migrate` service. The application and the
worker both wait for `service_completed_successfully`, so the worker never
starts on an outdated schema. Running `up` again re-applies the idempotent
migrations before the long-running services are recreated.

On a fresh database, seed the CMS pages once with
`docker compose -f compose.yaml -f compose.dev.yaml run --rm app php bin/db-reset.php --force`.

The Buggregator UI is on <http://127.0.0.1:18000>. The host ports are mapped to
avoid the defaults:

| Signal | Host port | Container port |
| --- | --- | --- |
| UI, Sentry, SMS, mock, profiler | 18000 | 8000 |
| SMTP mail catcher | 11025 | 1025 |
| Monolog socket | 19913 | 9913 |
| HTTP proxy | 18080 | 8080 |
| VarDumper | 19912 | 9912 |

`buggregator.yaml` declares the `kaly-demo-app` project and the CRM mock
scenarios. The application containers receive the matching environment from
`compose.dev.yaml`.

`APP_DEBUG=true` enables the debug dumpers: Symfony VarDumper provides
`dump()`/`dd()` when the development dependencies are installed, and Kaly's
`d()`/`dd()` helpers load when VarDumper is absent. In both cases VarDumper
sends the output to `VAR_DUMPER_SERVER` instead of the response.

## The vertical scenario

The contact form is the scenario, not a set of artificial pages:

1. `POST /docs/contact` validates the input, stores the message and queues a
   `kaly-tasks` acknowledgement in the same transaction.
2. The worker runs the acknowledgement task.
3. The task notifies the CRM mock, sends the confirmation email through SMTP
   and, when a phone number was given, sends an SMS through the Buggregator
   gateway.
4. Buggregator displays the trace, logs, email, SMS, HTTP dump and profile.

The task is the only place that knows the delivery order. The CRM is called
first so a temporary CRM failure does not send mail or SMS twice. A retryable
CRM result becomes `RetryLater`; a definitive rejection becomes
`PermanentFailure`.

## Correlation

| Identifier | Owner | Purpose |
| --- | --- | --- |
| `request_id` | Kaly `HttpContext::requestId()` | one HTTP cycle |
| `trace_id` | Sentry | one distributed trace |
| `correlation_id` | application (the contact message id) | one business operation across HTTP, queue and providers |

The HTTP transaction is started by a Kaly incoming middleware. The task carries
the `correlation_id` and the `sentry-trace`/`baggage` values as scalar task
data, so the worker can continue the same trace without changing `kaly-tasks`.
Logs carry `extra.trace_id`, emails carry `X-Trace-Id`, and outgoing HTTP
requests carry `sentry-trace`.

Buggregator links what it can; a profile is associated through its tags, not
through a hidden global context. A profile carries the HTTP `request_id` and
the active `trace_id`; the correlation id itself stays in the task, logs, mail,
SMS and CRM payloads.

## Profiling

`buggregator/trap` is a development dependency. The application's `Profiler`
port has two implementations:

- `NoopProfiler` when `PROFILER_ENDPOINT` is empty;
- `TrapProfiler` when it is set.

`TrapProfiler` uses Excimer and converts the samples to the XHProf payload that
Buggregator's profiler module renders:

```php
trap()::profile(new Excimer(period: 0.001, clock: Clock::Wall))
    ->name('POST /docs/contact')
    ->tags([
        'environment' => $environment,
        'request_id' => $requestId,
        'trace_id' => $traceId,
    ])
    ->sample($sampleRate)
    ->toServer($endpoint, Format::XHProf)
    ->run($callback);
```

`PROFILER_CLOCK=wall` is the default because the scenario is about I/O and
external calls. `cpu` is available for compute-heavy work. Excimer is a
sampling profiler: the converted XHProf `ct` values are sample counts, not
exact function-call counts.

If `PROFILER_ENDPOINT` is set but Trap or `ext-excimer` is missing, the boot
fails with an explicit configuration error. Ordinary development without
profiling needs neither.

## Mock and proxy

- The **mock server** simulates a third party deterministically:
  `CRM_ENDPOINT=http://buggregator:8000/mock/crm/events`.
- The **HTTP proxy** relays to a real service and captures both sides:
  `HTTP_CLIENT_PROXY=http://buggregator:8080`. `HTTP_CLIENT_INSECURE=true` is
  accepted only while `APP_DEBUG=true`; the boot fails outside development. It
  is never a global TLS setting.

The committed mock rules cover `202`, transient `503`, definitive `400` and a
slow response. The normal application uses the `202` rule.

## Tests

`composer test` stays hermetic: the mailer, SMS sender, CRM notifier and tracer
are replaced with recording or no-op implementations, and the Buggregator
resource is excluded with `--without=buggregator`.

```bash
composer test:buggregator
```

The opt-in suite uses the `buggregator` resource tag. It expects
`BUGGREGATOR_URL`, `BUGGREGATOR_SMTP` and `BUGGREGATOR_MONOLOG` to point at a
running server. The contact test submits two successive contacts on the same
server, runs a real worker cycle for each, then polls the API with a bounded
timeout.

Each event is correlated on its own: the SMTP, SMS, Monolog and HTTP dump must
carry that run's message id, and the trace is selected by the same id in its
span attributes. The profile is selected by the trace id in its tags. The
second run must not satisfy the first assertion: the test asserts that neither
set contains the other id or email, and that the two traces differ. Sentry
exceptions are tagged with a per-run `e2e_run_id`, so a previous exception
cannot satisfy the assertion. CI runs the whole suite twice against the same
Buggregator server. It fails if an event is missing; the ordinary suite never
needs a server.

## Boundaries this exercises

- Kaly owns the HTTP cycle, DI, routing, hooks and `HttpContext`.
- Kaly has no HTTP client, no log transport, no telemetry SDK, no SMS and no
  mail policy. The application owns all of them.
- `Pages` and `Docs` may not import Sentry, Monolog, Buggregator or Symfony
  HttpClient; Mago Guard enforces the perimeter. They depend on application
  ports (`Tracer`, `SmsSender`, `CrmNotifier`) instead.
- A boot failure happens before `onError()` and is not reported by the request
  telemetry. Watch the SAPI or supervisor logs for that class of failure.
- A worker task is a separate process: cross-process trace propagation is
  explicit in the task data, not magic.
