<?php

namespace Maxiewright\LaravelWipay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $processed_at
 */
class WipayWebhookEvent extends Model
{
    protected $table = 'wipay_webhook_events';

    protected $primaryKey = 'id';

    protected $fillable = [
        'delivery_id',
        'event_name',
        'occurred_at',
        'transaction_id',
        'order_id',
        'credential_mode',
        'owner_type',
        'owner_id',
        'redacted_payload',
        'processed_at',
    ];

    protected $casts = [
        'redacted_payload' => 'array',
        'occurred_at' => 'datetime',
        'processed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }
}
