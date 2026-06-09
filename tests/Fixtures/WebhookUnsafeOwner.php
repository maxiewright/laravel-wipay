<?php

namespace Maxiewright\LaravelWipay\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class WebhookUnsafeOwner extends Model
{
    protected $table = 'missing_webhook_owners';
}
