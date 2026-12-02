<?php

declare(strict_types=1);

namespace Api\V1;

use Kaly\Http\Exception\NotFoundException;
use Kaly\Http\JsonResult;
use Pages\PageRepository;

/**
 * The JSON representation of a CMS page.
 *
 * The API composes the existing repository and does not own CMS rules. The
 * body stays HTML: v1 exposes the stored document, not a second rendering of
 * it.
 */
final readonly class PageController
{
    public function __construct(
        private PageRepository $pages,
    ) {}

    public function show(string $slug): JsonResult
    {
        $page = $this->pages->findByPath($slug);
        if ($page === null) {
            throw new NotFoundException("No page named '{$slug}'");
        }

        return JsonResult::of([
            'slug' => $page->path,
            'title' => $page->title,
            'body' => $page->body,
            'updatedAt' => $page->updatedAt->format(DATE_ATOM),
        ]);
    }
}
