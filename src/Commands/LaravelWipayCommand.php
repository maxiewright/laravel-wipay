<?php

namespace Maxiewright\LaravelWipay\Commands;

use Illuminate\Console\Command;

class LaravelWipayCommand extends Command
{
    public $signature = 'laravel-wipay';

    public $description = 'My command';

    public function handle(): int
    {
        $this->comment('All done');

        return self::SUCCESS;
    }
}
