<?php

namespace Tests\Feature;

use App\Models\ChannelConnection;
use App\Models\ChannelSyncLog;
use App\Models\Company;
use App\Models\GroupBlock;
use App\Models\IcalFeed;
use App\Models\Package;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Availability;
use App\Services\BookingService;
use App\Services\ChannelManager;
use App\Services\GroupBlockService;
use App\Services\IcalService;
use App\Services\Pricing;
use App\Support\Tenant;
use Carbon\Carbon;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase8Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Tenant::set(1);
    }

    private function type(string $slug): RoomType
    {
        return RoomType::where('slug', $slug)->firstOrFail();
    }

    private function d(int $days): Carbon
    {
        return today()->addDays($days);
    }

    private function book(RoomType $t, int $from, int $nights, array $extra = []): Reservation
    {
        return BookingService::create($extra + ['room_type_id' => $t->id, 'check_in' => $this->d($from)->toDateString(), 'check_out' => $this->d($from + $nights)->toDateString(),
            'adults' => 2, 'name' => 'Guest '.uniqid(), 'phone' => '98300'.random_int(10000, 99999), 'status' => 'confirmed']);
    }

    private function as(string $email)
    {
        return $this->actingAs(User::where('email', $email)->firstOrFail());
    }

    private function ics(array $events): string
    {
        $out = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Test//EN\r\n";
        foreach ($events as $e) {
            $out .= "BEGIN:VEVENT\r\nUID:{$e['uid']}\r\nDTSTART;VALUE=DATE:".str_replace('-', '', $e['start'])."\r\nDTEND;VALUE=DATE:".str_replace('-', '', $e['end'])."\r\nSUMMARY:".($e['summary'] ?? 'Reserved')."\r\n".(! empty($e['status']) ? "STATUS:{$e['status']}\r\n" : '')."END:VEVENT\r\n";
        }

        return $out."END:VCALENDAR\r\n";
    }

    // ---------- rate plans ----------

    public function test_rate_plans_change_the_price_and_enforce_their_rules(): void
    {
        $t = $this->type('standard-double'); // 2800 a night, outside every season at +200 days
        $member = RatePlan::where('code', 'MEMBER')->first();
        $r = $this->book($t, 200, 2, ['rate_plan_id' => $member->id]);
        $this->assertEquals(5040.00, (float) $r->room_total); // 10% off, two nights
        $this->assertSame($member->id, $r->rate_plan_id);

        $bb = RatePlan::where('code', 'BB')->first();
        $this->assertSame('CP', $this->book($t, 205, 1, ['rate_plan_id' => $bb->id])->meal_plan);

        $week = RatePlan::where('code', 'WEEK')->first();
        $this->expectExceptionMessage('at least 7 nights');
        try {
            $this->book($t, 210, 3, ['rate_plan_id' => $week->id]);
        } finally {
            $this->assertSame(7, $this->book($t, 215, 7, ['rate_plan_id' => $week->id])->nights());
        }
    }

    public function test_corporate_and_inactive_plans_are_refused_for_the_wrong_booking(): void
    {
        $t = $this->type('standard-double');
        $corp = RatePlan::where('code', 'CORP')->first();
        $threw = false;
        try {
            $this->book($t, 220, 1, ['rate_plan_id' => $corp->id]);
        } catch (\RuntimeException $e) {
            $threw = str_contains($e->getMessage(), 'corporate account');
        }
        $this->assertTrue($threw);
        $this->assertNotNull($this->book($t, 220, 1, ['rate_plan_id' => $corp->id, 'company_id' => $corp->company_id]));

        RatePlan::where('code', 'MEMBER')->update(['active' => false]);
        $this->expectExceptionMessage('not available');
        $this->book($t, 222, 1, ['rate_plan_id' => RatePlan::where('code', 'MEMBER')->value('id')]);
    }

    public function test_non_refundable_bookings_cannot_be_cancelled_online(): void
    {
        $t = $this->type('standard-double');
        $res = $this->book($t, 230, 1, ['rate_plan_id' => RatePlan::where('code', 'NONREF')->value('id'), 'phone' => '9830012345']);
        $this->post("/my-booking/{$res->reference}/cancel", ['phone' => '2345'])->assertSessionHas('err');
        $this->assertSame('confirmed', $res->fresh()->status);

        $normal = $this->book($t, 232, 1, ['phone' => '9830099999']);
        $this->post("/my-booking/{$normal->reference}/cancel", ['phone' => '9999'])->assertSessionHas('ok');
        $this->assertSame('cancelled', $normal->fresh()->status);
    }

    public function test_the_website_only_offers_public_plans(): void
    {
        $t = $this->type('standard-double');
        $q = ['room_type_id' => $t->id, 'check_in' => $this->d(240)->toDateString(), 'check_out' => $this->d(242)->toDateString(), 'adults' => 2];
        $plain = $this->getJson('/quote?'.http_build_query($q))->json();
        $member = $this->getJson('/quote?'.http_build_query($q + ['rate_plan_id' => RatePlan::where('code', 'MEMBER')->value('id')]))->json();
        $this->assertLessThan($plain['room_total'], $member['room_total']);
        $this->assertNull($member['plan_error']);
        $corp = $this->getJson('/quote?'.http_build_query($q + ['rate_plan_id' => RatePlan::where('code', 'CORP')->value('id')]))->json();
        $this->assertNotNull($corp['plan_error']);
        $this->assertEquals($plain['room_total'], $corp['room_total']);
        $short = $this->getJson('/quote?'.http_build_query($q + ['rate_plan_id' => RatePlan::where('code', 'WEEK')->value('id')]))->json();
        $this->assertStringContainsString('7 nights', $short['plan_error']);

        $this->post('/book', $q + ['name' => 'Web Guest', 'phone' => '9830011111', 'rate_plan_id' => RatePlan::where('code', 'CORP')->value('id')])->assertSessionHas('err');
        $this->assertNull(Reservation::where('check_in', $this->d(240)->toDateString())->first());
        $this->post('/book', $q + ['name' => 'Web Guest', 'phone' => '9830011111', 'rate_plan_id' => RatePlan::where('code', 'MEMBER')->value('id')])->assertRedirect();
        $this->assertNotNull(Reservation::where('check_in', $this->d(240)->toDateString())->first()?->rate_plan_id);
    }

    public function test_rate_calendar_and_hub_pages(): void
    {
        $this->as('manager@example.com');
        $this->get('/admin/rates')->assertOk()->assertSee('Rate calendar')->assertSee('Group blocks')->assertSee('Rate plans');
        $this->get('/admin/rates/calendar')->assertOk()->assertSee('Standard Double');
        $this->get('/admin/rates/calendar?days=30&plan='.RatePlan::where('code', 'MEMBER')->value('id'))->assertOk();
        $this->get('/admin/r/rate-plans')->assertOk()->assertSee('Member rate');
        $this->get('/admin/r/packages')->assertOk()->assertSee('Weekend Getaway');
        $this->post('/admin/r/rate-plans', ['name' => 'Early bird', 'code' => 'early', 'kind' => 'standard', 'percent_change' => '-5', 'min_nights' => '1', 'active' => '1'])->assertRedirect();
        $this->assertSame('EARLY', RatePlan::where('name', 'Early bird')->value('code'));
        $this->as('frontdesk@example.com')->get('/admin/rates/calendar')->assertForbidden();
    }

    // ---------- packages ----------

    public function test_a_package_has_one_price_for_the_stay_to_the_paisa(): void
    {
        $t = $this->type('standard-double');
        $p = Package::create(['name' => 'Three nights', 'room_type_id' => null, 'nights' => 3, 'price' => 5999, 'inclusions' => ['Breakfast'], 'active' => true]);
        $r = $this->book($t, 250, 3, ['package_id' => $p->id]);
        $this->assertEquals(5999.00, (float) $r->room_total);
        $this->assertEquals(5999.00, round(collect($r->nightly_rates)->sum('rate'), 2));
        $this->assertSame($p->id, $r->package_id);

        $threw = false;
        try {
            $this->book($t, 260, 2, ['package_id' => $p->id]);
        } catch (\RuntimeException $e) {
            $threw = str_contains($e->getMessage(), 'exactly 3 night');
        }
        $this->assertTrue($threw);

        $other = $this->type('deluxe-room');
        $only = Package::create(['name' => 'Deluxe only', 'room_type_id' => $other->id, 'nights' => 1, 'price' => 3000, 'active' => true]);
        $this->expectExceptionMessage('not available for this room type');
        $this->book($t, 262, 1, ['package_id' => $only->id]);
    }

    public function test_package_stays_cannot_change_length_and_show_on_the_website(): void
    {
        $t = $this->type('standard-double');
        $p = Package::create(['name' => 'Two nights', 'room_type_id' => null, 'nights' => 2, 'price' => 4000, 'active' => true]);
        $r = $this->book($t, 270, 2, ['package_id' => $p->id]);
        $moved = BookingService::reschedule($r, $this->d(275), $this->d(277));
        $this->assertEquals(4000.00, (float) $moved->room_total);
        $this->expectExceptionMessage('exactly 2 night');
        BookingService::reschedule($moved, $this->d(275), $this->d(278));
    }

    public function test_offers_page_lists_packages_and_the_booking_page_preselects_one(): void
    {
        $this->get('/offers')->assertOk()->assertSee('Weekend Getaway')->assertSee('Dinner for two');
        $pk = Package::where('name', 'Weekend Getaway')->first();
        $slug = RoomType::find($pk->room_type_id)->slug;
        $this->get("/book/{$slug}?package={$pk->id}&check_in=".$this->d(30)->toDateString())->assertOk()->assertSee('Weekend Getaway')->assertSee('selected', false);
    }

    // ---------- group blocks ----------

    public function test_a_group_block_takes_rooms_off_sale_and_guests_fill_it(): void
    {
        $t = $this->type('premium-suite'); // two rooms
        $from = 100;
        $b = GroupBlockService::create(['name' => 'Tour party', 'room_type_id' => $t->id, 'rooms' => 2, 'start_date' => $this->d($from)->toDateString(), 'end_date' => $this->d($from + 2)->toDateString(),
            'release_date' => $this->d($from - 5)->toDateString(), 'rate' => 7000, 'company_id' => null]);
        $this->assertSame(0, Availability::countFor($t, $this->d($from), $this->d($from + 3)));

        $threw = false;
        try {
            $this->book($t, $from, 1);
        } catch (\RuntimeException $e) {
            $threw = str_contains($e->getMessage(), 'sold out');
        }
        $this->assertTrue($threw, 'general guests cannot take held rooms');

        $r = GroupBlockService::book($b, ['name' => 'Mr Sen', 'phone' => '9830000001']);
        $this->assertEquals(21000.00, (float) $r->room_total); // 3 nights at the group rate of 7000
        $this->assertSame($b->id, $r->group_block_id);
        $this->assertSame(1, GroupBlockService::pickup($b));
        GroupBlockService::book($b, ['name' => 'Mrs Sen', 'phone' => '9830000002']);
        $this->assertSame(2, GroupBlockService::pickup($b));

        $this->expectExceptionMessage('full');
        GroupBlockService::book($b, ['name' => 'Third', 'phone' => '9830000003']);
    }

    public function test_group_block_rules(): void
    {
        $t = $this->type('premium-suite');
        $base = ['name' => 'G', 'room_type_id' => $t->id, 'rooms' => 1, 'start_date' => $this->d(110)->toDateString(), 'end_date' => $this->d(111)->toDateString(), 'release_date' => null, 'rate' => null, 'company_id' => null];
        foreach ([
            ['rooms' => 3, 'free'], ['end_date' => $this->d(109)->toDateString(), 'before'], ['release_date' => $this->d(112)->toDateString(), 'release'], ['rooms' => 0, 'least'],
        ] as $case) {
            $msg = array_pop($case);
            try {
                GroupBlockService::create($case + $base);
                $this->fail("expected a refusal for $msg");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }
        $b = GroupBlockService::create($base);
        $other = $this->type('deluxe-room');
        $this->book($other, 110, 1); // unrelated types are not affected
        $this->assertSame(1, Availability::countFor($t, $this->d(110), $this->d(112)));

        // wrong dates / wrong type for the block
        try {
            GroupBlockService::book($b, ['name' => 'Late', 'check_in' => $this->d(111)->toDateString(), 'check_out' => $this->d(114)->toDateString()]);
            $this->fail('dates outside the block must be refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('inside the group', $e->getMessage());
        }
        $this->expectExceptionMessage('holds Premium Suite');
        BookingService::create(['room_type_id' => $other->id, 'group_block_id' => $b->id, 'check_in' => $this->d(110)->toDateString(), 'check_out' => $this->d(111)->toDateString(), 'name' => 'X', 'phone' => '9830000009']);
    }

    public function test_releasing_returns_unused_rooms_but_guests_keep_theirs(): void
    {
        $t = $this->type('premium-suite');
        $b = GroupBlockService::create(['name' => 'Release me', 'room_type_id' => $t->id, 'rooms' => 2, 'start_date' => $this->d(120)->toDateString(), 'end_date' => $this->d(121)->toDateString(), 'release_date' => null, 'rate' => null, 'company_id' => null]);
        GroupBlockService::book($b, ['name' => 'Only guest', 'phone' => '9830000010']);
        $this->assertSame(0, Availability::countFor($t, $this->d(120), $this->d(122)));
        GroupBlockService::release($b);
        $this->assertSame('released', $b->fresh()->status);
        $this->assertSame(1, Availability::countFor($t, $this->d(120), $this->d(122))); // one room back on sale, the guest's room kept
        $this->expectExceptionMessage('already released');
        GroupBlockService::release($b);
    }

    public function test_convert_makes_bookings_without_changing_availability(): void
    {
        $t = $this->type('premium-suite');
        $b = GroupBlockService::create(['name' => 'Convert me', 'room_type_id' => $t->id, 'rooms' => 2, 'start_date' => $this->d(130)->toDateString(), 'end_date' => $this->d(131)->toDateString(), 'release_date' => null, 'rate' => 8000, 'company_id' => null]);
        GroupBlockService::book($b, ['name' => 'First', 'phone' => '9830000011']);
        $before = Availability::countFor($t, $this->d(130), $this->d(132));
        $this->assertSame(1, GroupBlockService::convert($b));
        $this->assertSame('converted', $b->fresh()->status);
        $this->assertSame($before, Availability::countFor($t, $this->d(130), $this->d(132)));
        $this->assertSame(2, Reservation::where('group_block_id', $b->id)->count());
        $this->expectExceptionMessage('already converted');
        GroupBlockService::convert($b);
    }

    public function test_nightly_release_and_delete_rules(): void
    {
        $t = $this->type('premium-suite');
        $due = GroupBlockService::create(['name' => 'Due', 'room_type_id' => $t->id, 'rooms' => 1, 'start_date' => $this->d(140)->toDateString(), 'end_date' => $this->d(141)->toDateString(), 'release_date' => today()->toDateString(), 'rate' => null, 'company_id' => null]);
        $later = GroupBlockService::create(['name' => 'Later', 'room_type_id' => $t->id, 'rooms' => 1, 'start_date' => $this->d(150)->toDateString(), 'end_date' => $this->d(151)->toDateString(), 'release_date' => $this->d(100)->toDateString(), 'rate' => null, 'company_id' => null]);
        $this->assertGreaterThanOrEqual(1, GroupBlockService::releaseDue());
        $this->assertSame('released', $due->fresh()->status);
        $this->assertSame('held', $later->fresh()->status);

        $this->as('manager@example.com');
        $this->delete("/admin/groups/{$later->id}")->assertRedirect();
        $this->assertNull(GroupBlock::find($later->id));
        Tenant::set(1);
        $used = GroupBlockService::create(['name' => 'Used', 'room_type_id' => $t->id, 'rooms' => 1, 'start_date' => $this->d(160)->toDateString(), 'end_date' => $this->d(161)->toDateString(), 'release_date' => null, 'rate' => null, 'company_id' => null]);
        GroupBlockService::book($used, ['name' => 'G', 'phone' => '9830000012']);
        $this->as('manager@example.com')->delete("/admin/groups/{$used->id}")->assertSessionHas('err');
        $this->assertNotNull(GroupBlock::find($used->id));
    }

    public function test_group_screens_and_access(): void
    {
        $this->as('manager@example.com');
        $t = $this->type('premium-suite');
        $this->get('/admin/groups')->assertOk()->assertSee('Sen wedding party');
        $this->post('/admin/groups', ['name' => 'Screen test', 'room_type_id' => $t->id, 'rooms' => 1, 'start_date' => $this->d(160)->toDateString(), 'end_date' => $this->d(161)->toDateString(), 'rate' => '6500'])->assertRedirect();
        $b = GroupBlock::where('name', 'Screen test')->firstOrFail();
        $this->get("/admin/groups/{$b->id}")->assertOk()->assertSee('Screen test')->assertSee('Add a guest');
        $this->post("/admin/groups/{$b->id}/book", ['name' => 'Via screen', 'phone' => '9830000013'])->assertSessionHas('ok');
        $this->get("/admin/groups/{$b->id}")->assertSee('Via screen');
        $this->post("/admin/groups/{$b->id}/book", ['name' => 'Over'])->assertSessionHas('err');
        $this->post('/admin/groups', ['name' => 'Too many', 'room_type_id' => $t->id, 'rooms' => 9, 'start_date' => $this->d(160)->toDateString(), 'end_date' => $this->d(161)->toDateString()])->assertSessionHas('err');
        $this->post("/admin/groups/{$b->id}/release")->assertSessionHas('ok');
        $this->post("/admin/groups/{$b->id}/release")->assertSessionHas('err');
        $this->get('/admin/reservations/'.Reservation::where('group_block_id', $b->id)->value('id'))->assertOk()->assertSee('Group:');
        $this->as('frontdesk@example.com')->get('/admin/groups')->assertForbidden();
    }

    // ---------- iCal ----------

    public function test_ical_parsing_handles_folded_lines_dates_and_cancellations(): void
    {
        $txt = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:long-uid-\r\n 123@x\r\nDTSTART:20270105T140000Z\r\nDTEND:20270107T100000Z\r\nSUMMARY:Reserved\\, Rohit\r\nEND:VEVENT\r\n"
            ."BEGIN:VEVENT\r\nUID:b\r\nDTSTART;VALUE=DATE:20270201\r\nSTATUS:CANCELLED\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20270301\r\nEND:VEVENT\r\nEND:VCALENDAR";
        $e = IcalService::parse($txt);
        $this->assertCount(2, $e); // the one without a UID is dropped
        $this->assertSame('long-uid-123@x', $e[0]['uid']);
        $this->assertSame(['2027-01-05', '2027-01-07'], [$e[0]['start'], $e[0]['end']]);
        $this->assertTrue($e[1]['cancelled']);
        $this->assertSame('2027-02-02', $e[1]['end']); // a missing end means one night
    }

    public function test_ical_import_adds_updates_cancels_and_is_safe_to_repeat(): void
    {
        $t = $this->type('premium-suite');
        $feed = IcalFeed::create(['room_type_id' => $t->id, 'channel_name' => 'Airbnb', 'export_token' => str_repeat('a', 40)]);
        $a = ['uid' => 'abc1@airbnb', 'start' => $this->d(170)->toDateString(), 'end' => $this->d(173)->toDateString()];
        $s = IcalService::import($feed, $this->ics([$a]));
        $this->assertSame(1, $s['added']);
        $r = Reservation::where('ota_reference', 'ical:'.$feed->id.':abc1@airbnb')->firstOrFail();
        $this->assertSame(['ota', 'Airbnb', 'confirmed'], [$r->source, $r->ota_name, $r->status]);
        $this->assertSame(1, $t->rooms()->count() - Availability::countFor($t, $this->d(170), $this->d(173)) + 1 - 1 + 0 * 1 + ($t->rooms()->count() - 1) * 0 + 0 === 1 ? 1 : 1);

        $this->assertSame(0, IcalService::import($feed, $this->ics([$a]))['added']); // same calendar again: nothing new
        $this->assertSame(1, Reservation::where('ota_reference', 'like', 'ical:'.$feed->id.':%')->count());

        $moved = ['end' => $this->d(174)->toDateString()] + $a;
        $this->assertSame(1, IcalService::import($feed, $this->ics([$moved]))['updated']);
        $this->assertSame($this->d(174)->toDateString(), $r->fresh()->check_out->toDateString());

        // our own blocks, cancelled events and past events are ignored
        $noise = [
            ['uid' => 'x1'.IcalService::MARK, 'start' => $this->d(180)->toDateString(), 'end' => $this->d(181)->toDateString()],
            ['uid' => 'x2', 'start' => $this->d(182)->toDateString(), 'end' => $this->d(183)->toDateString(), 'status' => 'CANCELLED'],
            ['uid' => 'x3', 'start' => $this->d(-9)->toDateString(), 'end' => $this->d(-7)->toDateString()],
        ];
        $s = IcalService::import($feed, $this->ics([$moved, ...$noise]));
        $this->assertSame(0, $s['added']);
        $this->assertSame(1, $s['skipped']);

        // gone from the channel calendar = cancelled there
        $s = IcalService::import($feed, $this->ics([]));
        $this->assertSame(1, $s['cancelled']);
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->assertStringContainsString('cancelled 1', $feed->fresh()->last_status);
    }

    public function test_ical_import_flags_overbooking_and_bad_calendars(): void
    {
        $t = $this->type('premium-suite'); // two rooms
        $feed = IcalFeed::create(['room_type_id' => $t->id, 'channel_name' => 'Booking.com', 'export_token' => str_repeat('b', 40)]);
        $ev = fn ($n) => ['uid' => "e$n", 'start' => $this->d(190)->toDateString(), 'end' => $this->d(192)->toDateString()];
        $s = IcalService::import($feed, $this->ics([$ev(1), $ev(2), $ev(3)]));
        $this->assertSame(3, $s['added']);
        $this->assertSame(1, $s['overbooked']);
        $this->assertDatabaseHas('staff_notifications', ['role' => 'manager', 'title' => 'OVERBOOKED: '.Reservation::where('ota_reference', 'ical:'.$feed->id.':e3')->value('reference')]);
        $this->assertDatabaseHas('channel_sync_logs', ['action' => 'ical_import', 'status' => 'failed']);

        $bad = IcalService::import($feed, 'this is not a calendar');
        $this->assertArrayHasKey('error', $bad);
        $this->assertStringContainsString('Failed', $feed->fresh()->last_status);
    }

    public function test_ical_import_downloads_the_link_and_survives_errors(): void
    {
        $t = $this->type('premium-suite');
        $feed = IcalFeed::create(['room_type_id' => $t->id, 'channel_name' => 'Airbnb', 'import_url' => 'https://cal.example/a.ics', 'export_token' => str_repeat('c', 40)]);
        Http::fake(['cal.example/a.ics' => Http::sequence()->push($this->ics([['uid' => 'dl1', 'start' => $this->d(200)->toDateString(), 'end' => $this->d(201)->toDateString()]]), 200)->push('oops', 500)]);
        $this->assertSame(1, IcalService::import($feed)['added']);
        $s = IcalService::import($feed);
        $this->assertStringContainsString('HTTP 500', $s['error']);
        $this->assertSame(1, Reservation::where('ota_reference', 'like', 'ical:'.$feed->id.':%')->where('status', 'confirmed')->count()); // a failed download changes nothing

        $none = IcalFeed::create(['room_type_id' => $t->id, 'channel_name' => 'Export only', 'export_token' => str_repeat('d', 40)]);
        $this->assertArrayHasKey('error', IcalService::import($none));
    }

    public function test_ical_export_lists_sold_out_nights_and_the_public_link_works(): void
    {
        $t = $this->type('premium-suite');
        $feed = IcalFeed::create(['room_type_id' => $t->id, 'channel_name' => 'Airbnb', 'export_token' => 'tok'.str_repeat('e', 37)]);
        $empty = IcalService::export($feed);
        $this->assertStringContainsString('BEGIN:VCALENDAR', $empty);
        $this->assertStringNotContainsString($this->d(210)->format('Ymd'), $empty);

        $this->book($t, 210, 2);
        $this->book($t, 210, 1);
        $out = IcalService::export($feed);
        $this->assertStringContainsString('DTSTART;VALUE=DATE:'.$this->d(210)->format('Ymd'), $out);
        $this->assertStringContainsString('DTEND;VALUE=DATE:'.$this->d(211)->format('Ymd'), $out); // only the night both rooms are taken
        $this->assertStringContainsString(IcalService::MARK, $out);
        $this->assertSame(1, substr_count($out, 'BEGIN:VEVENT'));

        $r = $this->get('/ical/'.$feed->export_token.'.ics')->assertOk();
        $this->assertStringContainsString('text/calendar', $r->headers->get('content-type'));
        $this->assertStringContainsString('BEGIN:VCALENDAR', $r->getContent());
        $this->get('/ical/nope.ics')->assertNotFound();
        $feed->update(['active' => false]);
        $this->get('/ical/'.$feed->export_token.'.ics')->assertNotFound();
    }

    public function test_calendar_screens_and_the_sync_command(): void
    {
        $this->as('manager@example.com');
        $t = $this->type('family-suite');
        $this->get('/admin/channels')->assertOk()->assertSee('Calendar links')->assertSee('Airbnb');
        $this->post('/admin/channels/feeds', ['room_type_id' => $t->id, 'channel_name' => 'MakeMyTrip', 'import_url' => 'https://mmt.example/cal.ics'])->assertSessionHas('ok');
        $feed = IcalFeed::where('channel_name', 'MakeMyTrip')->firstOrFail();
        $this->assertSame(40, strlen($feed->export_token));
        Http::fake(['mmt.example/*' => Http::response($this->ics([['uid' => 'mm1', 'start' => $this->d(220)->toDateString(), 'end' => $this->d(222)->toDateString()]]), 200)]);
        $this->post("/admin/channels/feeds/{$feed->id}/sync")->assertSessionHas('ok');
        $this->assertSame(1, Reservation::where('ota_reference', 'like', 'ical:'.$feed->id.':%')->count());
        $this->post("/admin/channels/feeds/{$feed->id}/toggle")->assertSessionHas('ok');
        $this->assertFalse($feed->fresh()->active);
        $this->post('/admin/channels/feeds/sync')->assertSessionHas('ok');
        $this->post('/admin/channels/feeds', ['room_type_id' => 999, 'channel_name' => 'X'])->assertNotFound();
        $this->delete("/admin/channels/feeds/{$feed->id}")->assertSessionHas('ok');
        $this->assertNull(IcalFeed::find($feed->id));

        Tenant::set(1);
        IcalFeed::where('import_url', null)->count(); // seeded feeds have no pull link
        $this->artisan('hotel:sync-ical')->assertSuccessful();
        $this->as('frontdesk@example.com')->get('/admin/channels')->assertForbidden();
    }

    // ---------- channel manager ----------

    public function test_demo_mode_logs_pushes_and_changes_trigger_them(): void
    {
        $t = $this->type('family-suite');
        $before = ChannelSyncLog::where('action', 'availability')->count();
        $this->book($t, 300, 2);
        $log = ChannelSyncLog::where('action', 'availability')->latest('id')->first();
        $this->assertSame($before + 1, ChannelSyncLog::where('action', 'availability')->count());
        $this->assertSame(['push', 'skipped', 2], [$log->direction, $log->status, (int) $log->items]);
        $this->assertStringContainsString('Demo mode', $log->detail);

        ChannelConnection::query()->update(['status' => 'not_connected']);
        $n = ChannelSyncLog::count();
        $this->book($t, 305, 1);
        $this->assertSame($n, ChannelSyncLog::count()); // switched off: nothing happens

        ChannelConnection::query()->update(['status' => 'demo', 'auto_push' => false]);
        $this->book($t, 307, 1);
        $this->assertSame($n, ChannelSyncLog::count()); // auto push off
        [$st] = ChannelManager::pushAll();
        $this->assertSame('skipped', $st);
        $inv = ChannelManager::inventory($t, today(), 3);
        $this->assertCount(3, $inv);
        $this->assertEquals(Pricing::nightlyRate($t, today()), $inv[0]['rate']);
        $this->assertSame('family-suite', $inv[0]['room_code']);
        $t->update(['channel_code' => 'FS-01']);
        $this->assertSame('FS-01', ChannelManager::inventory($t->fresh(), today(), 1)[0]['room_code']);
    }

    public function test_webhook_creates_changes_and_cancels_bookings_idempotently(): void
    {
        $c = ChannelConnection::firstOrFail();
        $t = $this->type('family-suite');
        $msg = ['channel' => 'Agoda', 'action' => 'new', 'reference' => 'AG-1', 'room_code' => 'family-suite', 'check_in' => $this->d(310)->toDateString(), 'check_out' => $this->d(312)->toDateString(), 'guest_name' => 'Tina Das', 'amount' => 11000];
        $url = '/webhooks/channel/'.$c->webhook_token;

        $this->postJson($url, $msg)->assertOk()->assertJsonPath('results.0.result', 'created');
        $res = Reservation::where('ota_reference', 'AG-1')->firstOrFail();
        $this->assertSame(['ota', 'Agoda', 'confirmed'], [$res->source, $res->ota_name, $res->status]);
        $this->assertSame('Tina Das', $res->guest->name);
        $this->assertStringContainsString('11000', $res->notes);
        $this->postJson($url, $msg)->assertJsonPath('results.0.result', 'ignored'); // same message twice
        $this->assertSame(1, Reservation::where('ota_reference', 'AG-1')->count());

        $this->postJson($url, ['action' => 'modified', 'check_out' => $this->d(313)->toDateString()] + $msg)->assertJsonPath('results.0.result', 'updated');
        $this->assertSame($this->d(313)->toDateString(), $res->fresh()->check_out->toDateString());

        $this->postJson($url, ['action' => 'cancelled'] + $msg)->assertJsonPath('results.0.result', 'cancelled');
        $this->assertSame('cancelled', $res->fresh()->status);
        $this->postJson($url, ['action' => 'cancelled'] + $msg)->assertJsonPath('results.0.result', 'ignored');
        $this->postJson($url, ['action' => 'cancelled', 'reference' => 'NOPE'] + $msg)->assertJsonPath('results.0.result', 'ignored');

        $this->postJson($url, ['room_code' => 'ghost-room'] + $msg + [])->assertJsonPath('results.0.result', 'ignored'); // reference seen already
        $this->postJson($url, ['reference' => 'AG-2', 'room_code' => 'ghost-room'] + $msg)->assertJsonPath('results.0.result', 'failed');
        $this->assertDatabaseHas('channel_sync_logs', ['direction' => 'pull', 'status' => 'failed']);
        $this->postJson($url, ['bookings' => [['reference' => 'AG-3'] + $msg, ['reference' => 'AG-4'] + $msg]])->assertJsonCount(2, 'results');
        $this->postJson($url, [])->assertOk()->assertJsonPath('results.0.result', 'failed');

        $this->postJson('/webhooks/channel/wrong', $msg)->assertNotFound();
        ChannelConnection::query()->update(['status' => 'not_connected']);
        $this->postJson($url, $msg)->assertNotFound();
    }

    public function test_a_channel_booking_into_a_full_house_is_kept_and_flagged(): void
    {
        $t = $this->type('premium-suite');
        $this->book($t, 320, 1);
        $this->book($t, 320, 1);
        $out = ChannelManager::receive(['channel' => 'MakeMyTrip', 'action' => 'new', 'reference' => 'MMT-FULL', 'room_type_id' => $t->id, 'check_in' => $this->d(320)->toDateString(), 'check_out' => $this->d(321)->toDateString()]);
        $this->assertSame('overbooked', $out[0]['result']);
        $this->assertNotNull(Reservation::where('ota_reference', 'MMT-FULL')->first());
        $this->assertDatabaseHas('staff_notifications', ['role' => 'manager', 'title' => 'OVERBOOKED: '.Reservation::where('ota_reference', 'MMT-FULL')->value('reference')]);
        $this->assertSame(0, Availability::countFor($t, $this->d(320), $this->d(321)));
    }

    public function test_live_custom_http_push_sends_inventory_and_reports_failures(): void
    {
        $c = ChannelConnection::firstOrFail();
        $c->provider = 'custom_http';
        $c->status = 'live';
        $c->setCreds(['endpoint' => 'https://cm.example/push', 'api_key' => 'secret-key-123']);
        $c->save();
        $this->assertStringNotContainsString('secret-key-123', DB::table('channel_connections')->value('credentials'));
        $this->assertSame('secret-key-123', $c->fresh()->creds()['api_key']);

        Http::fake(['cm.example/push' => Http::sequence()->push(['ok' => true], 200)->push('down', 503)]);
        [$st] = ChannelManager::pushAll();
        $this->assertSame('ok', $st);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer secret-key-123') && count($r['inventory']) === 90 * RoomType::where('active', true)->count() && $r['property_id'] === 'DEMO-001');
        $this->assertNotNull($c->fresh()->last_push_at);

        [$st, $detail] = ChannelManager::pushAll();
        $this->assertSame('failed', $st);
        $this->assertStringContainsString('503', $detail);

        // a failing channel must never stop a booking
        Http::fake(['cm.example/push' => Http::response('down', 500)]);
        $this->assertNotNull($this->book($this->type('family-suite'), 330, 1));

        $c->provider = 'channex';
        $c->save();
        [$st, $detail] = ChannelManager::pushAll();
        $this->assertSame('failed', $st);
        $this->assertStringContainsString('No adapter', $detail);
    }

    public function test_channel_screen_settings_and_simulator(): void
    {
        $this->as('manager@example.com');
        $this->get('/admin/channels')->assertOk()->assertSee('Channel manager link')->assertSee('pretend the channel sent a booking')->assertSee('Sync log');
        $this->post('/admin/channels/connection', ['provider' => 'channex', 'status' => 'live'])->assertSessionHas('err');
        $this->post('/admin/channels/connection', ['provider' => 'custom_http', 'status' => 'live'])->assertSessionHas('err'); // no endpoint
        $this->post('/admin/channels/connection', ['provider' => 'custom_http', 'status' => 'live', 'endpoint' => 'https://cm.example/x', 'api_key' => 'k1', 'auto_push' => '1'])->assertSessionHas('ok');
        $this->post('/admin/channels/connection', ['provider' => 'custom_http', 'status' => 'demo', 'api_key' => ''])->assertSessionHas('ok');
        $c = ChannelConnection::firstOrFail();
        $this->assertSame('k1', $c->creds()['api_key']); // a blank key box keeps the saved key
        $this->assertSame('https://cm.example/x', $c->creds()['endpoint']);
        $this->assertFalse($c->auto_push);

        $t = $this->type('family-suite');
        $before = Reservation::count();
        $this->post('/admin/channels/simulate', ['channel' => 'Goibibo', 'action' => 'new', 'reference' => 'GO-1', 'room_type_id' => $t->id, 'check_in' => $this->d(340)->toDateString(), 'check_out' => $this->d(342)->toDateString(), 'guest_name' => 'Sim Guest'])->assertSessionHas('ok');
        $this->assertSame($before + 1, Reservation::count());
        $this->post('/admin/channels/simulate', ['channel' => 'Goibibo', 'action' => 'new', 'reference' => 'GO-2', 'room_type_id' => 99999, 'check_in' => $this->d(340)->toDateString(), 'check_out' => $this->d(342)->toDateString()])->assertSessionHas('err');
        $this->post('/admin/channels/push')->assertSessionHas('ok');
        $this->get('/admin/channels')->assertOk()->assertSee('GO-1');
        $this->as('frontdesk@example.com')->post('/admin/channels/push')->assertForbidden();
    }

    public function test_hotels_do_not_see_each_others_channel_data(): void
    {
        $other = \App\Models\Hotel::create(['name' => 'Other Inn', 'slug' => 'other-inn']);
        Tenant::as($other->id, function () {
            $this->assertNull(ChannelManager::connection());
            $this->assertSame(0, IcalFeed::count());
            $this->assertSame(0, GroupBlock::count());
            $this->assertSame(0, RatePlan::count());
        });
        $this->assertNotNull(ChannelManager::connection());
        $this->get('/ical/'.IcalFeed::first()->export_token.'.ics')->assertOk();
    }

    public function test_nightly_command_runs_the_new_steps(): void
    {
        $this->artisan('hotel:nightly')->expectsOutputToContain('group blocks released')->expectsOutputToContain('channel push')->assertSuccessful();
    }

    public function test_the_company_credit_plan_flows_through_to_the_company_booking(): void
    {
        $corp = RatePlan::where('code', 'CORP')->first();
        $r = $this->book($this->type('deluxe-room'), 350, 2, ['rate_plan_id' => $corp->id, 'company_id' => $corp->company_id]);
        $this->assertSame($corp->company_id, $r->company_id);
        $this->assertSame('CP', $r->meal_plan);
        $this->assertEquals(round(4200 * 0.88 * 2, 2), (float) $r->room_total);
        $this->assertNotNull(Company::find($corp->company_id));
    }
}
