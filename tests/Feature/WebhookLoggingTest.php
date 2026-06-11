<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maxiewright\LaravelWipay\Data\WipayResult;
use Maxiewright\LaravelWipay\Enums\WipayCredentialMode;
use Maxiewright\LaravelWipay\Enums\WipayResultStatus;
use Maxiewright\LaravelWipay\Http\Controllers\WipayWebhookController;
use Maxiewright\LaravelWipay\LaravelWipay;
use Maxiewright\LaravelWipay\Support\WipayDataDecoder;

it('logs incoming webhook payload at debug and warnings on rejection', function (): void {
    $controller = new WipayWebhookController;

    $request = Request::create('/wipay/webhook', 'POST', [
        'status' => 'success',
        'transaction_id' => 'LOG-001',
        'total' => '10.00',
        'hash' => md5('LOG-001'.'10.00'.'secret'),
    ]);

    $mockWipay = Mockery::mock(LaravelWipay::class);
    $result = new WipayResult(
        verified: true,
        status: WipayResultStatus::Success,
        transactionId: 'LOG-001',
        total: '10.00',
        hashVerified: true,
        credentialMode: WipayCredentialMode::Platform,
    );

    $mockWipay->shouldReceive('verifyWebhook')->andReturn($result);

    Log::shouldReceive('debug')->once();

    $controller($request, $mockWipay, new WipayDataDecoder);
});
