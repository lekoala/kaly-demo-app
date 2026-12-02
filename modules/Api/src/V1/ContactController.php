<?php

declare(strict_types=1);

namespace Api\V1;

use Docs\Contact\ContactInput;
use Docs\Contact\SubmitContactMessage;
use Kaly\Http\JsonResult;

/**
 * The same contact use case as the HTML form, with a machine representation.
 *
 * The dispatcher maps and validates ContactInput before this action runs:
 * unusable data is a 400, refused values a 422. The controller only turns the
 * accepted message into a JSON response; it owns no mapping and no validation.
 */
final readonly class ContactController
{
    public function __construct(
        private SubmitContactMessage $submit,
    ) {}

    public function submit(ContactInput $input): JsonResult
    {
        $id = ($this->submit)($input);

        return JsonResult::of([
            'id' => $id,
            'status' => 'accepted',
        ], 202);
    }
}
