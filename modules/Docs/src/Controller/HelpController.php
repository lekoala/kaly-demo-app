<?php

declare(strict_types=1);

namespace Docs\Controller;

use Kaly\Core\AbstractController;
use Kaly\View\View;
use Pages\PageUrlGenerator;
use Psr\Http\Message\ServerRequestInterface;

final class HelpController extends AbstractController
{
    public function __construct(
        ServerRequestInterface $request,
        private readonly PageUrlGenerator $pageUrls,
    ) {
        parent::__construct($request);
    }

    public function index(): View
    {
        return View::of('@docs/help.twig', [
            'aboutUrl' => $this->pageUrls->forPath('about'),
        ]);
    }
}
