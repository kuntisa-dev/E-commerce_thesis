<?php

namespace App\Console\Commands;

use App\Services\Handoffs;
use Illuminate\Console\Command;

class ExpireDonations extends Command
{
    protected $signature = 'donations:expire';

    protected $description = 'Release approved copies past their pickup deadline';

    public function handle(): void
    {
        $this->info(Handoffs::expireDue().' reservations expired.');
    }
}
