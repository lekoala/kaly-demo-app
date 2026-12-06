<?php

declare(strict_types=1);

use App\Tests\Witness;
use Kaly\Tests\Web\WebClient;
use Kaly\Tests\Web\WebException;

use function Kaly\Tests\expect;
use function Kaly\Tests\expectResponse;
use function Kaly\Tests\test;

return [
    test('a browser-like contact submission uses the rendered form and reaches the worker', function (Witness $witness, WebClient $web): void {
        $web->visit('/docs');
        expect($web->document()->text('h1'))->toBe('Documentation');

        $web->followLink('a[href="/docs/contact"]');
        expectResponse($web->response(), 'contact page')->toHaveStatus(200);
        expect($web->currentUrl())->toEndWith('/docs/contact');
        expect($web->document()->text('h1'))->toBe('Contact');

        $form = $web->form('contact');
        expect($form->hasField('name'))->toBeTrue();
        expect($form->hasField('email'))->toBeTrue();
        expect($form->hasField('phone'))->toBeTrue();
        expect($form->hasField('message'))->toBeTrue();
        expect($form->hasField('_csrf'))->toBeTrue();
        expect((string) $form->value('_csrf'))->notToBeEmpty();

        $form->submit([
            'name' => 'Ada',
            'email' => 'ada@example.test',
            'message' => 'Hello through the rendered contact form.',
        ]);

        expectResponse($web->response(), 'rendered contact form submission')
            ->toHaveStatus(303)
            ->toHaveLocation('/docs/contact/sent');

        $web->followRedirect();
        expectResponse($web->response(), 'contact acknowledgement page')->toHaveStatus(200);
        expect($web->document()->text('h1'))->toBe('Message sent');
        expect($web->document()->attribute('div[role="status"]', 'class'))->toContain('success');

        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(1);
        expect($witness->connection->fetchOne('SELECT phone FROM contact_messages'))->toBeNull();
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM kaly_tasks'))->toBe(1);

        expect($witness->runWorker())->toBe(1);
        expect($witness->mailer->count())->toBe(1);
    }),

    test('a failed browser-like submission re-renders semantic field state', function (Witness $witness, WebClient $web): void {
        $web->visit('/docs/contact');
        $form = $web->form('contact');

        $form->submit([
            'name' => 'Ada',
            'email' => 'not-an-email',
            'message' => 'This message is long enough.',
        ]);

        expectResponse($web->response(), 'invalid rendered contact form')->toHaveStatus(422);
        expect($web->document()->attribute('input[name="email"]', 'aria-invalid'))->toBe('true');
        expect($web->document()->attribute('input[name="email"]', 'value'))->toBe('not-an-email');
        expect($web->document()->attribute('input[name="name"]', 'aria-invalid'))->toBeNull();
        expect($web->document()->text('#kf-contact-email-error-0'))->toContain('valid email');

        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(0);
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM kaly_tasks'))->toBe(0);

        expect(static fn() => $form->value('email'))->toThrow(WebException::class, 'stale after navigation');
    }),

    test('the semantic client keeps the session cookie across explicit redirects', function (WebClient $web): void {
        $web->visit('/docs/contact');
        $token = (string) $web->form('contact')->value('_csrf');

        // The POST is replayed through a canonical 307 before the application
        // answers 303. Cookie-backed session state must survive both hops.
        $web->request('POST', '/docs/contact/', [
            '_csrf' => $token,
            'name' => 'Ada',
            'email' => 'ada@example.test',
            'message' => 'A canonical redirect must keep this POST valid.',
        ]);
        expectResponse($web->response(), 'canonical POST redirect')->toHaveStatus(307);

        $web->followRedirect();
        expectResponse($web->response(), 'replayed contact POST')->toHaveStatus(303);

        $web->followRedirect();
        expectResponse($web->response(), 'sent page')->toHaveStatus(200);
        expect($web->document()->text('h1'))->toBe('Message sent');
    }),
];
