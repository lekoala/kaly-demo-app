<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Notifications\CrmNotifier;
use App\Notifications\CrmResult;

final class RecordingCrmNotifier implements CrmNotifier
{
    /**
     * @var list<array{correlationId:string,email:string,phone:?string}>
     */
    private array $events = [];

    public CrmResult $result = CrmResult::Accepted;

    #[\Override]
    public function notify(string $correlationId, string $email, ?string $phone): CrmResult
    {
        $this->events[] = [
            'correlationId' => $correlationId,
            'email' => $email,
            'phone' => $phone,
        ];

        return $this->result;
    }

    /**
     * @return list<array{correlationId:string,email:string,phone:?string}>
     */
    public function events(): array
    {
        return $this->events;
    }

    public function count(): int
    {
        return count($this->events);
    }

    public function reset(): void
    {
        $this->events = [];
        $this->result = CrmResult::Accepted;
    }
}
