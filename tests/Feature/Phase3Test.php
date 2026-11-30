<?php

namespace Tests\Feature;

use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\FrontDesk;
use App\Support\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Tenant::set(1);
    }

    private function as(string $email)
    {
        return $this->actingAs(User::where('email', $email)->firstOrFail());
    }

    private function arrival(): Reservation
    {
        // Seeded: Rahul Bose, deluxe room, arriving today, no room assigned.
        return Reservation::where('status', 'confirmed')->where('check_in', today()->toDateString())->whereNull('room_id')->whereHas('roomType', fn ($q) => $q->where('slug', 'deluxe-room'))->firstOrFail();
    }

    private function freeRoom(Reservation $r): Room
    {
        return \App\Services\Availability::freeRooms($r->room_type_id, $r->check_in, $r->check_out, $r->id)->first();
    }

    private function indian(Reservation $r, array $over = []): array
    {
        return array_merge(['room_id' => $this->freeRoom($r)->id, 'name' => 'Rahul Bose', 'phone' => '9833333333', 'id_type' => 'aadhaar', 'id_number' => '1111-2222-3333'], $over);
    }

    public function test_indian_guest_check_in_needs_id_and_room(): void
    {
        $this->as('frontdesk@example.com');
        $r = $this->arrival();
        $this->post("/admin/reservations/{$r->id}/check-in", $this->indian($r, ['id_number' => '']))->assertSessionHasErrors('id_number');
        $this->assertSame('confirmed', $r->fresh()->status);

        $this->post("/admin/reservations/{$r->id}/check-in", $this->indian($r))->assertRedirect("/admin/reservations/{$r->id}");
        $r->refresh();
        $this->assertSame('checked_in', $r->status);
        $this->assertNotNull($r->room_id);
        $this->assertNull($r->form_c_status);
        $this->assertSame('1111-2222-3333', $r->guest->id_number);
    }

    public function test_foreign_guest_starts_form_c_clock_and_companions_are_saved(): void
    {
        Storage::fake('local');
        $this->as('frontdesk@example.com');
        $r = $this->arrival();
        $this->post("/admin/reservations/{$r->id}/check-in", $this->indian($r, ['is_foreign' => 1, 'nationality' => 'German']))->assertSessionHasErrors(['passport_no', 'visa_no', 'date_of_birth']);

        $payload = $this->indian($r, [
            'is_foreign' => 1, 'nationality' => 'German', 'id_type' => '', 'id_number' => '', 'passport_no' => 'C01X00T47', 'date_of_birth' => '1990-01-02',
            'visa_no' => 'V123', 'visa_expiry' => today()->addDays(30)->toDateString(), 'arrived_india_on' => today()->subDay()->toDateString(), 'arrived_from' => 'Frankfurt',
            'id_photo' => UploadedFile::fake()->image('passport.jpg'),
            'companions' => [['name' => 'Anna Weber', 'is_foreign' => '1', 'nationality' => 'German', 'id_number' => 'P99887766', 'visa_no' => 'V124', 'date_of_birth' => '1991-05-05'], ['name' => '']],
        ]);
        $this->post("/admin/reservations/{$r->id}/check-in", $payload)->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame('pending', $r->form_c_status);
        $this->assertEqualsWithDelta(now()->addHours(24)->timestamp, $r->form_c_due_at->timestamp, 5);
        $this->assertSame(1, $r->stayGuests()->count());
        $this->assertCount(2, $r->allGuests());

        // Passport scan is private: staff can open it, a visitor cannot.
        $this->assertNotNull($r->guest->id_photo_path);
        Storage::disk('local')->assertExists($r->guest->id_photo_path);
        $this->get("/admin/guests/{$r->guest_id}/file/id")->assertOk();
        $this->get('/admin/form-c')->assertOk()->assertSee('Jean Dupont')->assertSee('Mark filed');
        $this->get("/admin/reservations/{$r->id}/form-c")->assertOk()->assertSee('C01X00T47')->assertSee('Anna Weber');

        $this->post("/admin/reservations/{$r->id}/form-c", ['reference' => 'FC-2026-1'])->assertSessionHas('ok');
        $this->assertSame('filed', $r->fresh()->form_c_status);
        $this->assertSame('FC-2026-1', $r->fresh()->form_c_reference);
    }

    public function test_guest_scans_are_not_public(): void
    {
        Storage::fake('local');
        $g = Guest::first();
        $g->update(['id_photo_path' => 'guest-docs/1/x.jpg']);
        Storage::disk('local')->put('guest-docs/1/x.jpg', 'img');
        $this->get("/admin/guests/{$g->id}/file/id")->assertRedirect('/login');
        $this->as('housekeeping@example.com')->get("/admin/guests/{$g->id}/file/id")->assertForbidden();
    }

    public function test_early_arrival_blocked_until_ticked_and_blacklist_rules(): void
    {
        $this->as('frontdesk@example.com');
        $future = Reservation::where('status', 'confirmed')->where('check_in', '>', today()->toDateString())->first();
        $room = $this->freeRoom($future);
        $this->post("/admin/reservations/{$future->id}/check-in", ['room_id' => $room->id, 'name' => 'X', 'id_type' => 'pan', 'id_number' => '1'])->assertSessionHas('err');
        $this->assertSame('confirmed', $future->fresh()->status);

        $r = $this->arrival();
        $r->guest->update(['blacklisted' => true, 'blacklist_reason' => 'Unpaid dues']);
        $this->post("/admin/reservations/{$r->id}/check-in", $this->indian($r))->assertSessionHas('err');
        $this->post("/admin/reservations/{$r->id}/check-in", $this->indian($r, ['allow_blacklisted' => 1]))->assertSessionHas('err'); // front desk cannot override
        $this->assertSame('confirmed', $r->fresh()->status);
        $this->as('manager@example.com')->post("/admin/reservations/{$r->id}/check-in", $this->indian($r, ['allow_blacklisted' => 1]))->assertSessionHas('ok');
        $this->assertSame('checked_in', $r->fresh()->status);
    }

    public function test_cannot_check_into_a_busy_room(): void
    {
        $this->as('frontdesk@example.com');
        $r = $this->arrival();
        $busy = Reservation::where('status', 'checked_in')->whereHas('roomType', fn ($q) => $q->where('slug', 'deluxe-room'))->first()->room_id;
        $this->post("/admin/reservations/{$r->id}/check-in", $this->indian($r, ['room_id' => $busy]))->assertSessionHas('err');
        $this->assertSame('confirmed', $r->fresh()->status);
    }

    public function test_room_change_marks_old_room_dirty(): void
    {
        $this->as('frontdesk@example.com');
        $r = Reservation::where('status', 'checked_in')->whereHas('roomType', fn ($q) => $q->where('slug', 'standard-double'))->first();
        $old = $r->room;
        $old->update(['status' => 'clean']);
        $new = \App\Services\Availability::freeRoomsAll(today(), $r->check_out, $r->id)->where('id', '!=', $old->id)->first();
        $this->post("/admin/reservations/{$r->id}/room", ['room_id' => $new->id, 'reason' => 'AC noisy'])->assertSessionHas('ok');
        $this->assertSame($new->id, $r->fresh()->room_id);
        $this->assertSame('dirty', $old->fresh()->status);

        $other = Reservation::where('status', 'checked_in')->where('id', '!=', $r->id)->first();
        $this->post("/admin/reservations/{$r->id}/room", ['room_id' => $other->room_id])->assertSessionHas('err');
    }

    public function test_extend_stay_reprices_and_checks_availability(): void
    {
        $this->as('frontdesk@example.com');
        $r = Reservation::where('status', 'checked_in')->whereHas('roomType', fn ($q) => $q->where('slug', 'standard-double'))->first();
        $before = (float) $r->total_amount;
        $this->post("/admin/reservations/{$r->id}/dates", ['check_in' => $r->check_in->toDateString(), 'check_out' => $r->check_out->copy()->addDays(2)->toDateString()])->assertSessionHas('ok');
        $this->assertGreaterThan($before, (float) $r->fresh()->total_amount);

        // A guest in the room next door blocks nothing here, but a booking that follows in the SAME room does.
        $room = $r->fresh()->room;
        Reservation::where('id', '!=', $r->id)->where('status', 'confirmed')->whereHas('roomType', fn ($q) => $q->where('id', $r->room_type_id))->get()->each->delete();
        Reservation::create(['reference' => 'BLOCKER1', 'room_type_id' => $r->room_type_id, 'room_id' => $room->id, 'check_in' => $r->fresh()->check_out->toDateString(), 'check_out' => $r->fresh()->check_out->copy()->addDay()->toDateString(), 'status' => 'confirmed']);
        $this->post("/admin/reservations/{$r->id}/dates", ['check_in' => $r->check_in->toDateString(), 'check_out' => $r->fresh()->check_out->copy()->addDay()->toDateString()])->assertSessionHas('err');
    }

    public function test_checkout_blocks_balance_then_settles_and_invoices(): void
    {
        $this->as('frontdesk@example.com');
        $r = Reservation::where('status', 'checked_in')->whereHas('roomType', fn ($q) => $q->where('slug', 'standard-double'))->first();
        $room = $r->room;
        $stays = $r->guest->stays_count;
        $this->assertGreaterThan(0.009, $r->balance());

        $this->post("/admin/reservations/{$r->id}/check-out", [])->assertSessionHas('err');
        $this->post("/admin/reservations/{$r->id}/check-out", ['override' => 1, 'override_reason' => 'x'])->assertSessionHas('err'); // desk cannot override
        $this->assertSame('checked_in', $r->fresh()->status);

        $this->post("/admin/reservations/{$r->id}/payments", ['amount' => $r->balance(), 'method' => 'upi', 'type' => 'payment']);
        $this->post("/admin/reservations/{$r->id}/check-out", [])->assertRedirect();
        $r->refresh();
        $this->assertSame('checked_out', $r->status);
        $this->assertSame('dirty', $room->fresh()->status);
        $this->assertSame($stays + 1, $r->guest->fresh()->stays_count);
        $this->assertSame(1, $r->invoices()->where('status', 'issued')->count());
        $this->assertTrue(\App\Models\MessageLog::where('reservation_id', $r->id)->where('template', 'thank_you')->exists());
    }

    public function test_manager_override_needs_reason_and_company_credit_is_allowed(): void
    {
        $this->as('manager@example.com');
        $r = Reservation::where('status', 'checked_in')->whereHas('roomType', fn ($q) => $q->where('slug', 'standard-double'))->first();
        $this->post("/admin/reservations/{$r->id}/check-out", ['override' => 1])->assertSessionHas('err');
        $this->post("/admin/reservations/{$r->id}/check-out", ['override' => 1, 'override_reason' => 'Guest to pay by transfer tomorrow'])->assertRedirect();
        $this->assertSame('checked_out', $r->fresh()->status);
        $this->assertStringContainsString('transfer tomorrow', $r->fresh()->notes);
        $this->assertDatabaseHas('activity_logs', ['action' => 'guest.checkout_with_balance']);

        $r2 = Reservation::where('status', 'checked_in')->first();
        $r2->update(['company_id' => \App\Models\Company::first()->id]);
        FrontDesk::checkOut($r2, ['charge_to_company' => true]);
        $this->assertSame('checked_out', $r2->fresh()->status);
        $this->assertDatabaseHas('payments', ['reservation_id' => $r2->id, 'type' => 'credit', 'company_id' => $r2->company_id]);
    }

    public function test_walkin_goes_straight_to_check_in_and_pages_open(): void
    {
        $this->as('frontdesk@example.com');
        $this->post('/admin/reservations', ['room_type_id' => 1, 'check_in' => today()->toDateString(), 'check_out' => today()->addDay()->toDateString(), 'adults' => 1,
            'name' => 'Walk In', 'phone' => '9000000001', 'source' => 'walk_in', 'walkin' => 1])->assertRedirectContains('/check-in');
        foreach (['/admin/guests', '/admin/form-c', '/admin/dashboard'] as $u) {
            $this->get($u === '/admin/dashboard' ? '/admin' : $u)->assertOk();
        }
        $this->as('manager@example.com')->get('/admin/activity')->assertOk();
        $this->as('frontdesk@example.com')->get('/admin/activity')->assertForbidden();
        $this->as('housekeeping@example.com')->get('/admin/guests')->assertForbidden();
    }

    public function test_guest_profile_edit_and_merge(): void
    {
        $this->as('manager@example.com');
        $a = Guest::where('name', 'Arjun Mehta')->first();
        $dup = Guest::create(['name' => 'Arjun M', 'phone' => '9811111111x']);
        $this->get("/admin/guests/{$a->id}")->assertOk()->assertSee('Stay history');
        $this->put("/admin/guests/{$a->id}", ['name' => 'Arjun Mehta', 'vip' => 1, 'blacklisted' => 0])->assertSessionHas('ok');
        $this->assertTrue($a->fresh()->vip);
        $this->post("/admin/guests/{$dup->id}/merge", ['into' => $a->id])->assertRedirect();
        $this->assertNull(Guest::find($dup->id));
        $this->post("/admin/guests/{$a->id}/merge", ['into' => $a->id])->assertSessionHas('err');
    }

    public function test_form_c_overdue_alert_from_nightly_job(): void
    {
        $r = Reservation::where('status', 'checked_in')->first();
        $r->update(['form_c_status' => 'pending', 'form_c_due_at' => now()->addHours(2)]);
        $this->artisan('hotel:nightly')->assertSuccessful();
        $this->assertDatabaseHas('staff_notifications', ['title' => 'Form C overdue or due soon']);
    }
}
