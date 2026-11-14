<?php

declare(strict_types=1);

namespace Docs\Controller;

use Docs\Contact\ContactInput;
use Docs\Contact\SubmitContactMessage;
use Kaly\Core\AbstractController;
use Kaly\View\View;
use Psr\Http\Message\ServerRequestInterface;

final class ContactController extends AbstractController
{
    public function __construct(
        ServerRequestInterface $request,
        private readonly SubmitContactMessage $submit,
    ) {
        parent::__construct($request);
    }

    public function form(): View
    {
        return View::of('@docs/contact.twig');
    }

    public function submitAction(ContactInput $input): never
    {
        $this->submit->__invoke($input);

        // 303: the browser follows with a GET, and the POST body is not
        // replayed. The canonical redirect default in Kaly is 307; the
        // application chooses 303 after a form submission.
        $this->redirectToRoute('docs:contact.sent');
    }

    public function sent(): View
    {
        return View::of('@docs/sent.twig');
    }
}
