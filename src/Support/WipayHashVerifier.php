<?php

namespace Maxiewright\LaravelWipay\Support;

class WipayHashVerifier
{
    public function verify(string $transactionId, string $total, string $secret, string $hash): bool
    {
        foreach ($this->totalCandidates($total) as $candidate) {
            if (hash_equals(md5($transactionId.$candidate.$secret), strtolower($hash))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function totalCandidates(string $total): array
    {
        $candidates = [$total];

        if (config('wipay.hash.total_candidates', true) && is_numeric($total)) {
            $candidates[] = number_format((float) $total, 2, '.', '');
        }

        return array_values(array_unique($candidates));
    }
}
