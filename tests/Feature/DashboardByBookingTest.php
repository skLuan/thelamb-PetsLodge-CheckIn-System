<?php

namespace Tests\Feature;

use App\Events\CheckInCompleted;
use App\Events\PetDroppedIn;
use App\Events\PetDroppedOut;
use App\Models\Castrated;
use App\Models\CheckIn;
use App\Models\Gender;
use App\Models\KindOfPet;
use App\Models\Pet;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\CastratedSeeder;
use Database\Seeders\GenderSeeder;
use Database\Seeders\KindOfPetSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Plan 11 — the staff dashboard shows one card per booking in each column.
 */
class DashboardByBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StatusSeeder::class);
        $this->seed(GenderSeeder::class);
        $this->seed(KindOfPetSeeder::class);
        $this->seed(CastratedSeeder::class);

        // Not a bare Event::fake(): that would silence the booking-code hook.
        Event::fake([CheckInCompleted::class, PetDroppedIn::class, PetDroppedOut::class]);
    }

    private function checkIn(User $owner, string $petName): CheckIn
    {
        $pet = Pet::create([
            'name' => $petName,
            'birth_date' => '2020-01-01',
            'race' => 'Labrador',
            'color' => 'Golden',
            'gender_id' => Gender::first()->id,
            'kind_of_pet_id' => KindOfPet::first()->id,
            'castrated_id' => Castrated::first()->id,
            'user_id' => $owner->id,
        ]);

        return CheckIn::create([
            'check_in' => now(),
            'pet_id' => $pet->id,
            'user_id' => $owner->id,
            'status_id' => Status::where('name', 'CHECKED_IN')->value('id'),
        ]);
    }

    private function dropIn(CheckIn $checkIn): void
    {
        $checkIn->update(['status_id' => Status::where('name', 'DROPPED_IN')->value('id'), 'check_out' => now()]);
    }

    private function dashboard()
    {
        return $this->actingAs(User::factory()->petStaff()->create())->get(route('petstaff.dashboard'));
    }

    /** @test */
    public function pets_of_one_booking_share_one_card(): void
    {
        $owner = User::factory()->create(['phone' => '5550001000']);
        $rex = $this->checkIn($owner, 'Rex');
        $luna = $this->checkIn($owner, 'Luna');
        $other = $this->checkIn(User::factory()->create(['phone' => '5550002000']), 'Toby');
        $this->assertSame($rex->fresh()->booking_code, $luna->fresh()->booking_code);

        $response = $this->dashboard()->assertOk();

        $bookings = $response->viewData('checkedInBookings');
        $this->assertCount(2, $bookings);
        $this->assertEqualsCanonicalizing(
            [$rex->id, $luna->id],
            $bookings[$rex->fresh()->booking_code]->pluck('id')->all()
        );
        $this->assertSame([$other->id], $bookings[$other->fresh()->booking_code]->pluck('id')->all());

        // The code is printed once per card, not once per pet.
        $this->assertSame(1, substr_count($response->getContent(), $rex->fresh()->booking_code));
        $response->assertSee('Rex')->assertSee('Luna');
    }

    /** @test */
    public function a_mixed_state_booking_gets_a_card_in_both_columns_with_the_warning(): void
    {
        $owner = User::factory()->create(['phone' => '5550001000']);
        $rex = $this->checkIn($owner, 'Rex');
        $luna = $this->checkIn($owner, 'Luna');
        $milo = $this->checkIn($owner, 'Milo');
        $this->dropIn($rex);
        $code = $rex->fresh()->booking_code;

        $response = $this->dashboard()->assertOk();

        $this->assertSame([$rex->id], $response->viewData('droppedInBookings')[$code]->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            [$luna->id, $milo->id],
            $response->viewData('checkedInBookings')[$code]->pluck('id')->all()
        );
        $this->assertSame(2, $response->viewData('pendingCounts')[$code]);

        $this->assertSame(2, substr_count($response->getContent(), $code));
        $response->assertSee('2 pets of this check-in have not been dropped in yet');
    }

    /** @test */
    public function no_warning_once_every_pet_is_dropped_in(): void
    {
        $owner = User::factory()->create(['phone' => '5550001000']);
        $rex = $this->checkIn($owner, 'Rex');
        $luna = $this->checkIn($owner, 'Luna');
        $this->dropIn($rex);
        $this->dropIn($luna);

        $this->dashboard()
            ->assertOk()
            ->assertDontSee('not been dropped in yet');
    }

    /** @test */
    public function one_pending_pet_is_singular(): void
    {
        $owner = User::factory()->create(['phone' => '5550001000']);
        $rex = $this->checkIn($owner, 'Rex');
        $this->checkIn($owner, 'Luna');
        $this->dropIn($rex);

        $this->dashboard()->assertSee('1 pet of this check-in has not been dropped in yet');
    }
}
