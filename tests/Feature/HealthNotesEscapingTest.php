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
 * Health details and warnings are typed by the CLIENT in the wizard and later
 * rendered on staff-only pages (drop-in confirmation, booking detail). They
 * used to be concatenated into HTML and printed with `{!! !!}`, so a client
 * could store markup that ran in a staff browser (stored XSS).
 */
class HealthNotesEscapingTest extends TestCase
{
    use RefreshDatabase;

    private const HEALTH = '<script>alert("health")</script>';

    private const WARNING = '<img src=x onerror=alert(1)>';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StatusSeeder::class);
        $this->seed(GenderSeeder::class);
        $this->seed(KindOfPetSeeder::class);
        $this->seed(CastratedSeeder::class);

        // Not a bare Event::fake(): that also silences the hook that assigns booking codes.
        Event::fake([CheckInCompleted::class, PetDroppedIn::class, PetDroppedOut::class]);
    }

    private function bookingWithMarkupInHealth(): CheckIn
    {
        $owner = User::factory()->create(['phone' => '3158008203']);

        $pet = Pet::create([
            'name' => 'Rex',
            'birth_date' => '2020-01-01',
            'race' => 'Labrador',
            'color' => 'Golden',
            'gender_id' => Gender::first()->id,
            'kind_of_pet_id' => KindOfPet::first()->id,
            'castrated_id' => Castrated::first()->id,
            'user_id' => $owner->id,
            'health_conditions' => self::HEALTH,
            'warnings' => self::WARNING,
        ]);

        return CheckIn::create([
            'check_in' => now(),
            'pet_id' => $pet->id,
            'user_id' => $owner->id,
            'status_id' => Status::where('name', 'CHECKED_IN')->value('id'),
        ]);
    }

    private function assertNotesEscaped($response): void
    {
        $response->assertOk()
            ->assertDontSee(self::HEALTH, false)
            ->assertDontSee(self::WARNING, false)
            // The text is still shown, as text.
            ->assertSee(e(self::HEALTH), false)
            ->assertSee(e(self::WARNING), false)
            // The labels around it are still markup.
            ->assertSee('<strong>⚠️ Health:</strong>', false)
            ->assertSee('<strong>⚠️ Warnings:</strong>', false);
    }

    /** @test */
    public function the_drop_in_confirmation_escapes_health_notes(): void
    {
        $checkIn = $this->bookingWithMarkupInHealth();
        $staff = User::factory()->petStaff()->create();

        $this->assertNotesEscaped(
            $this->actingAs($staff)->get(route('drop-in.confirmation', ['phone' => $checkIn->user->phone]))
        );
    }

    /** @test */
    public function the_staff_booking_detail_escapes_health_notes(): void
    {
        $checkIn = $this->bookingWithMarkupInHealth();
        $staff = User::factory()->petStaff()->create();

        $this->assertNotesEscaped(
            $this->actingAs($staff)->get(route('petstaff.check-ins.show', $checkIn->fresh()->booking_code))
        );
    }
}
