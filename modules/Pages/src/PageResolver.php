<?php

declare(strict_types=1);

namespace Pages;

use Kaly\Http\Exception\MethodNotAllowedException;
use Kaly\Router\ResolverInterface;
use Kaly\Router\Route;
use Kaly\Router\RoutePath;
use Kaly\Router\RouteRequest;
use Pages\Controller\PageController;

/**
 * Resolves CMS pages stored in PostgreSQL.
 *
 * This is the asymmetry Kaly deliberately keeps: a resolver decides whether a
 * url exists, while generation belongs to an application service
 * ({@see PageUrlGenerator}). The resolver never enumerates pages.
 */
final readonly class PageResolver implements ResolverInterface
{
    public function __construct(
        private PageRepository $pages,
    ) {
    }

    public function resolve(RouteRequest $request): ?Route
    {
        // Custom resolvers receive raw path segments; decoding is explicit,
        // exactly as table and convention resolvers do after matching.
        $segments = array_map(RoutePath::decode(...), $request->segments);
        $page = $this->pages->findByPath(implode('/', $segments));
        if ($page === null) {
            return null;
        }

        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            throw new MethodNotAllowedException(
                ['GET', 'HEAD'],
                "CMS page '{$page->path}' is read only",
            );
        }

        return $request->route(
            PageController::class,
            'show',
            bindings: ['page' => $page],
        );
    }
}
