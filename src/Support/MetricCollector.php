<?php

namespace Maxiewright\LaravelWipay\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

class MetricCollector
{
    /**
     * Increment a named metric. Integrators may bind their own metric collector
     * into the container using the key 'wipay.metric_collector'. If present,
     * the bound object must implement an increment(string $name): void method.
     */
    public static function increment(string $name): void
    {
        $container = app();

        if ($container->bound('wipay.metric_collector')) {
            $collector = $container->make('wipay.metric_collector');

            if (is_object($collector) && method_exists($collector, 'increment')) {
                $collector->increment($name);

                return;
            }
        }

        // default lightweight implementation using cache as a counter
        $key = "wipay.metric." . $name;

        // use array cache store by default to avoid requiring additional setup
        $store = config('wipay.metrics.cache_store', 'array');

        // ensure key exists
        if (! Cache::store($store)->has($key)) {
            Cache::store($store)->put($key, 0, now()->addDay());
        }

        Cache::store($store)->increment($key);

        // also dispatch an event for optional listeners
        Event::dispatch('wipay.metric.incremented', [$name]);
    }
}
