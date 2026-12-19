<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Membership;
use Illuminate\Console\Command;

class UpdateMembership extends Command
{
    protected $signature = 'access:membership {user : Local numeric user ID} {action : depart or verify} {reason}';

    protected $description = 'Record a confirmed university membership change';

    public function handle(): int
    {
        $id = (string) $this->argument('user');
        $action = $this->argument('action');
        if (! ctype_digit($id) || ! ($member = User::find($id)) || ! in_array($action, ['depart', 'verify'], true) || blank($this->argument('reason'))) {
            $this->error('Provide a valid member, depart or verify, and a reason.');

            return self::FAILURE;
        }
        Membership::eligibility($member, $action === 'verify', $this->argument('reason'));
        $this->info('Membership checked.');

        return self::SUCCESS;
    }
}
