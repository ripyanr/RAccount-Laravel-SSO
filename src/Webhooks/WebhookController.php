<?php

namespace ReducatesAccount\Sso\Webhooks;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use ReducatesAccount\Sso\Events\WebhookReceived;
use ReducatesAccount\Sso\Models\ReducatesAccountWebhookEvent;
use Throwable;

final class WebhookController
{
    public function __construct(
        private readonly Dispatcher $events,
    ) {}

    public function __invoke(Request $request): Response
    {
        $rawBody = $request->getContent();
        $eventId = (string) $this->header($request, 'Event-Id');

        $secrets = array_values(array_filter((array) config('reducates-account-sso.webhooks.secrets', [])));
        $verifier = new WebhookVerifier($secrets, (int) config('reducates-account-sso.webhooks.tolerance', 300));

        if ($eventId === '' || ! $verifier->verify(
            $rawBody,
            $this->header($request, 'Signature'),
            $this->header($request, 'Timestamp'),
        )) {
            // Permanent failure — acknowledge so the server stops retrying,
            // and record enough context to debug from the application log.
            Log::warning('reducates-account-sso: webhook delivery rejected (signature/timestamp/event id).', [
                'event_id' => $eventId,
            ]);

            return new Response('', 200);
        }

        $claim = ReducatesAccountWebhookEvent::query()->find($eventId);

        if ($claim !== null && $claim->processed_at !== null) {
            return new Response('', 200);
        }

        if ($claim === null) {
            try {
                $claim = ReducatesAccountWebhookEvent::query()->create([
                    'event_id' => $eventId,
                    'event_type' => (string) $this->header($request, 'Event-Type'),
                    'payload' => json_decode($rawBody, true),
                    'received_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                $claim = ReducatesAccountWebhookEvent::query()->findOrFail($eventId);
            }
        }

        $type = (string) $this->header($request, 'Event-Type');
        $payload = WebhookPayload::fromArray((array) json_decode($rawBody, true), $eventId, $type);

        try {
            $this->events->dispatch(new WebhookReceived($payload));

            $eventClass = WebhookPayload::eventClassFor($type);

            if ($eventClass !== null) {
                $this->events->dispatch(new $eventClass($payload));
            }

            $claim->forceFill(['processed_at' => now()])->save();
        } catch (Throwable $exception) {
            // Let the server retry this delivery via its retry ladder.
            report($exception);

            return new Response('', 500);
        }

        return new Response('', 200);
    }

    private function header(Request $request, string $field): ?string
    {
        return $request->header('X-Reducates-Account-'.$field);
    }
}
