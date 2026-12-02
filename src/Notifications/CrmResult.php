<?php

declare(strict_types=1);

namespace App\Notifications;

/**
 * How the application should react to a remote CRM answer. The adapter never
 * depends on the task engine; the task maps this result to a retry policy.
 */
enum CrmResult
{
    case Accepted;
    case Retryable;
    case Rejected;
}
