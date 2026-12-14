# Static analysis policy

The demo uses Mago 1.66.3 and kaly-mago 0.4 as executable architecture documentation. The goal is not maximum strictness: each enabled check must catch a plausible application regression without making normal application code noisy.

## Fast project checks

`composer test` runs, in order:

1. `composer analyse` — native Mago analysis;
2. `composer guard` — native perimeter and structural architecture rules;
3. `composer lint:kaly` — project-specific Kaly lint policies;
4. `composer test:suite` — the behavioral suite.

The first three are fast enough for a normal pre-review loop. The behavioral suite remains necessary because static analysis does not prove rollback, retry timing, rendering or contract behavior.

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
| Make task dispatch fail after inserting the contact message | `composer test:suite` | the existing `dispatch failure rolls back the message` test proves the transaction rollback |

The first seven proofs are static. The last one is deliberately behavioral: neither Mago nor kaly-mago should claim to prove transactional rollback statically.
