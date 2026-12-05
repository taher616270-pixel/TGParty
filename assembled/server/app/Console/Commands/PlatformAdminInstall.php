<?php

namespace App\\Console\\Commands;

use Database\\Seeders\\PlatformAdminSeeder;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;
use Throwable;

/**
 * Creates the first panel account only. Existing accounts and passwords are never modified.
 */
class PlatformAdminInstall extends Command
{
    protected $signature = 'admin:install';

    protected $description = 'Create the first panel account without modifying existing accounts';

    public function handle(): int
    {
        try {
            $existing = DB::table('admin_users')->select('email')->first();

            if ($existing !== null) {
                $email = (string) ($existing->email ?? 'unknown');
                $this->info("ADMIN EXISTS: email={$email}");

                return self::SUCCESS;
            }

            $seeder = new PlatformAdminSeeder();
            $seeder->setCommand($this);
            $seeder->run();

            $created = DB::table('admin_users')->select('email')->first();

            if ($created === null) {
                throw new \\RuntimeException('PlatformAdminSeeder finished but admin_users is still empty.');
            }

            $email = (string) ($created->email ?? 'unknown');
            $this->info("ADMIN CREATED: email={$email}");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('ADMIN INSTALL FAILED: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
