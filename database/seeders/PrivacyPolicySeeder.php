<?php

namespace Database\Seeders;

use App\Models\PrivacyPolicy;
use Illuminate\Database\Seeder;

/**
 * Version 1 of the data-processing policy. The create migration already
 * inserts it; this only covers a database where that row was removed.
 */
class PrivacyPolicySeeder extends Seeder
{
    public function run(): void
    {
        if (PrivacyPolicy::exists()) {
            return;
        }

        PrivacyPolicy::create([
            'title' => 'Data Processing Policy',
            'content' => PrivacyPolicy::initialContent(),
            'version' => 1,
            'is_active' => true,
        ]);
    }
}
