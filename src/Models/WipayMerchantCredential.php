<?php

namespace Maxiewright\LaravelWipay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class WipayMerchantCredential extends Model
{
    protected $table = 'wipay_merchant_credentials';

    protected $primaryKey = 'id';

    protected $guarded = [];

    protected $casts = [
        'api_key' => 'encrypted',
        'webhook_secret' => 'encrypted',
        'enabled' => 'boolean',
        'last_verified_at' => 'datetime',
    ];

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }
}
