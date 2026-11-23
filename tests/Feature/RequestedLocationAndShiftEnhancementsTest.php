<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\Designation;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RequestedLocationAndShiftEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_removed_designation_and_role_fields_are_not_persisted_or_returned(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $designation = $this->actingAs($admin)->postJson('/api/admin/designations', [
            'name' => 'Flutter Developer',
            'hierarchy_level' => 'junior',
            'skills' => ['Flutter'],
        ])->assertCreated()->assertJsonMissingPath('data.hierarchy_level')->json('data');

        $this->assertFalse(Schema::hasColumn('designations', 'hierarchy_level'));
        $this->assertDatabaseHas('designations', ['id' => $designation['id'], 'name' => 'Flutter Developer']);

        $this->actingAs($admin)->postJson('/api/admin/roles', [
            'name' => 'Mobile Developer',
            'department' => 'Development',
            'status' => true,
        ])->assertCreated()->assertJsonMissingPath('data.department');

        $this->assertFalse(Schema::hasColumn('roles', 'department'));
    }

    public function test_location_apis_and_employee_location_names_label_are_returned(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $country = Country::create(['name' => 'India', 'code' => 'IN']);
        $state = State::create([
            'country_id' => $country->id, 'lgd_code' => '27', 'name' => 'Maharashtra', 'type' => 'S',
        ]);
        $city = City::create([
            'state_id' => $state->id, 'lgd_code' => '251528', 'name' => 'Pune',
        ]);
        $designation = Designation::create(['name' => 'Flutter Developer']);

        $this->actingAs($admin)->getJson('/api/admin/countries')->assertOk()->assertJsonPath('data.0.name', 'India');
        $this->actingAs($admin)->getJson("/api/admin/states?country_id={$country->id}")
            ->assertOk()->assertJsonPath('data.0.name', 'Maharashtra');
        $this->actingAs($admin)->getJson("/api/admin/cities?state_id={$state->id}")
            ->assertOk()->assertJsonPath('data.0.name', 'Pune');

        $this->actingAs($admin)->postJson('/api/admin/employees', [
            'employee_id' => 'EMP-2026-004',
            'name' => 'Test Employee',
            'mobile_number' => '9876543210',
            'email' => 'employee@example.com',
            'emergency_contact' => '9876543211',
            'address' => 'Pune',
            'designation_id' => $designation->id,
            'date_of_joining' => '2026-11-23',
            'monthly_salary' => 50000,
            'skills' => ['Flutter'],
            'country_id' => $country->id,
            'state_id' => $state->id,
            'city_id' => $city->id,
            'label' => 'Junior',
        ])->assertCreated()
            ->assertJsonPath('data.country', 'India')
            ->assertJsonPath('data.state', 'Maharashtra')
            ->assertJsonPath('data.city', 'Pune')
            ->assertJsonPath('data.label', 'Junior')
            ->assertJsonPath('data.location.city.id', $city->id);
    }

    public function test_shift_stores_breaks_and_alternate_off_pattern(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->postJson('/api/admin/shifts', [
            'name' => 'General Shift',
            'code' => 'GENERAL',
            'shift_type' => 'Fixed Shift',
            'start_time' => '09:00 AM',
            'end_time' => '06:00 PM',
            'breaks_enabled' => true,
            'breaks' => [[
                'name' => 'Lunch Break',
                'type' => 'Paid',
                'start_time' => '01:00 PM',
                'end_time' => '02:00 PM',
            ]],
            'alternate_off_enabled' => true,
            'alternate_off_day' => 'Saturday',
            'alternate_off_pattern' => '2nd_4th',
        ])->assertCreated()
            ->assertJsonPath('data.breaks.0.duration_minutes', 60)
            ->assertJsonPath('data.alternate_off.pattern', '2nd_4th')
            ->assertJsonPath('data.alternate_off.pattern_label', '2nd & 4th Week Off');
    }
}
