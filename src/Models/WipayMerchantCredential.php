<?php

namespace Maxiewright\LaravelWipay\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $environment
 * @property string $country_code
 * @property string $currency
 * @property string $account_number
 * @property string $api_key
 * @property string|null $webhook_secret
 * @property string|null $payment_link_url
 * @property string|null $scan_to_pay_url
 * @property string $fee_structure
 * @property string|null $origin
 * @property bool $enabled
 * @property Carbon|null $last_verified_at
 */
class WipayMerchantCredential extends Model
{
    protected $table = 'wipay_merchant_credentials';

    protected $primaryKey = 'id';

    protected $fillable = [
        'environment',
        'country_code',
        'currency',
        'account_number',
        'api_key',
        'webhook_secret',
        'payment_link_url',
        'scan_to_pay_url',
        'fee_structure',
        'origin',
        'enabled',
        'last_verified_at',
    ];

    protected $hidden = [
        'api_key',
        'webhook_secret',
        'payment_link_url',
        'scan_to_pay_url',
    ];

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
