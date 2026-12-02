<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CreateAdminCommand extends Command
{
    protected $signature = 'portal:admin {email} {name} {--password=}';
    protected $description = 'Create (or reset) an administrator account';

    public function handle(): int
    {
        $pw = $this->option('password') ?: \Illuminate\Support\Str::password(16);
        $u = User::updateOrCreate(['email' => strtolower($this->argument('email'))], ['name' => $this->argument('name'), 'role' => 'admin', 'active' => true, 'password' => $pw, 'customer_id' => null]);
        $this->info("Administrator {$u->email} ready." . ($this->option('password') ? '' : " Password: {$pw}"));
        return self::SUCCESS;
    }
}
