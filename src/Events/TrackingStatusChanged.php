<?php

declare(strict_types=1);

namespace Beziworld\Apaczka\Events;

use Beziworld\Apaczka\Data\Notification;

/**
 * Dispatched for every authentic push tracking notification.
 *
 * Apaczka redelivers a notification until it receives HTTP 200, so
 * listeners must be idempotent. A notification may carry no statuses.
 */
final readonly class TrackingStatusChanged
{
    public function __construct(
        public Notification $notification,
    ) {}
}
