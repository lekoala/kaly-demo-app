<?php

declare(strict_types=1);

namespace App\Tests;

use DateTimeImmutable;
use Kaly\Router\RouteGenerationException;
use Pages\Page;
use Pages\PageUrlGenerator;

final class RoutingTest extends IntegrationTestCase
{
    public function testCmsPagesComeFromTheDatabase(): void
    {
        $home = $this->client->get('/')->assertStatus(200);
        $this->assertStringContainsString('Field notes', (string) $home->response()->getBody());
        $this->assertStringContainsString('field-notes/hello', (string) $home->response()->getBody());

        $about = $this->client->get('/about')->assertStatus(200);
        $this->assertStringContainsString('About this witness', (string) $about->response()->getBody());
    }

    public function testDynamicUrlsAreGeneratedByTheApplicationService(): void
    {
        /** @var PageUrlGenerator $urls */
        $urls = $this->app->container()->get(PageUrlGenerator::class);

        $this->assertSame('/', $urls->forPath(''));
        $this->assertSame('/about', $urls->forPath('about'));
        $this->assertSame('/field-notes/hello', $urls->forPath('field-notes/hello'));
        $this->assertSame('/field-notes/caf%C3%A9', $urls->forPath('field-notes/café'));

        $this->client->get('/field-notes/caf%C3%A9')->assertStatus(200);
        $this->assertStringContainsString(
            'A page with an accent',
            $this->body('/field-notes/caf%C3%A9'),
        );

        // The index links to the CMS page with the generator, not with a
        // resolver-generated route: resolution and generation stay asymmetric.
        $this->assertStringContainsString('href="/about"', $this->body('/docs'));
    }

    public function testDotSegmentsAreNeverGenerated(): void
    {
        /** @var PageUrlGenerator $urls */
        $urls = $this->app->container()->get(PageUrlGenerator::class);

        // A dot inside a segment is an ordinary value.
        $this->assertSame('/.env', $urls->forPath('.env'));

        $this->expectException(RouteGenerationException::class);
        $urls->page(new Page('page-dot', '..', 'Dot', '', new DateTimeImmutable()));
    }

    public function testCmsPagesAreReadOnly(): void
    {
        $response = $this->client->post('/about');

        $response->assertStatus(405);
        $this->assertStringContainsString('GET', $response->response()->getHeaderLine('Allow'));
        $this->assertStringContainsString('HEAD', $response->response()->getHeaderLine('Allow'));
    }

    public function testDeclaredRoutesAndTheClaim(): void
    {
        $this->assertStringContainsString('Documentation', $this->body('/docs'));
        $this->assertStringContainsString('href="/docs/guides/deploying"', $this->body('/docs'));

        $guide = $this->body('/docs/guides/getting-started');
        $this->assertStringContainsString('Getting started', $guide);
        $this->assertStringContainsString('docs:guide', $guide);

        $help = $this->body('/help');
        $this->assertStringContainsString('This page is a <strong>claim</strong>', $help);

        // A claim is an island: the mounted table does not answer there.
        $this->client->get('/docs/help')->assertStatus(404);
    }

    public function testCanonicalRedirectsKeepThePostMethod(): void
    {
        // App::default() removes trailing slashes. A canonical redirect is a
        // 307, so replaying it must submit the form again, not fetch it.
        $response = $this->client->post('/docs/contact/', [
            'form' => [
                'name' => 'Ada',
                'email' => 'ada@example.test',
                'message' => 'Hello from a non canonical url.',
            ],
            'maxRedirects' => 2,
        ]);

        $response->assertStatus(200);
        $this->assertStringContainsString('Message sent', (string) $response->response()->getBody());
        $this->assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM contact_messages'));
    }

    public function testMethodNotAllowedIsAuthoritative(): void
    {
        $response = $this->client->post('/docs/guides/getting-started');
        $response->assertStatus(405);
        $this->assertStringContainsString('GET', $response->response()->getHeaderLine('Allow'));
    }

    public function testUnknownContentIsNotFound(): void
    {
        $this->client->get('/no-such-page')->assertStatus(404);
        $this->client->get('/docs/guides/no-such-guide')->assertStatus(404);

        // A failure does not poison the next request on the same booted app.
        $this->client->get('/docs/failure')->assertStatus(500);
        $this->client->get('/docs')->assertStatus(200);
    }

    public function testManySequentialRequestsOnOneBootedApplication(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->client->get('/')->assertStatus(200);
            $this->client->get('/docs')->assertStatus(200);
            $this->client->get('/help')->assertStatus(200);
            $this->client->get('/about')->assertStatus(200);
        }

        // The container was built once, and the last request still sees a
        // clean context after all of them.
        $this->assertStringContainsString('Documentation', $this->body('/docs'));
    }
}
