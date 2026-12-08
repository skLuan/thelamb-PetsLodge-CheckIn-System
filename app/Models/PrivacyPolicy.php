<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A published version of the data-processing (privacy) policy — Plan 11.
 *
 * Mirrors TermsAndConditions: one active row, the rest kept as the audit trail.
 * check_ins.privacy_policy_id records which version each client accepted, so a
 * row must never be edited or deleted once published.
 */
class PrivacyPolicy extends Model
{
    protected $table = 'privacy_policies';

    protected $fillable = [
        'title',
        'content',
        'version',
        'is_active',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'version' => 'integer',
    ];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Check-ins whose owner accepted this version. */
    public function checkIns(): HasMany
    {
        return $this->hasMany(CheckIn::class);
    }

    /** Usage: `PrivacyPolicy::active()->first()` */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->latest('version');
    }

    /**
     * Publish new text as version N+1 and retire the current one.
     *
     * @param  string  $content  Already-sanitized HTML.
     */
    public static function publishNewVersion(string $content, ?User $user = null, ?string $title = null): self
    {
        return DB::transaction(function () use ($content, $user, $title) {
            $current = static::query()->lockForUpdate()->orderByDesc('version')->first();

            static::query()->where('is_active', true)->update(['is_active' => false]);

            return static::create([
                'title' => $title ?? $current?->title ?? 'Data Processing Policy',
                'content' => $content,
                'version' => ($current->version ?? 0) + 1,
                'is_active' => true,
                'updated_by' => $user?->id,
            ]);
        });
    }

    /**
     * Version 1 text, inserted by the create migration. Staff replace it from
     * /petstaff/privacy (which publishes version 2, 3, …).
     */
    public static function initialContent(): string
    {
        return <<<'HTML'
<h3>Data Processing Policy</h3>
<p>Pet Lodge &amp; Spa ("we") collects and processes the personal data you provide during check-in in order to provide pet boarding, grooming and related services.</p>
<h4>What we collect</h4>
<ul>
<li>Your name, phone number, email and address, and your emergency contact.</li>
<li>Your pet's details, health notes, feeding and medication instructions.</li>
<li>Your signature on the check-in and drop-in documents.</li>
</ul>
<h4>Why we use it</h4>
<ul>
<li>To care for your pet and contact you or your emergency contact about it.</li>
<li>To send you check-in, drop-in and pick-up notifications.</li>
<li>To keep a record of the agreements you sign.</li>
</ul>
<h4>How we protect it</h4>
<p>Your data is only available to our staff, is never sold, and is shared only with service providers we need to run the service (for example, email delivery and printing).</p>
<h4>Your rights</h4>
<p>You may ask to see, correct or delete your personal data at any time by contacting us at the front desk.</p>
HTML;
    }
}
