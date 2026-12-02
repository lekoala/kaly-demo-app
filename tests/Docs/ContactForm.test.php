<?php

declare(strict_types=1);

use App\Tests\Witness;

use function Kaly\Tests\expect;
use function Kaly\Tests\expectResponse;
use function Kaly\Tests\test;

return [
    test('the contact form renders the kaly-forms definition', function (Witness $witness): void {
        $response = $witness->client->get('/docs/contact')->response();

        expectResponse($response, 'contact form')->toHaveStatus(200);
        $html = (string) $response->getBody();

        expect($html)->toContain('name="contact"');
        expect($html)->toContain('method="post"');
        expect($html)->toContain('action="/docs/contact"');
        expect($html)->toContain('class="field"');
        expect($html)->toContain('class="field-label"');
        expect($html)->toContain('class="input"');
        expect($html)->toContain('class="textarea"');
        expect($html)->toContain('class="btn primary"');
        expect(substr_count($html, 'class="required-mark"'))->toBe(3);
        expect(substr_count($html, 'class="input"'))->toBe(3);
        expect(substr_count($html, 'class="textarea"'))->toBe(1);
        expect($html)->toContain('name="_csrf"');
        expect($html)->toContain('autocomplete="name"');
        expect($html)->toContain('autocomplete="tel"');
        expect($html)->toContain('type="email"');
        expect($html)->toContain('maxlength="120"');
        expect($html)->toContain('minlength="10"');
        expect($html)->toContain('rows="6"');
        expect($html)->notToContain('aria-invalid="true"');
    }),

    test('an invalid email is re-rendered with its value and field error', function (Witness $witness): void {
        $response = $witness
            ->client
            ->post('/docs/contact', [
                'form' => [
                    '_csrf' => $witness->csrfToken(),
                    'name' => 'Ada',
                    'email' => 'not-an-email',
                    'message' => 'This message is long enough.',
                ],
            ])
            ->response();

        expectResponse($response, 'invalid contact form')->toHaveStatus(422);
        $html = (string) $response->getBody();

        expect($html)->toContain('value="not-an-email"');
        expect($html)->toContain('aria-invalid="true"');
        expect($html)->toContain('This value is not a valid email address');
        expect(substr_count($html, 'This value is not a valid email address'))->toBe(1);
        expect($html)->toContain('id="kf-contact-email-error-0"');
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(0);
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM kaly_tasks'))->toBe(0);
    }),

    test('a too short message is returned to the right field', function (Witness $witness): void {
        $response = $witness
            ->client
            ->post('/docs/contact', [
                'form' => [
                    '_csrf' => $witness->csrfToken(),
                    'name' => 'Ada',
                    'email' => 'ada@example.test',
                    'message' => 'short',
                ],
            ])
            ->response();

        expectResponse($response, 'short contact form')->toHaveStatus(422);
        $html = (string) $response->getBody();

        expect($html)->toContain('This value must be between 10 and 5000 characters long');
        expect($html)->toContain('>short</textarea>');
        expect($html)->toContain('id="kf-contact-message-error-0"');
        expect($html)->notToContain('value="short"');
    }),

    test('a missing required field is a mapping error rendered in the form', function (Witness $witness): void {
        $response = $witness
            ->client
            ->post('/docs/contact', [
                'form' => [
                    '_csrf' => $witness->csrfToken(),
                    'email' => 'ada@example.test',
                    'message' => 'This message is long enough.',
                ],
            ])
            ->response();

        expectResponse($response, 'mapping error')->toHaveStatus(400);
        $html = (string) $response->getBody();

        expect($html)->toContain('This value is required');
        expect($html)->toContain('id="kf-contact-name-error-0"');
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(0);
    }),

    test('submitted values are escaped and the form does not leak between requests', function (Witness $witness): void {
        $response = $witness
            ->client
            ->post('/docs/contact', [
                'form' => [
                    '_csrf' => $witness->csrfToken(),
                    'name' => '<script>alert(1)</script>',
                    'email' => 'not-an-email',
                    'message' => '<b>A sufficiently long message.</b>',
                ],
            ])
            ->response();

        expectResponse($response, 'escaped contact form')->toHaveStatus(422);
        $html = (string) $response->getBody();

        expect($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
        expect($html)->toContain('&lt;b&gt;A sufficiently long message.&lt;/b&gt;');
        expect($html)->notToContain('<script>alert(1)</script>');

        $fresh = $witness->body('/docs/contact');
        expect($fresh)->notToContain('&lt;script&gt;alert(1)&lt;/script&gt;');
        expect($fresh)->notToContain('&lt;b&gt;A sufficiently long message.&lt;/b&gt;');
        expect($fresh)->notToContain('aria-invalid="true"');
    }),

    test('CSRF is enforced before mapping and the rendered token is accepted', function (Witness $witness): void {
        $missing = $witness
            ->client
            ->post('/docs/contact', [
                'form' => [
                    'name' => 'Ada',
                    'email' => 'ada@example.test',
                    'message' => 'This message is long enough.',
                ],
            ])
            ->response();
        expectResponse($missing, 'missing CSRF token')->toHaveStatus(403);

        $invalid = $witness
            ->client
            ->post('/docs/contact', [
                'form' => [
                    '_csrf' => 'invalid-token',
                    'name' => 'Ada',
                    'email' => 'ada@example.test',
                    'message' => 'This message is long enough.',
                ],
            ])
            ->response();
        expectResponse($invalid, 'invalid CSRF token')->toHaveStatus(403);

        $valid = $witness
            ->client
            ->post('/docs/contact', [
                'form' => [
                    '_csrf' => $witness->csrfToken(),
                    'name' => 'Ada',
                    'email' => 'ada@example.test',
                    'message' => 'This message is long enough.',
                ],
            ])
            ->response();
        expectResponse($valid, 'valid CSRF token')->toHaveStatus(303);
    }),
];
