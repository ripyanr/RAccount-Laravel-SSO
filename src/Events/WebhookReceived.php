<?php

namespace ReducatesAccount\Sso\Events;

use ReducatesAccount\Sso\Webhooks\WebhookPayload;

final class WebhookReceived
{
    public function __construct(
        public readonly WebhookPayload $payload,
    ) {}
}
