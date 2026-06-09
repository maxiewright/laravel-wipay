<?php

namespace Maxiewright\LaravelWipay\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Maxiewright\LaravelWipay\Models\WipayMerchantCredential;

class WipayMerchantCredentialRepository
{
    public function __construct(private ?Model $owner = null) {}

    public function for(Model $owner): self
    {
        return new self($owner);
    }

    public function availableFor(Model $owner, ?string $environment = null, ?string $countryCode = null): bool
    {
        return $this->queryFor(
            $owner,
            $this->environment($environment),
            $this->countryCode($countryCode),
        )
            ->where('enabled', true)
            ->exists();
    }

    public function enabledCredential(?string $environment = null, ?string $countryCode = null): ?WipayMerchantCredential
    {
        $this->assertOwner();

        return $this->queryFor(
            $this->owner,
            $this->environment($environment),
            $this->countryCode($countryCode),
        )
            ->where('enabled', true)
            ->latest('updated_at')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function upsert(array $attributes): WipayMerchantCredential
    {
        $this->assertOwner();

        $environment = $this->environment($attributes['environment'] ?? null);
        $countryCode = $this->countryCode($attributes['country_code'] ?? null);

        WipayMerchantCredential::query()->updateOrCreate([
            'owner_type' => $this->owner->getMorphClass(),
            'owner_id' => $this->owner->getKey(),
            'environment' => $environment,
            'country_code' => $countryCode,
        ], [
            ...$attributes,
            'country_code' => $countryCode,
            'currency' => strtoupper((string) ($attributes['currency'] ?? config('wipay.currency', 'TTD'))),
        ]);

        return $this->queryFor($this->owner, $environment, $countryCode)->firstOrFail();
    }

    public function enable(): WipayMerchantCredential
    {
        $credential = $this->enabledCredential() ?? $this->latestCredential();
        $credential->forceFill(['enabled' => true])->save();

        return $credential->refresh();
    }

    public function disable(): WipayMerchantCredential
    {
        $credential = $this->latestCredential();
        $credential->forceFill(['enabled' => false])->save();

        return $credential->refresh();
    }

    private function latestCredential(): WipayMerchantCredential
    {
        $this->assertOwner();

        return $this->queryFor($this->owner)->latest('updated_at')->firstOrFail();
    }

    /**
     * @return Builder<WipayMerchantCredential>
     */
    private function queryFor(Model $owner, ?string $environment = null, ?string $countryCode = null): Builder
    {
        return WipayMerchantCredential::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->when($environment, fn (Builder $query) => $query->where('environment', $environment))
            ->when($countryCode, fn (Builder $query) => $query->where('country_code', strtoupper($countryCode)));
    }

    private function assertOwner(): void
    {
        if (! $this->owner instanceof Model || ! $this->owner->exists) {
            throw new LogicException('A persisted merchant owner is required.');
        }
    }

    private function environment(?string $environment = null): string
    {
        return (string) ($environment ?: config('wipay.environment', 'sandbox'));
    }

    private function countryCode(?string $countryCode = null): string
    {
        return strtoupper((string) ($countryCode ?: config('wipay.country_code', 'TT')));
    }
}
