<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase1Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function as(string $email)
    {
        return $this->actingAs(User::where('email', $email)->firstOrFail());
    }

    public function test_public_pages_open(): void
    {
        foreach (['/', '/rooms', '/offers', '/contact', '/book/deluxe-room', '/my-booking', '/login'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_guest_can_book_and_cancel(): void
    {
        $from = today()->addDays(20)->toDateString();
        $to = today()->addDays(22)->toDateString();
        $res = $this->post('/book', [
            'room_type_id' => 2, 'check_in' => $from, 'check_out' => $to, 'adults' => 2, 'children' => 0,
            'name' => 'Test Guest', 'phone' => '9000012345', 'coupon' => 'WELCOME10',
        ]);
        $r = Reservation::latest('id')->first();
        $res->assertRedirect('/booking/'.$r->reference);
        $this->assertSame('confirmed', $r->status);
        $this->assertGreaterThan(0, (float) $r->discount);

        $this->get('/my-booking?reference='.$r->reference.'&phone=9000012345')->assertSee('Cancel booking');
        $this->get('/my-booking?reference='.$r->reference.'&phone=0000')->assertSee('could not find');
        $this->post('/my-booking/'.$r->reference.'/cancel', ['phone' => '9000012345'])->assertRedirect('/my-booking');
        $this->assertSame('cancelled', $r->fresh()->status);
    }

    public function test_cannot_overbook_a_room_type(): void
    {
        // Premium suite has 2 rooms. Book both, the third must fail.
        $payload = fn ($n) => ['room_type_id' => 4, 'check_in' => today()->addDays(40)->toDateString(), 'check_out' => today()->addDays(41)->toDateString(),
            'adults' => 2, 'name' => 'G'.$n, 'phone' => '90000000'.$n];
        $this->post('/book', $payload(1));
        $this->post('/book', $payload(2));
        $this->post('/book', $payload(3))->assertSessionHas('err');
        $this->assertSame(2, Reservation::where('room_type_id', 4)->where('check_in', today()->addDays(40)->toDateString())->count());
    }

    public function test_gst_slab_by_nightly_rate(): void
    {
        $q = fn ($type) => \App\Services\Pricing::quote(\App\Models\RoomType::findOrFail($type), today()->addDays(60)->startOfWeek()->addDay(), today()->addDays(60)->startOfWeek()->addDays(2));
        \App\Support\Tenant::set(1);
        $this->assertSame(5.0, $q(2)['nightly'][0]['gst_rate']);   // 4,200 a night -> 5%
        $this->assertSame(18.0, $q(4)['nightly'][0]['gst_rate']);  // 9,000 a night -> 18%
    }

    public function test_roles_are_enforced(): void
    {
        $this->as('housekeeping@example.com')->get('/admin/reservations')->assertForbidden();
        $this->as('housekeeping@example.com')->get('/admin/r/users')->assertForbidden();
        $this->as('frontdesk@example.com')->get('/admin/reservations')->assertOk();
        $this->as('frontdesk@example.com')->get('/admin/r/coupons')->assertForbidden();
        $this->as('manager@example.com')->get('/admin/r/coupons')->assertOk();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/staff')->assertRedirect('/login');
    }

    public function test_admin_can_create_booking_and_crud(): void
    {
        $this->as('manager@example.com');
        $this->post('/admin/reservations', [
            'room_type_id' => 1, 'check_in' => today()->addDays(10)->toDateString(), 'check_out' => today()->addDays(12)->toDateString(),
            'adults' => 2, 'name' => 'Phone Guest', 'phone' => '9111100000', 'source' => 'phone',
        ])->assertRedirect();
        $this->assertDatabaseHas('reservations', ['source' => 'phone']);

        $this->post('/admin/r/coupons', ['code' => 'summer5', 'type' => 'percent', 'value' => 5, 'min_nights' => 1, 'active' => 1])->assertRedirect();
        $this->assertDatabaseHas('coupons', ['code' => 'SUMMER5']);
        $this->post('/admin/r/room-types', ['name' => 'Test Room', 'slug' => 'test-room', 'base_rate' => 1500, 'max_adults' => 2, 'max_children' => 0, 'amenities' => 'AC, TV'])->assertRedirect();
        $this->assertSame(['AC', 'TV'], \App\Models\RoomType::where('slug', 'test-room')->first()->amenities);
    }

    public function test_chart_move_checks_availability(): void
    {
        $this->as('manager@example.com');
        $res = Reservation::where('status', 'confirmed')->whereNotNull('room_id')->first();
        $busyRoom = Reservation::where('status', 'checked_in')->first()->room_id;
        $this->postJson('/admin/chart/move', ['reservation_id' => $res->id, 'room_id' => $busyRoom, 'check_in' => today()->toDateString()])->assertStatus(422);
    }
}
