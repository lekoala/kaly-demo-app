<?php

declare(strict_types=1);

namespace Pages;

/**
 * The application's persistence port for CMS pages.
 */
interface PageRepository
{
    /**
     * @param string $path Slash-separated segments, without leading slash; '' is the home page
     */
    public function findByPath(string $path): ?Page;
}
