<?php

declare(strict_types=1);

namespace Pages;

use Kaly\Router\RouteGenerationException;

/**
 * Generates the public url of a CMS page.
 *
 * A CMS page has no named route: the router resolves dynamic urls but never
 * enumerates them, so the application owns generation. This service is the
 * one place that knows the module is mounted on the root and the application
 * removes trailing slashes.
 */
final readonly class PageUrlGenerator
{
    public function __construct(
        private string $mount = '/',
    ) {
    }

    public function page(Page $page): string
    {
        return $this->forPath($page->path);
    }

    /**
     * @param string $path Slash-separated segments, without leading slash; '' is the home page
     */
    public function forPath(string $path): string
    {
        $segments = array_values(array_filter(
            explode('/', trim($path, '/')),
            static fn(string $segment): bool => $segment !== '',
        ));

        $prefix = trim($this->mount, '/');
        if ($prefix !== '') {
            array_unshift($segments, $prefix);
        }

        if ($segments === []) {
            return '/';
        }

        // The same encoding point as named-route generation: encoded
        // separators survive, and `.`/`..` are refused because clients
        // resolve them away from the requested page.
        return '/' . implode('/', array_map(
            static function (string $segment): string {
                if ($segment === '.' || $segment === '..') {
                    throw new RouteGenerationException(
                        "Cannot generate a CMS page url with the value '{$segment}': clients remove dot segments from urls",
                    );
                }

                return rawurlencode($segment);
            },
            $segments,
        ));
    }
}
