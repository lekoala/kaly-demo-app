<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Notifications\SmsSender;
use Kaly\Mago\Attribute\TestOnly;

#[TestOnly]
final class RecordingSmsSender implements SmsSender
{
    /**
     * @var list<array{to:string,body:string,correlationId:string}>
     */
    private array $messages = [];

    /**
     * @throws void
     */
    #[\Override]
    public function send(string $to, string $body, string $correlationId): void
    {
        $this->messages[] = [
            'to' => $to,
            'body' => $body,
            'correlationId' => $correlationId,
        ];
    }

    /**
     * @return list<array{to:string,body:string,correlationId:string}>
     */
    public function messages(): array
    {
        return $this->messages;
    }

    public function count(): int
    {
        return count($this->messages);
    }

    public function reset(): void
    {
        $this->messages = [];
    }
}
