<?php

declare(strict_types=1);

namespace App\Forms;

use Kaly\Forms\Field\CheckboxField;
use Kaly\Forms\Field\CheckboxGroupField;
use Kaly\Forms\Field\ChoiceField;
use Kaly\Forms\Field\FileField;
use Kaly\Forms\Field\HiddenField;
use Kaly\Forms\Field\MultipleSelectField;
use Kaly\Forms\Field\RadioGroupField;
use Kaly\Forms\Field\ReadonlyField;
use Kaly\Forms\Field\TextareaField;
use Kaly\Forms\Node\FormNode;
use Kaly\Forms\Render\FormTheme;
use Kaly\Forms\Render\RenderPart;
use Kaly\Forms\Render\ThemeContext;

/**
 * Actual CSS decoration for the framework-neutral kaly-forms markup.
 *
 * This class only maps render roles to documented Actual CSS classes. It never
 * builds markup and never reaches into a field definition, so the same
 * ContactForm renders through another theme unchanged.
 */
final readonly class ActualTheme implements FormTheme
{
    /**
     * @return array<string,string|int|float|bool|null>
     */
    public function attributes(RenderPart $part, ?FormNode $node, ThemeContext $context): array
    {
        return match ($part) {
            RenderPart::Form => ['class' => 'stack'],
            RenderPart::Field => ['class' => $context->invalid() ? 'field danger' : 'field'],
            RenderPart::Label => ['class' => 'field-label'],
            RenderPart::Control => ['class' => $this->controlClass($node)],
            RenderPart::Help => ['class' => 'field-help'],
            RenderPart::Errors => ['class' => $node === null ? 'alert danger' : 'field-error'],
            RenderPart::Actions => ['class' => 'cluster form-actions'],
            RenderPart::Action => ['class' => 'btn primary'],
            RenderPart::Fieldset => [
                'class' => $context->invalid() ? 'field field-group danger' : 'field-group',
            ],
            RenderPart::Legend => ['class' => 'field-label'],
            RenderPart::Group => ['class' => 'stack'],
            default => [],
        };
    }

    private function controlClass(?FormNode $node): ?string
    {
        return match (true) {
            $node instanceof TextareaField => 'textarea',
            $node instanceof ChoiceField, $node instanceof MultipleSelectField => 'select',
            $node instanceof CheckboxField, $node instanceof CheckboxGroupField => 'check',
            $node instanceof RadioGroupField => 'radio',
            $node instanceof FileField => 'file',
            $node instanceof ReadonlyField, $node instanceof HiddenField => null,
            default => 'input',
        };
    }
}
