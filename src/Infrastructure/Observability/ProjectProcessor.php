<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Routes Monolog records to a Buggregator project. An empty project leaves
 * the record in the server's default project.
 */
final readonly class ProjectProcessor implements ProcessorInterface
{
    public function __construct(
        private string $project,
    ) {}

    #[\Override]
    public function __invoke(LogRecord $record): LogRecord
    {
        if ($this->project === '') {
            return $record;
        }

        return $record->with(context: [...$record->context, 'project' => $this->project]);
    }
}
