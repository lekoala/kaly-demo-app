<?php

declare(strict_types=1);

use App\Tests\Witness;
use Symfony\Component\DomCrawler\Crawler;

use function Kaly\Tests\expect;
use function Kaly\Tests\expectResponse;
use function Kaly\Tests\test;

return [
    test('an invalid email is re-rendered with field-specific semantic state', function (Witness $witness): void {
        // A real browser would block this submission through type="email";
        // keep constraint-violating input at the explicit HTTP level.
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
        $crawler = new Crawler((string) $response->getBody());
        $email = $crawler->filter('input[name="email"]');

        expect($email->count())->toBe(1);
        expect($email->attr('aria-invalid'))->toBe('true');
        expect($email->attr('value'))->toBe('not-an-email');
        expect($email->attr('aria-describedby'))->notToBeEmpty();
        expect($crawler->filter('input[name="name"]')->attr('aria-invalid'))->toBeNull();
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(0);
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM kaly_tasks'))->toBe(0);
    }),

    test('a too short message is returned to the right field', function (Witness $witness): void {
        // minlength is also a browser constraint; this verifies the explicit
        // HTTP boundary without turning it into fake browser evidence.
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
        $crawler = new Crawler((string) $response->getBody());
        $message = $crawler->filter('textarea[name="message"]');

        expect($message->count())->toBe(1);
        expect($message->attr('aria-invalid'))->toBe('true');
        expect($message->text())->toBe('short');
        expect($message->attr('aria-describedby'))->notToBeEmpty();
        expect($crawler->filter('input[name="email"]')->attr('aria-invalid'))->toBeNull();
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
        $crawler = new Crawler((string) $response->getBody());
        $name = $crawler->filter('input[name="name"]');

        expect($name->count())->toBe(1);
        expect($name->attr('aria-invalid'))->toBe('true');
        expect($name->attr('aria-describedby'))->notToBeEmpty();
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
