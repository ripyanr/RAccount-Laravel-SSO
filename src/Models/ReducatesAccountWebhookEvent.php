<?php

namespace ReducatesAccount\Sso\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $event_id
 * @property string $event_type
 * @property array<string, mixed>|null $payload
 * @property Carbon $received_at
 * @property Carbon|null $processed_at
 */
class ReducatesAccountWebhookEvent extends Model
{
    protected $table = 'reducates_account_webhook_events';

    protected $primaryKey = 'event_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'received_at' => 'datetime',
        'processed_at' => 'datetime',
    ];

    public $timestamps = false;
}
