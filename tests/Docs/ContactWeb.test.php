<?php

declare(strict_types=1);

use App\Tests\Witness;
use Kaly\Tests\Web\WebClient;

use function Kaly\Tests\expect;
use function Kaly\Tests\expectResponse;
use function Kaly\Tests\test;

return [
    test('a browser-like contact submission uses the rendered form and reaches the worker', function (Witness $witness, WebClient $web): void {
        $web->visit('/docs');
        $web->followLink('a[href="/docs/contact"]');

        expectResponse($web->response(), 'contact page')->toHaveStatus(200);
        expect($web->currentUrl())->toEndWith('/docs/contact');

        $document = $web->document();
        $nameId = (string) $document->attribute('input[name="name"]', 'id');
        expect($nameId)->notToBeEmpty();
        expect($document->count('label[for="' . $nameId . '"]'))->toBe(1);
        expect($document->attribute('input[name="name"]', 'autocomplete'))->toBe('name');
        expect($document->attribute('input[name="name"]', 'maxlength'))->toBe('120');
        expect($document->attribute('input[name="name"]', 'required'))->notToBeNull();
        expect($document->attribute('input[name="email"]', 'type'))->toBe('email');
        expect($document->attribute('input[name="email"]', 'autocomplete'))->toBe('email');
        expect($document->attribute('input[name="email"]', 'required'))->notToBeNull();
        expect($document->attribute('input[name="phone"]', 'type'))->toBe('tel');
        expect($document->attribute('input[name="phone"]', 'autocomplete'))->toBe('tel');
        expect($document->attribute('input[name="phone"]', 'maxlength'))->toBe('32');
        expect($document->attribute('input[name="phone"]', 'aria-describedby'))->notToBeEmpty();
        expect($document->attribute('textarea[name="message"]', 'minlength'))->toBe('10');
        expect($document->attribute('textarea[name="message"]', 'maxlength'))->toBe('5000');
        expect($document->attribute('textarea[name="message"]', 'required'))->notToBeNull();

        $form = $web->form('contact');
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
        expect($web->document()->has('div[role="status"]'))->toBeTrue();

        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(1);
        expect($witness->connection->fetchOne('SELECT phone FROM contact_messages'))->toBeNull();
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM kaly_tasks'))->toBe(1);

        expect($witness->runWorker())->toBe(1);
        expect($witness->mailer->count())->toBe(1);
    }),

    test('a server-rejected browser-valid submission re-renders semantic field state', function (Witness $witness, WebClient $web): void {
        $web->visit('/docs/contact');

        $web->form('contact')->submit([
            'name' => 'Ada',
            'email' => 'ada@example.test',
            'phone' => 'not-a-phone',
            'message' => 'This message is long enough.',
        ]);

        expectResponse($web->response(), 'invalid rendered contact form')->toHaveStatus(422);
        expect($web->document()->attribute('input[name="phone"]', 'aria-invalid'))->toBe('true');
        expect($web->document()->attribute('input[name="phone"]', 'value'))->toBe('not-a-phone');
        expect($web->document()->attribute('input[name="email"]', 'aria-invalid'))->toBeNull();
        expect($web->document()->attribute('input[name="name"]', 'aria-invalid'))->toBeNull();

        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(0);
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM kaly_tasks'))->toBe(0);
    }),
];
