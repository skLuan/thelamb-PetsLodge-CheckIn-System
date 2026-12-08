<?php

use App\Models\PrivacyPolicy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Plan 11 — versioned data-processing (privacy) policy.
     *
     * Same shape and rules as terms_and_conditions: rows are append-only,
     * publishing inserts version N+1 and flips the old one inactive.
     * check_ins.privacy_policy_id pins the version a client accepted.
     *
     * Version 1 is inserted here, not only by a seeder: production deploys run
     * `migrate` but never `db:seed`, and step 5 refuses bookings without an
     * active policy to pin.
     */
    public function up(): void
    {
        Schema::create('privacy_policies', function (Blueprint $table) {
            $table->id();
            $table->string('title')->default('Data Processing Policy');
            $table->longText('content');                    // sanitized HTML
            $table->unsignedInteger('version');             // 1, 2, 3...
            $table->boolean('is_active')->default(false);   // only one row is active
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('version');
            $table->index('is_active');
        });

        Schema::table('check_ins', function (Blueprint $table) {
            $table->foreignId('privacy_policy_id')->nullable()
                ->constrained('privacy_policies')->nullOnDelete();
        });

        DB::table('privacy_policies')->insert([
            'title' => 'Data Processing Policy',
            'content' => PrivacyPolicy::initialContent(),
            'version' => 1,
            'is_active' => true,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('check_ins', function (Blueprint $table) {
            $table->dropConstrainedForeignId('privacy_policy_id');
        });

        Schema::dropIfExists('privacy_policies');
    }
};
