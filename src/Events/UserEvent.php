<?php

namespace ReducatesAccount\Sso\Events;

use ReducatesAccount\Sso\Webhooks\WebhookPayload;

abstract class UserEvent
{
    public function __construct(
        public readonly WebhookPayload $payload,
    ) {}
}
