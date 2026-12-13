# Forms and presentation

The contact page is the reference composition for the two presentation layers
of the ecosystem: Kaly owns the request, `kaly-forms` owns the HTML, and Actual
CSS owns the visual policy. None of them leaks into another.

## The split

| Concern | Owner |
| --- | --- |
| Query/body mapping into `ContactInput` | Kaly `InputMapper` |
| Authoritative validation and `Violation` | Kaly `ContactInput::validate()` |
| CSRF token and enforcement | Kaly `Csrf` / `CsrfMiddleware` |
| Form definition, fields and HTML structure | `kaly-forms` `ContactForm` |
| Submitted values and display errors | `kaly-forms` `FormState` |
| Visual classes and light/dark colours | Actual CSS, through `ActualTheme` |
| Persistence and queueing | `SubmitContactMessage` and `kaly-tasks` |

`SubmitContactMessage`, `ContactInput`, the message model, the repository and
the acknowledgement task are unchanged. The form is a presentation object on
top of the same use case.

## Composition

`ContactForm` is a pure definition: it names fields, labels and native hints,
and never names a CSS class. The renderer and its profile are injected at the
composition root (`bootstrap.php`):

```php
$di->instance(FormFactory::class, new FormFactory(
    profile: new RenderProfile(new ActualTheme(), NodeRendererRegistry::defaults()),
));
$di->instance(Fields::class, new Fields());
```

The controller uses the explicit mapping path so it can rebuild the same form
with values and errors:

```php
$result = $this->inputs->mapResult($this->request, ContactInput::class);

if (!$result->isValid()) {
    $state = FormState::from(
        values: [...$result->values(), '_csrf' => $token],
        errors: $this->formErrors->fromValidation($result->validation(), $this->ctx()->locale()),
    );

    return View::of('@docs/contact', [
        'form' => $this->form->create($this->action(), $token, $state),
    ], status: $result->status() ?? 422);
}

$this->submit->__invoke($result->require());
$this->redirectToRoute('docs:contact.sent');
```

The template is only:

```php
<?= $form ?>
```

kaly-tpl and plain PHP do not auto-escape, and `Form` renders already escaped
components, so no bridge is needed.

## Status contract

| Situation | Status | Result |
| --- | --- | --- |
| Initial GET | 200 | Empty form and a fresh CSRF token |
| Value cannot be represented by `ContactInput` | 400 | Form with mapping errors |
| Value refused by Kaly validation | 422 | Form with values and field errors |
| Valid submission | 303 | Redirect to `/docs/contact/sent` |
| Missing or wrong CSRF token | 403 | Rejected before mapping |

An invalid submission writes no contact row and queues no task. A valid one
keeps the existing transaction: message and acknowledgement task commit or roll
back together.

## Validation is not duplicated

`ContactInput` remains the only server authority. The form does not run
`StructuralValidator`; it only projects browser hints (`required`,
`minlength`, `maxlength`, `type="email"`) from the same field metadata.

The constraints are deliberately written twice:

- `ContactInput`: `length('name', ..., max: 120)`, `length('message', ..., min: 10, max: 5000)`;
- `ContactForm`: `maxLength: 120`, `minLength: 10`, `maxLength: 5000`.

The first is the guarantee, the second is the interaction. Reflection-based form
generation would remove the duplication but would also couple presentation to
the request schema; the demo keeps them explicit. A browser hint is never a
server rule.

## Error conversion

`src/Forms/FormErrors.php` is the only adapter between the two types. It maps
Kaly's `Violation` to `Kaly\Forms\FormError` and delegates message resolution to
Kaly's `ViolationMessageResolver`, so message ids, domains, parameters and the
fallback rule stay in the framework:

```php
$messages = new ViolationMessageResolver(new LocalizedTranslator($translator, $locale));

return array_map(
    static fn(Violation $violation): FormError => new FormError(
        message: $messages->resolve($violation),
        field: $violation->field,
        code: $violation->code,
    ),
    $result->violations(),
);
```

The adapter is 43 lines including its documentation. It is generic enough to
copy, but it is not a package: an application that adds i18n or a second form
keeps control of the locale and of the display policy. If a second Kaly
application needs exactly the same conversion, a framework-level optional
helper would be justified; one use is not enough evidence.

## CSRF

CSRF is enabled for the Docs module:

```php
$module->middleware(CsrfMiddleware::class);
```

`ContactForm` adds a hidden `_csrf` field, and the controller always writes the
current token into `FormState` (never the submitted one). The form therefore
works after a 422 without spending the session secret. The test client keeps the
session cookie, like a browser, so the flow can be exercised end to end.

