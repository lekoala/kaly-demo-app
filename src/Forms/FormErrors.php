<?php

declare(strict_types=1);

namespace App\Forms;

use Kaly\Core\ViolationMessageResolver;
use Kaly\Forms\FormError;
use Kaly\I18n\LocalizedTranslator;
use Kaly\I18n\TranslatorInterface;
use Kaly\Validation\ValidationResult;
use Kaly\Validation\Violation;

/**
 * The only bridge between Kaly validation and kaly-forms presentation.
 *
 * Kaly owns the violation (code, message id, domain, fallback); kaly-forms
 * owns a display-ready FormError. The resolver is Kaly's, so this adapter does
 * not reimplement message lookup or fallback rules.
 */
final readonly class FormErrors
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {}

    /**
     * @return list<FormError>
     */
    public function fromValidation(ValidationResult $result, string $locale): array
    {
        $messages = new ViolationMessageResolver(new LocalizedTranslator($this->translator, $locale));

        return array_map(
            static fn(Violation $violation): FormError => new FormError(
                message: $messages->resolve($violation),
                field: $violation->field,
                code: $violation->code,
            ),
            $result->violations(),
        );
    }
}
