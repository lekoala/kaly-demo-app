<?php

declare(strict_types=1);

namespace Docs\Contact;

use Kaly\Forms\Action\SubmitAction;
use Kaly\Forms\Fields;
use Kaly\Forms\Form;
use Kaly\Forms\FormFactory;
use Kaly\Forms\FormState;

/**
 * The presentation definition of the contact form.
 *
 * It owns fields, labels and HTML hints only: ContactInput remains the
 * authoritative request schema, and SubmitContactMessage owns the use case.
 * The renderer profile is injected by the composition root, never named here.
 */
final readonly class ContactForm
{
    public function __construct(
        private FormFactory $forms,
        private Fields $fields,
    ) {}

    public function create(string $action, string $csrfToken, ?FormState $state = null): Form
    {
        return $this->forms->create(
            name: 'contact',
            action: $action,
            children: [
                $this->fields->text(name: 'name', label: 'Name', required: true, maxLength: 120, autocomplete: 'name'),
                $this->fields->email(name: 'email', label: 'Email', required: true),
                $this->fields->text(
                    name: 'phone',
                    label: 'Phone',
                    help: 'Optional, for an SMS acknowledgement',
                    maxLength: 32,
                    autocomplete: 'tel',
                    inputType: 'tel',
                ),
                $this->fields->textarea(
                    name: 'message',
                    label: 'Message',
                    required: true,
                    minLength: 10,
                    maxLength: 5000,
                    rows: 6,
                ),
                $this->fields->hidden('_csrf'),
            ],
            actions: [
                new SubmitAction('send', 'Send'),
            ],
            attributes: ['class' => 'contact-form'],
        )->withState($state ?? FormState::from(values: ['_csrf' => $csrfToken]));
    }
}