The theme deliberately gives no control class to `HiddenField`: a generic
control decoration must not style an input that is not visible.

## Actual CSS profile

Actual CSS 0.22.0 is vendored as a local, versioned asset:

```
public/assets/vendor/actual-css/0.22.0/actual.full.min.css
public/assets/vendor/actual-css/0.22.0/LICENSE
```

`public/assets/app.css` adds only page policy (readable measure, header/footer
and contact form width). The layout uses `app-shell`, `center`, `navbar`,
`nav-link`, `prose` and `alert success`. No JavaScript bundle is loaded: the
base form, native validation, navigation and light/dark colours all work
without JavaScript.

`src/Forms/ActualTheme.php` maps `kaly-forms` render roles to documented Actual
CSS classes. `ContactForm` never changes when the profile changes:

| `RenderPart` | Actual CSS |
| --- | --- |
| `Form` | `stack` |
| `Field` | `field` (plus `danger` when invalid) |
| `Label` | `field-label` |
| `Control` | `input`, `textarea`, `select`, `check`, `radio`, `file` |
| `Help` | `field-help` |
| `Errors` (field) | `field-error` |
| `Errors` (global) | `alert danger` |
| `Actions` / `Action` | `cluster form-actions` / `btn primary` |
| `Fieldset` / `Legend` | `field-group` / `field-label` |
| Required marker | `<span class="required-mark" aria-hidden="true">*</span>` |

The theme declares the two extension points instead of guessing:

- `ThemeContext::controlKind()` returns the `ControlKind` the renderer actually
  emits (`Input`, `Textarea`, `Select`, `Checkbox`, `Radio`, `File`, `Hidden`,
  `Display` or `Custom`), so no `instanceof` over field classes is needed;
- `ActualTheme` implements `RequiredMarkerProvider`, which lets the renderer
  insert the Actual CSS marker after the escaped label or legend text.

The visible marker is decoration only: the native or deferred `required`
attribute remains the accessible indication. Hidden, display and custom
controls stay undecorated, and replacing a node renderer or substituting a
field type does not change the theme.

### Frictions resolved by kaly-forms 0.3.0

- **Required marker.** `RequiredMarkerProvider` now inserts a trusted marker
  inside labels and legends. The demo renders three markers for `name`,
  `email` and `message`; `phone` stays optional.
- **Control family.** `ThemeContext::controlKind()` replaces class-based
  detection, including for custom renderers and substituted fields.
- **Hidden controls.** `ControlKind::Hidden` distinguishes submission plumbing
  declaratively. `ActualTheme` opts out of styling it.

### Frictions remaining

- **Global versus field errors.** Both use `RenderPart::Errors`; `$node === null`
  is the only way to distinguish the summary from a field row. It works, but it
  is implicit.
- **Controller verbosity.** Explicit mapping plus state construction is about
  15 lines. That is the cost of re-rendering; the automatic input injection used
  by actions that redirect is shorter but cannot present a form.

The library changes stay in kaly-forms; the demo only consumes its published
`0.3` line. There is no demo-specific workaround left in the theme.

## Visual verification

The three states were checked in a real browser at 1280 px and 390 px widths,
with light and dark colour schemes:

- initial form: fields, help text, actions and navigation;
- invalid form: `aria-invalid`, red border and the error under the email field;
- success page: the `alert success` confirmation.

Actual CSS follows `prefers-color-scheme` through `light-dark()`; no theme
switch is added to the application.

## Upgrading Actual CSS

1. `npm pack actual-css@<version>` and verify the published tarball;
2. copy `dist/actual.full.min.css` and `LICENSE` under
   `public/assets/vendor/actual-css/<version>/`;
3. update the two file names in `templates/layout.phtml`;
4. re-run the visual checks and `composer test`.

## Tests

`tests/Docs/ContactForm.test.php` covers the rendering contract: fields and
attributes, required markers, escaped values, field-level errors, mapping errors
(400), validation errors (422), CSRF rejection and the 303 success path. It
also submits twice to prove that one request cannot leak `FormState` into the
next and that only the valid submission stores and queues.

The business, transactional and Buggregator suites are unchanged apart from the
CSRF token now sent with each contact POST.

`ContactInput` and `SubmitContactMessage` are also exposed by `modules/Api`:
the JSON controller uses automatic mapping, while this form keeps the explicit
`mapResult()` path needed to re-render values and errors. That second interface
is documented in [`docs/api.md`](api.md).

## Out of scope

`sco-pe` and any HTML-over-fetch layer are deliberately not part of this change.
The form is a normal HTML form with a normal POST/redirect/GET flow; progressive
enhancement can be layered on the same markup later, without a second
validation or rendering pipeline.
