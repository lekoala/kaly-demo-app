# Static analysis policy

The demo uses Mago 1.66.3 and kaly-mago 0.4 as executable architecture documentation. The goal is not maximum strictness: each enabled check must catch a plausible application regression without making normal application code noisy.

## Fast project checks

`composer test:quick` runs the fast loop: native Mago analysis without architectural contracts, Guard and the Kaly lint policies. `composer test` is the full gate:

1. `composer analyse:architecture` — native analysis plus the kaly-mago architectural contracts;
2. `composer guard` — native perimeter and structural architecture rules;
3. `composer lint:kaly` — project-specific Kaly lint policies;
4. `composer test:suite` — the behavioral suite.

`composer analyse` remains the tightest feedback loop. Architectural analysis is explicitly opt-in through `mago-architecture.toml`, which extends the base configuration and starts the same worker with `--architecture`; it therefore has no overhead in the quick loop, and when enabled all declared contracts are enforced. The behavioral suite remains necessary because static analysis does not prove rollback, retry timing, rendering or contract behavior.

## Native analyzer options

Enabled in `mago.toml`:

| Option | Reason |
| --- | --- |
| `check-missing-override` | Interface and parent-contract drift is caught at the implementing method. The initial adoption added mechanical `#[\Override]` attributes; ongoing noise is low. |
| `check-name-casing` | No application violations; protects autocomplete and searchability. |
| `check-use-statements` | No application violations; keeps imports consistent. |
| `check-property-initialization` | No application violations; catches partially initialized services. |
| `check-missing-type-hints` | Only four class constants needed explicit types. |
| `find-overly-wide-return-types` | No application violations; keeps public API types honest. |
| `strict-list-index-checks` | No application violations; useful for list-shaped test data. |
| `check-throw-type-covariance` | Implementations must not broaden the exception contract of the interface they implement. |

`minimum-fail-level` is `warning`, so a new warning fails `composer analyse`. The nine pre-existing `mixed-assignment` warnings at JSON/container decoding boundaries are recorded in `.mago/analyzer-baseline.toml`. The baseline is not a general suppression mechanism: remove entries when the boundary becomes typed, and regenerate it only with an explicit review.

## Rejected options

| Option | Result of the trial |
| --- | --- |
| `strict-array-index-existence` | Too much null/index noise in ordinary repository, configuration and test code. It needs a separate type-modeling effort before adoption. |
| `check-throws` | More than one hundred diagnostics because vendor/framework throw facts are incomplete. The demo keeps covariance enforcement without claiming complete exception inference. |
| `find-overly-wide-throw-types` | Conflicts with migration implementations: DBAL can throw through vendor calls that Mago does not model precisely enough here. |

These are deliberate rejections, not missing configuration.

## Native contracts in the application

### CRM result usage

`CrmNotifier::notify()` is annotated `@must-use`: ignoring the CRM outcome means the acknowledgement can be sent even when the CRM asked for a retry or reported a permanent rejection.

`SendContactAcknowledgement` handles the result with an exhaustive enum `match` and no `default` arm. Adding a case to `CrmResult` is therefore a compile-time static-analysis failure until the task makes an explicit decision.

### SMS exception contract

`SmsSender::send()` documents `@throws SmsDeliveryException`. `HttpSmsSender` keeps that contract; implementations that cannot fail, such as `NullSmsSender` and the recording test double, declare the narrower `@throws void`. This is the useful part of exception covariance without enabling complete `check-throws` inference.

### Transaction generics

`UnitOfWork::transactionally()` already demonstrates native generics: the operation's `T` is the transaction result. This is preferred over a helper-specific type system.

## Kaly architectural contracts

Two contracts protect existing application boundaries; they are not a catalogue of every kaly-mago feature.

`ContactMessageRepository::add()` is annotated `#[RestrictedTo(SubmitContactMessage::class)]`. The repository interface can still count messages for tests and diagnostics, but the write primitive belongs to the transactional use case. An API controller or another module cannot insert a contact message without the acknowledgement task participating in the same transaction.

`Witness`, `RecordingMailer` and `RecordingSmsSender` are annotated `#[TestOnly]`. They implement or expose real test seams, but production code must not depend on them. The test perimeter is file-based, not name-based: `tests/Support/` is the explicit `test-support` category and the rest of `tests/` is `test`; both categories are authorized in `ArchitecturePolicy::testSourceCategories`. `src/`, `modules/` and the other application roots are descriptive production categories and receive no test-only access.

The contracts compose independently: test code is not exempt from `RestrictedTo`, and a `TestOnly` class is not automatically an authorized caller merely because it carries the attribute.

## Guard

The existing perimeter rules remain the module boundary model:

- `Pages` depends only on itself and Kaly foundations;
- `Docs` may use Pages and shared application infrastructure;
- `Api` composes Pages and Docs;
- module `config.php` files are composition roots.

Guard structural mode is now enabled as a complement, not as a replacement for perimeter rules. HTTP and API controllers must stay final and may expose only their route-action methods. Adding a public helper/responsibility to a controller is an architecture decision requiring an explicit allowlist change.

## Template output policy

`kaly/tpl-escaped-output` is part of `composer lint:kaly`. Template output must either use a `HtmlView` escaping/trusted-html helper or another locally documented trusted HTML value. In the contact template, `Form::toHtml()` is renderer-owned HTML, so the template marks that trust explicitly with `$v->html($form->toHtml()->value())` instead of echoing a loosely typed value.

`composer lint:kaly` uses `--minimum-fail-level warning` because these six Kaly rules are project policies rather than optional style suggestions.

The `exit(1)` in `tests/Support/database-probe.php` remains allowed explicitly: that file is a subprocess boundary, and terminating the process is its error-reporting mechanism.

## Mutation proofs

Each row below was introduced temporarily, verified, then reverted. The commands are the commands a developer or CI runs; no custom test harness is required for the static checks.

| Temporary regression | Command | Observed detection |
| --- | --- | --- |
| Discard the result of `$crm->notify(...)` | `composer analyse` | `unused-method-call` |
| Add an unhandled case to `CrmResult` | `composer analyse` | `match-not-exhaustive` |
| Rename `$to` in `NullSmsSender::send()` | `composer analyse` | `incompatible-parameter-name`, failing because warnings are blocking |
| Remove `@throws void` from the non-throwing SMS implementation | `composer analyse` | `incompatible-throw-type` |
| Remove the explicit trusted-HTML wrapper in the contact template | `composer lint:kaly` | `kaly/tpl-escaped-output`, failing the lint command |
| Add an extra public method to a controller | `composer guard` | `only-public-methods` |
| Add a `Pages -> Docs` dependency | `composer guard` | `disallowed-parameter-type` |
| Write a contact message directly from the API instead of through `SubmitContactMessage` | `composer analyse:architecture` | `kaly/restricted-access` |
| Inject `RecordingMailer` into production notification code | `composer analyse:architecture` | `kaly/test-only-access` |
| Make task dispatch fail after inserting the contact message | `composer test:suite` | the existing `dispatch failure rolls back the message` test proves the transaction rollback |

All but the last proof are static. The last one is deliberately behavioral: neither Mago nor kaly-mago should claim to prove transactional rollback statically.
