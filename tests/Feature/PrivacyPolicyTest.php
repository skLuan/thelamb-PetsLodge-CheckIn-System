<?php

namespace Tests\Feature;

use App\Events\CheckInCompleted;
use App\Events\PetDroppedIn;
use App\Events\PetDroppedOut;
use App\Models\CheckIn;
use App\Models\PrivacyPolicy;
use App\Models\User;
use Database\Seeders\CastratedSeeder;
use Database\Seeders\GenderSeeder;
use Database\Seeders\KindOfPetSeeder;
use Database\Seeders\MomentOfDaySeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Plan 11 — versioned data-processing policy, accepted at step 6 and enforced
 * by step 5, which pins the accepted version on every row of the booking.
 */
class PrivacyPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StatusSeeder::class);
        $this->seed(GenderSeeder::class);
        $this->seed(KindOfPetSeeder::class);
        $this->seed(CastratedSeeder::class);
        $this->seed(MomentOfDaySeeder::class);

        Event::fake([CheckInCompleted::class, PetDroppedIn::class, PetDroppedOut::class]);
    }

    /** Steps 2–4 for one pet; returns the check-in id ready for step 5. */
    private function checkInUpToStep4(User $owner, string $name): int
    {
        $petId = $this->postJson('/api/checkin/step2/pet-info', [
            'user_id' => $owner->id,
            'pet_info' => ['petName' => $name, 'petType' => 'Dog', 'petBreed' => 'Beagle', 'petColor' => 'Brown'],
        ])->assertOk()->json('data.pet_id');

        $this->postJson('/api/checkin/step3/pet-health', [
            'pet_id' => $petId,
            'health_data' => ['unusualHealthBehavior' => false, 'healthBehaviors' => '', 'warnings' => ''],
            'feeding_data' => [],
            'medication_data' => [],
        ])->assertOk();

        return $this->postJson('/api/checkin/step4/checkin-data', [
            'pet_id' => $petId,
            'checkin_data' => ['pets' => []],
        ])->assertOk()->json('data.checkin_id');
    }

    private function step5(int $checkInId, array $extra)
    {
        return $this->postJson('/api/checkin/step5/extra-info', [
            'checkin_id' => $checkInId,
            'extra_data' => array_merge(['inventory' => [], 'grooming' => []], $extra),
        ]);
    }

    /** @test */
    public function the_migration_publishes_version_1(): void
    {
        $active = PrivacyPolicy::active()->first();

        $this->assertNotNull($active);
        $this->assertSame(1, $active->version);
    }

    /** @test */
    public function step_5_rejects_a_booking_without_consent(): void
    {
        $id = $this->checkInUpToStep4(User::factory()->create(), 'Rex');

        $this->step5($id, [])->assertStatus(422)->assertJson(['requiresPrivacyConsent' => true]);
        $this->step5($id, ['privacyAccepted' => false])->assertStatus(422);
        // A truthy string is not consent.
        $this->step5($id, ['privacyAccepted' => 'yes'])->assertStatus(422);

        $this->assertNull(CheckIn::find($id)->privacy_policy_id);
        Event::assertNotDispatched(CheckInCompleted::class);
    }

    /** @test */
    public function step_5_pins_the_active_version_on_every_row_of_the_booking(): void
    {
        $owner = User::factory()->create();
        $rex = $this->checkInUpToStep4($owner, 'Rex');
        $luna = $this->checkInUpToStep4($owner, 'Luna');

        $this->step5($rex, ['privacyAccepted' => true])->assertOk();
        $this->step5($luna, ['privacyAccepted' => true])->assertOk();

        $v1 = PrivacyPolicy::active()->first()->id;
        $this->assertSame($v1, CheckIn::find($rex)->privacy_policy_id);
        $this->assertSame($v1, CheckIn::find($luna)->privacy_policy_id);
    }

    /** @test */
    public function a_new_version_leaves_old_rows_pinned_to_the_version_they_accepted(): void
    {
        $first = $this->checkInUpToStep4(User::factory()->create(['phone' => '5550001111']), 'Rex');
        $this->step5($first, ['privacyAccepted' => true])->assertOk();
        $v1 = CheckIn::find($first)->privacy_policy_id;

        $staff = User::factory()->petStaff()->create();
        $this->actingAs($staff)->put(route('petstaff.privacy.update'), [
            'title' => 'Data Processing Policy',
            'content' => '<p>Version two</p><script>alert(1)</script>',
        ])->assertRedirect(route('petstaff.privacy.edit'));

        $v2 = PrivacyPolicy::active()->first();
        $this->assertSame(2, $v2->version);
        $this->assertSame('<p>Version two</p>', $v2->content);
        $this->assertFalse(PrivacyPolicy::find($v1)->is_active);

        $second = $this->checkInUpToStep4(User::factory()->create(['phone' => '5550002222']), 'Luna');
        $this->step5($second, ['privacyAccepted' => true])->assertOk();

        $this->assertSame($v1, CheckIn::find($first)->privacy_policy_id);
        $this->assertSame($v2->id, CheckIn::find($second)->privacy_policy_id);
    }

    /** @test */
    public function the_editor_is_for_pet_staff_only(): void
    {
        $this->get(route('petstaff.privacy.edit'))->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'CLIENT']))->get(route('petstaff.privacy.edit'))->assertRedirect('/');

        $this->actingAs(User::factory()->petStaff()->create())
            ->get(route('petstaff.privacy.edit'))
            ->assertOk()
            ->assertSee('Edit Data Processing Policy')
            ->assertSee(route('petstaff.privacy.update'), false);
    }

    /** @test */
    public function the_policy_is_public_as_a_page_and_as_json(): void
    {
        $this->get(route('privacy.show'))->assertOk()->assertSee('Data Processing Policy');

        $this->getJson('/api/privacy/active')
            ->assertOk()
            ->assertJson(['version' => 1, 'title' => 'Data Processing Policy']);
    }

    /** @test */
    public function the_dashboard_links_to_the_policy_editor(): void
    {
        $this->actingAs(User::factory()->petStaff()->create())
            ->get(route('petstaff.dashboard'))
            ->assertOk()
            ->assertSee(route('petstaff.privacy.edit'), false)
            ->assertSee('Edit Data Policy');
    }
}
