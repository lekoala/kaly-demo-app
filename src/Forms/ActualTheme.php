<?php

declare(strict_types=1);

namespace App\Forms;

use Kaly\Forms\Field\Field;
use Kaly\Forms\Html;
use Kaly\Forms\Node\FormNode;
use Kaly\Forms\Render\ControlKind;
use Kaly\Forms\Render\FormTheme;
use Kaly\Forms\Render\RenderPart;
use Kaly\Forms\Render\RequiredMarkerProvider;
use Kaly\Forms\Render\ThemeContext;

/**
 * Actual CSS decoration for the framework-neutral kaly-forms markup.
 *
 * This class only maps render roles to documented Actual CSS classes. It never
 * builds markup and never reaches into a field definition, so the same
 * ContactForm renders through another theme unchanged.
 */
final readonly class ActualTheme implements FormTheme, RequiredMarkerProvider
{
    /**
     * @return array<string,string|int|float|bool|null>
     */
    #[\Override]
    public function attributes(RenderPart $part, ?FormNode $node, ThemeContext $context): array
    {
        return match ($part) {
            RenderPart::Form => ['class' => 'stack'],
            RenderPart::Field => ['class' => $context->invalid() ? 'field danger' : 'field'],
            RenderPart::Label => ['class' => 'field-label'],
            RenderPart::Control => ['class' => $this->controlClass($context->controlKind())],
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

    /**
     * Actual CSS documents a `.required-mark` span inside the label. The
     * marker is visual only: the native or deferred required attribute remains
     * the accessible indication.
     */
    #[\Override]
    public function requiredMarker(Field $field, ThemeContext $context): ?Html
    {
        return new Html(' <span class="required-mark" aria-hidden="true">*</span>');
    }

    /**
     * The renderer declares the control family it actually emits, so the theme
     * never has to inspect PHP field classes or guess from a substituted field.
     * Hidden submission inputs and non-input displays stay undecorated.
     */
    private function controlClass(?ControlKind $kind): ?string
    {
        return match ($kind) {
            ControlKind::Input => 'input',
            ControlKind::Textarea => 'textarea',
            ControlKind::Select => 'select',
            ControlKind::Checkbox => 'check',
            ControlKind::Radio => 'radio',
            ControlKind::File => 'file',
            ControlKind::Hidden, ControlKind::Display, ControlKind::Custom, null => null,
        };
    }
}
