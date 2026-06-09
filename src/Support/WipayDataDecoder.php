<?php

namespace Maxiewright\LaravelWipay\Support;

class WipayDataDecoder
{
    public function decode(mixed $data): array|string|null
    {
        if (is_array($data)) {
            return $data;
        }

        if ($data === null || trim((string) $data) === '') {
            return null;
        }

        $decoded = (string) $data;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $candidate = json_decode($decoded, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return $decoded;
            }

            if (is_array($candidate)) {
                return $candidate;
            }

            if ($candidate === null) {
                return null;
            }

            if (! is_string($candidate)) {
                return (string) $candidate;
            }

            $decoded = $candidate;
        }

        return $decoded;
    }
}
