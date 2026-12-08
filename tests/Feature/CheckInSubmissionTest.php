<?php

namespace Tests\Feature;

use App\Models\CheckIn;
use App\Models\EmergencyContact;
use App\Models\Food;
use App\Models\Item;
use App\Models\Medicine;
use App\Models\Pet;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\CastratedSeeder;
use Database\Seeders\GenderSeeder;
use Database\Seeders\KindOfPetSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The check-in submission as the wizard really sends it: step 1 once, then
 * steps 2–5 once per pet (`SubmissionManager.submitSequentialCheckIn`).
 *
 * Plan 05 Bug 3: a submission that failed half-way is retried by pressing
 * Submit again, which replays the WHOLE sequence. The draft carries no pet ids
 * for a new check-in, so a replay must not create a second row for any pet,
 * check-in, meal, medicine or item.
 *
 * This file used to test `/api/checkin/submit`, an endpoint that called a
 * method which never existed and always returned 500. It was removed.
 */
class CheckInSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StatusSeeder::class);
        $this->seed(GenderSeeder::class);
        $this->seed(KindOfPetSeeder::class);
        $this->seed(CastratedSeeder::class);

        Event::fake();
    }

    private function owner(array $overrides = []): array
    {
        return array_merge([
            'phone' => '1234567890',
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'address' => '123 Main St',
            'city' => 'Anytown',
            'zip' => '12345',
            'emergencyContactName' => 'Jane Doe',
            'emergencyContactPhone' => '0987654321',
        ], $overrides);
    }

    private function fluffy(): array
    {
        return [
            'info' => [
                'petName' => 'Fluffy',
                'petType' => 'Dog',
                'petBreed' => 'Golden Retriever',
                'petColor' => 'White',
                'petAge' => '2020-01-01',
                'petWeight' => '25',
                'petGender' => 'Male',
                'petSpayed' => 'Yes',
            ],
            'health' => ['unusualHealthBehavior' => false, 'healthBehaviors' => '', 'warnings' => 'Pulls on leash'],
            'feeding' => [['day_time' => 'morning', 'feeding_med_details' => '1 cup dry food']],
            'medication' => [['day_time' => 'evening', 'feeding_med_details' => 'Half a pill']],
        ];
    }

    private function misha(): array
    {
        return [
            'info' => ['petName' => 'Misha', 'petType' => 'Cat', 'petBreed' => 'Siamese', 'petColor' => 'Cream'],
            'health' => ['unusualHealthBehavior' => true, 'healthBehaviors' => 'Vomiting', 'warnings' => ''],
            'feeding' => [['day_time' => 'evening', 'feeding_med_details' => 'Tuna']],
            'medication' => [],
        ];
    }

    /**
     * Replays SubmissionManager.submitSequentialCheckIn() over HTTP.
     *
     * @param  int|null  $failAfterPets  Stop after this many pets, as if the next request failed.
     * @return int[] Check-in ids, one per submitted pet.
     */
    private function submit(array $owner, array $pets, array $extra = [], ?int $failAfterPets = null): array
    {
        $userId = $this->postJson('/api/checkin/step1/user-info', ['user_info' => $owner])
            ->assertOk()->json('data.user_id');

        $checkInIds = [];

        foreach ($pets as $i => $pet) {
            if ($failAfterPets !== null && $i >= $failAfterPets) {
                break;
            }

            $petId = $this->postJson('/api/checkin/step2/pet-info', [
                'user_id' => $userId,
                'pet_info' => $pet['info'],
            ])->assertOk()->json('data.pet_id');

            $this->postJson('/api/checkin/step3/pet-health', [
                'pet_id' => $petId,
                'health_data' => $pet['health'],
                'feeding_data' => $pet['feeding'],
                'medication_data' => $pet['medication'],
            ])->assertOk();

            $checkInId = $this->postJson('/api/checkin/step4/checkin-data', [
                'pet_id' => $petId,
                'checkin_data' => ['pets' => $pets],
            ])->assertOk()->json('data.checkin_id');

            $this->postJson('/api/checkin/step5/extra-info', [
                'checkin_id' => $checkInId,
                'extra_data' => [
                    'inventory' => $extra['inventory'] ?? [],
                    'grooming' => $extra['grooming'] ?? [],
                    'privacyAccepted' => true,
                ],
            ])->assertOk();

            $checkInIds[] = $checkInId;
        }

        return $checkInIds;
    }

    private function rowCounts(): array
    {
        return [
            'users' => User::count(),
            'emergency_contacts' => EmergencyContact::count(),
            'pets' => Pet::count(),
            'check_ins' => CheckIn::count(),
            'foods' => Food::count(),
            'medicines' => Medicine::count(),
            'items' => Item::count(),
            'extra_services' => DB::table('check_in_extra_service')->count(),
        ];
    }

    public function test_a_complete_check_in_is_saved_through_steps_one_to_five(): void
    {
        [$checkInId] = $this->submit($this->owner(), [$this->fluffy()], [
            'inventory' => ['Red collar'],
            'grooming' => ['bath' => true, 'nails' => false],
        ]);

        $this->assertDatabaseHas('users', ['phone' => '1234567890', 'name' => 'John Doe', 'email' => 'john@example.com', 'role' => 'CLIENT']);
        $this->assertDatabaseHas('pets', ['name' => 'Fluffy', 'race' => 'Golden Retriever', 'color' => 'White', 'warnings' => 'Pulls on leash']);

        $checkIn = CheckIn::with(['status', 'foods', 'medicines', 'items', 'extraServices'])->findOrFail($checkInId);
        $this->assertNull($checkIn->check_out);
        $this->assertSame('CHECKED_IN', $checkIn->status->name);
        $this->assertSame(['1 cup dry food'], $checkIn->foods->pluck('name')->all());
        $this->assertSame(['Half a pill'], $checkIn->medicines->pluck('name')->all());
        $this->assertSame(['Red collar'], $checkIn->items->pluck('name')->all());
        $this->assertSame(['bath'], $checkIn->extraServices->pluck('name')->all());
    }

    public function test_step_one_updates_an_existing_owner_matched_by_phone(): void
    {
        $user = User::factory()->create(['phone' => '1234567890', 'email' => 'existing@example.com']);

        [$checkInId] = $this->submit(
            $this->owner(['name' => 'Updated Name', 'email' => 'existing@example.com', 'address' => 'Updated Address']),
            [$this->fluffy()],
        );

        $this->assertSame(1, User::count());
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Updated Name', 'address' => 'Updated Address']);
        $this->assertSame($user->id, CheckIn::findOrFail($checkInId)->user_id);
    }

    public function test_resubmitting_the_same_check_in_creates_no_duplicate_rows(): void
    {
        $extra = ['inventory' => ['Red collar', 'Blanket'], 'grooming' => ['bath' => true]];

        $first = $this->submit($this->owner(), [$this->fluffy(), $this->misha()], $extra);
        $before = $this->rowCounts();

        $second = $this->submit($this->owner(), [$this->fluffy(), $this->misha()], $extra);

        $this->assertSame($before, $this->rowCounts());
        $this->assertSame($first, $second, 'A replay must land on the same check-in rows.');
    }

    public function test_retry_after_a_half_failed_multi_pet_submission_does_not_duplicate_the_first_pet(): void
    {
        // Pet 1 went through steps 2–5; the request for pet 2 failed.
        $this->submit($this->owner(), [$this->fluffy(), $this->misha()], failAfterPets: 1);

        // The client presses Submit again: the whole sequence is replayed.
        $this->submit($this->owner(), [$this->fluffy(), $this->misha()]);

        $user = User::where('phone', '1234567890')->firstOrFail();

        $this->assertSame(['Fluffy', 'Misha'], Pet::where('user_id', $user->id)->orderBy('id')->pluck('name')->all());
        $this->assertSame(2, CheckIn::openBookingOf($user->id)->count());
        $this->assertSame(2, Food::count());
    }

    public function test_a_returning_pet_without_an_open_stay_is_still_a_new_pet_row(): void
    {
        [$checkInId] = $this->submit($this->owner(), [$this->fluffy()]);

        // Last visit is over.
        CheckIn::findOrFail($checkInId)->update([
            'check_out' => now(),
            'status_id' => Status::where('name', 'CHECKED_OUT')->value('id'),
        ]);

        [$newCheckInId] = $this->submit($this->owner(), [$this->fluffy()]);

        $this->assertNotSame($checkInId, $newCheckInId);
        $this->assertSame(2, Pet::where('name', 'Fluffy')->count(), 'Unchanged behaviour: only an open stay is reused.');
    }

    public function test_a_pet_of_another_owner_is_never_reused(): void
    {
        $this->submit($this->owner(), [$this->fluffy()]);
        $this->submit($this->owner(['phone' => '5550001111', 'email' => 'other@example.com']), [$this->fluffy()]);

        $this->assertSame(2, Pet::where('name', 'Fluffy')->count());
        $this->assertSame(2, CheckIn::count());
    }

    public function test_the_removed_legacy_submit_endpoint_is_gone(): void
    {
        $this->postJson('/api/checkin/submit', ['checkin_data' => []])->assertNotFound();
    }
}
