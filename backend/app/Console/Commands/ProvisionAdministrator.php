<?php

namespace App\Console\Commands;

use App\Services\Access;
use Illuminate\Console\Command;

class ProvisionAdministrator extends Command
{
    protected $signature = 'access:administrator {user : Local numeric user ID}';

    protected $description = 'Provision an active account only when no active administrator exists';

    public function handle(): int
    {
        $id = (string) $this->argument('user');
        if (! ctype_digit($id) || ! Access::provision((int) $id)) {
            $this->error('An active administrator already exists or the selected member is unavailable.');

            return self::FAILURE;
        }
        $this->info('Administrator provisioned.');

        return self::SUCCESS;
    }
}
