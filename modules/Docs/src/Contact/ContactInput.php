<?php

declare(strict_types=1);

namespace Docs\Contact;

use Kaly\Http\Input\RequestInput;
use Kaly\Http\Input\ValidatableInput;
use Kaly\Validation\Validator;

/**
 * The complete input surface of the contact action: the promoted constructor
 * is the schema, validate() is the policy.
 */
final readonly class ContactInput implements RequestInput, ValidatableInput
{
    public function __construct(
        public string $name,
        public string $email,
        public string $message,
        public ?string $phone = null,
    ) {}

    #[\Override]
    public function validate(Validator $validator): void
    {
        $validator
            ->notBlank('name', $this->name)
            ->length('name', $this->name, max: 120)
            ->email('email', $this->email)
            ->notBlank('message', $this->message)
            ->length('message', $this->message, min: 10, max: 5000)
            ->length('phone', $this->phone, max: 32)
            ->matches('phone', $this->phone, '/^\+?[0-9 .-]{6,32}$/');
    }
}
