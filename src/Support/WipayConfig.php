<?php

namespace Maxiewright\LaravelWipay\Support;

class WipayConfig
{
    public function environment(): string
    {
        return (string) config('wipay.environment', 'sandbox');
    }

    public function countryCode(?string $countryCode = null): string
    {
        return strtoupper((string) ($countryCode ?: config('wipay.country_code', 'TT')));
    }

    public function currency(?string $countryCode = null, ?string $currency = null): string
    {
        if ($currency !== null && $currency !== '') {
            return strtoupper($currency);
        }

        $countryCode = $this->countryCode($countryCode);

        return strtoupper((string) config("wipay.markets.{$countryCode}.currency", config('wipay.currency', 'TTD')));
    }

    public function requestUrlFor(?string $countryCode = null): string
    {
        $countryCode = $this->countryCode($countryCode);

        return (string) (config('wipay.request_url') ?: config("wipay.markets.{$countryCode}.request_url"));
    }

    public function feeStructure(?string $feeStructure = null): string
    {
        return (string) ($feeStructure ?: config('wipay.fee_structure', 'merchant_absorb'));
    }

    public function origin(?string $origin = null): string
    {
        return (string) ($origin ?: config('wipay.origin', config('app.name', 'Laravel')));
    }
}
