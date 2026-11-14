<?php

declare(strict_types=1);

namespace Pages\Controller;

use Kaly\Core\AbstractController;
use Kaly\View\View;
use Pages\Page;
use Psr\Http\Message\ServerRequestInterface;

final class PageController extends AbstractController
{
    public function __construct(
        ServerRequestInterface $request,
        private readonly Page $page,
    ) {
        parent::__construct($request);
    }

    public function show(): View
    {
        return View::of('@pages/page.twig', [
            'page' => $this->page,
        ]);
    }
}
