<?php

declare(strict_types=1);

namespace Docs\Controller;

use App\Forms\FormErrors;
use Docs\Contact\ContactForm;
use Docs\Contact\ContactInput;
use Docs\Contact\SubmitContactMessage;
use Kaly\Core\AbstractController;
use Kaly\Forms\FormState;
use Kaly\Http\Csrf\Csrf;
use Kaly\Http\Input\InputMapperInterface;
use Kaly\View\View;
use Psr\Http\Message\ServerRequestInterface;

final class ContactController extends AbstractController
{
    public function __construct(
        ServerRequestInterface $request,
        private readonly InputMapperInterface $inputs,
        private readonly ContactForm $form,
        private readonly FormErrors $formErrors,
        private readonly Csrf $csrf,
        private readonly SubmitContactMessage $submit,
    ) {
        parent::__construct($request);
    }

    public function form(): View
    {
        return View::of('@docs/contact', [
            'form' => $this->form->create($this->action(), $this->csrfToken()),
        ]);
    }

    public function submitAction(): View
    {
        // HTML forms always submit an enabled empty text control as "". This
        // controller is the browser boundary, so only here does that value
        // mean the optional phone number was absent; JSON clients can still
        // send an invalid empty string and receive a validation error.
        $request = $this->request;
        $body = $request->getParsedBody();
        if (is_array($body) && ($body['phone'] ?? null) === '') {
            unset($body['phone']);
            $request = $request->withParsedBody($body);
        }

        // Explicit mapping keeps the same authoritative ContactInput while
        // giving this action the values and violations needed to re-render.
        $result = $this->inputs->mapResult($request, ContactInput::class);
        $token = $this->csrfToken();

        if (!$result->isValid()) {
            $state = FormState::from(
                values: [...$result->values(), '_csrf' => $token],
                errors: $this->formErrors->fromValidation($result->validation(), $this->ctx()->locale()),
            );

            return View::of(
                '@docs/contact',
                ['form' => $this->form->create($this->action(), $token, $state)],
                status: $result->status() ?? 422,
            );
        }

        $this->submit->__invoke($result->require());

        // 303: the browser follows with a GET, and the POST body is not
        // replayed. The canonical redirect default in Kaly is 307; the
        // application chooses 303 after a form submission.
        $this->redirectToRoute('docs:contact.sent');
    }

    public function sent(): View
    {
        return View::of('@docs/sent');
    }

    private function action(): string
    {
        return $this->ctx()->url('docs:contact.submit');
    }

    private function csrfToken(): string
    {
        return $this->csrf->token($this->ctx()->session());
    }
}
