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

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'redacted_payload' => 'array',
        'processed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }
}
