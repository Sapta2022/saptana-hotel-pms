<?php

namespace Tests\Feature;

use App\Models\HousekeepingTask;
use App\Models\LostFoundItem;
use App\Models\MaintenanceTicket;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\Availability;
use App\Services\FrontDesk;
use App\Services\HousekeepingService;
use App\Services\MaintenanceService;
use App\Support\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase5Test extends TestCase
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

    /** A vacant room with nothing booked on it. */
    private function freeRoom(): Room
    {
        $busy = Reservation::whereIn('status', ['checked_in', 'confirmed', 'pending'])->whereNotNull('room_id')->pluck('room_id');

        return Room::whereNotIn('id', $busy)->where('status', '!=', 'out_of_order')->firstOrFail();
    }

    public function test_checkout_puts_a_cleaning_task_on_the_board_and_assigns_it(): void
    {
        $this->as('manager@example.com');
        $res = Reservation::where('status', 'checked_in')->firstOrFail();
        $room = $res->room;
        HousekeepingTask::query()->delete();
        $res->payments()->delete();
        FrontDesk::checkOut($res, ['override' => true, 'override_reason' => 'test', 'issue_invoice' => false]);

        $task = HousekeepingTask::where('room_id', $room->id)->firstOrFail();
        $this->assertSame('pending', $task->status);
        $this->assertSame('dirty', $room->fresh()->status);
        $this->assertSame('checkout', $task->source);
        $this->assertSame($res->id, $task->reservation_id);
        $this->assertNotEmpty($task->checklist);
        $this->assertSame(User::where('email', 'housekeeping@example.com')->value('id'), $task->assigned_to);
        $this->assertDatabaseHas('staff_notifications', ['user_id' => $task->assigned_to]);

        // A second request for the same room reuses the open task and can only raise its priority.
        $again = HousekeepingService::createTask($room, ['priority' => 'urgent']);
        $this->assertSame($task->id, $again->id);
        $this->assertSame('urgent', $task->fresh()->priority);
        $this->assertSame(1, HousekeepingTask::where('room_id', $room->id)->count());
    }

    public function test_same_day_arrival_makes_the_task_high_priority(): void
    {
        $room = $this->freeRoom();
        $arrival = Reservation::where('status', 'confirmed')->where('check_in', today()->toDateString())->firstOrFail();
        $arrival->update(['room_id' => $room->id]);
        HousekeepingTask::query()->delete();

        $task = HousekeepingService::afterDeparture($room, null, 'checkout');
        $this->assertSame('high', $task->priority);
        $this->assertStringContainsString('arriving today', strtolower($task->notes));
    }

    public function test_cleaning_flow_checklist_inspection_and_failure(): void
    {
        $this->as('housekeeping@example.com');
        $room = $this->freeRoom();
        $room->update(['status' => 'dirty']);
        HousekeepingTask::query()->delete();
        $task = HousekeepingService::createTask($room, ['assigned_to' => auth()->id()]);
        $n = count($task->checklist);

        $this->post("/admin/housekeeping/tasks/{$task->id}/start")->assertSessionHas('ok');
        $this->post("/admin/housekeeping/tasks/{$task->id}/start")->assertSessionHas('err'); // already started
        $this->post("/admin/housekeeping/tasks/{$task->id}/complete")->assertSessionHas('err'); // items not ticked
        $this->assertSame('dirty', $room->fresh()->status);
        $this->post("/admin/housekeeping/tasks/{$task->id}/complete", ['force' => 1])->assertSessionHas('err'); // housekeeper cannot force

        foreach (range(0, $n - 1) as $i) {
            $this->post("/admin/housekeeping/tasks/{$task->id}/item", ['index' => $i, 'done' => 1]);
        }
        $this->post("/admin/housekeeping/tasks/{$task->id}/item", ['index' => 99, 'done' => 1])->assertSessionHas('err');
        $this->post("/admin/housekeeping/tasks/{$task->id}/complete")->assertSessionHas('ok');
        $this->assertSame('done', $task->fresh()->status);
        $this->assertSame('clean', $room->fresh()->status);

        // Only a supervisor inspects.
        $this->post("/admin/housekeeping/rooms/{$room->id}/inspect", ['result' => 'pass'])->assertForbidden();
        $this->as('frontdesk@example.com')->post("/admin/housekeeping/rooms/{$room->id}/inspect", ['result' => 'fail', 'note' => 'Hair in bathroom'])->assertSessionHas('ok');
        $this->assertSame('dirty', $room->fresh()->status);
        $redo = HousekeepingTask::where('room_id', $room->id)->where('status', 'pending')->firstOrFail();
        $this->assertSame('high', $redo->priority);
        $this->assertStringContainsString('Hair in bathroom', $redo->notes);

        $this->post("/admin/housekeeping/rooms/{$room->id}/inspect", ['result' => 'pass'])->assertSessionHas('err'); // dirty, not clean
        HousekeepingService::complete($redo, true);
        $this->post("/admin/housekeeping/rooms/{$room->id}/inspect", ['result' => 'pass'])->assertSessionHas('ok');
        $this->assertSame('inspected', $room->fresh()->status);
    }

    public function test_supervisor_can_force_skip_and_assign_and_status_rules_hold(): void
    {
        $this->as('manager@example.com');
        $room = $this->freeRoom();
        HousekeepingTask::query()->delete();
        $task = HousekeepingService::createTask($room, ['assigned_to' => null]);
        $hk = User::where('email', 'housekeeping@example.com')->first();
        $this->post("/admin/housekeeping/tasks/{$task->id}/assign", ['assigned_to' => $hk->id])->assertSessionHas('ok');
        $this->assertSame($hk->id, $task->fresh()->assigned_to);
        $this->post("/admin/housekeeping/tasks/{$task->id}/complete", ['force' => 1])->assertSessionHas('ok');
        $this->assertStringContainsString('skipped by supervisor', \App\Models\ActivityLog::latest('id')->where('action', 'housekeeping.done')->value('summary'));

        $t2 = HousekeepingService::createTask($room, ['type' => 'deep_clean']);
        $this->post("/admin/housekeeping/tasks/{$t2->id}/skip", [])->assertSessionHasErrors('reason');
        $this->post("/admin/housekeeping/tasks/{$t2->id}/skip", ['reason' => 'Guest request'])->assertSessionHas('ok');
        $this->assertSame('skipped', $t2->fresh()->status);

        $this->post("/admin/housekeeping/rooms/{$room->id}/status", ['status' => 'dirty'])->assertSessionHas('ok');
        $this->post("/admin/housekeeping/rooms/{$room->id}/status", ['status' => 'out_of_order'])->assertSessionHasErrors('status');
        $room->update(['status' => 'out_of_order']);
        $this->post("/admin/housekeeping/rooms/{$room->id}/status", ['status' => 'clean'])->assertSessionHas('err');
    }

    public function test_room_change_cleans_the_old_room_and_plan_day_is_repeatable(): void
    {
        $this->as('manager@example.com');
        HousekeepingTask::query()->delete();
        $res = Reservation::where('status', 'checked_in')->where('check_in', '<', today()->toDateString())->first() ?? Reservation::where('status', 'checked_in')->firstOrFail();
        $old = $res->room;
        $new = Availability::freeRoomsAll(today(), $res->check_out, $res->id)->where('id', '!=', $old->id)->first();
        FrontDesk::changeRoom($res, $new, 'Noise');
        $this->assertTrue(HousekeepingTask::where('room_id', $old->id)->where('source', 'room_change')->exists());

        HousekeepingTask::query()->delete();
        $first = HousekeepingService::planDay();
        $this->assertGreaterThan(0, $first);
        $this->assertTrue(HousekeepingTask::where('source', 'stayover')->exists());
        $this->assertSame(0, HousekeepingService::planDay());
        $this->post('/admin/housekeeping/plan')->assertSessionHas('ok');
        $this->get('/admin/housekeeping')->assertOk()->assertSee('Housekeeping');
    }

    public function test_blocking_ticket_takes_room_out_of_sale_until_resolved(): void
    {
        $this->as('manager@example.com');
        $room = $this->freeRoom();
        $before = Availability::freeRoomsAll(today(), today()->addDay())->count();

        $this->post('/admin/maintenance', ['title' => 'Ceiling leak', 'room_id' => $room->id, 'priority' => 'urgent', 'blocks_room' => 1])->assertSessionHas('ok');
        $t1 = MaintenanceTicket::where('title', 'Ceiling leak')->firstOrFail();
        $this->assertSame('out_of_order', $room->fresh()->status);
        $this->assertSame($before - 1, Availability::freeRoomsAll(today(), today()->addDay())->count());
        $this->assertDatabaseHas('staff_notifications', ['role' => 'maintenance']);
        $this->assertDatabaseHas('staff_notifications', ['role' => 'manager', 'title' => 'Urgent repair: Ceiling leak']);

        $this->post('/admin/maintenance', ['title' => 'Broken lock', 'room_id' => $room->id, 'priority' => 'normal', 'blocks_room' => 1]);
        $t2 = MaintenanceTicket::where('title', 'Broken lock')->firstOrFail();

        $this->post("/admin/maintenance/{$t1->id}/resolve", [])->assertSessionHasErrors('resolution');
        $this->post("/admin/maintenance/{$t1->id}/resolve", ['resolution' => 'Sealed roof'])->assertSessionHas('ok');
        $this->assertSame('out_of_order', $room->fresh()->status); // the second ticket still blocks it
        $this->post("/admin/maintenance/{$t2->id}/resolve", ['resolution' => 'New lock'])->assertSessionHas('ok');
        $this->assertSame('dirty', $room->fresh()->status);
        $this->assertTrue(HousekeepingTask::where('room_id', $room->id)->where('source', 'repair')->where('priority', 'high')->exists());
        $this->post("/admin/maintenance/{$t2->id}/resolve", ['resolution' => 'again'])->assertSessionHas('err');

        $this->post("/admin/maintenance/{$t1->id}/reopen")->assertSessionHas('ok');
        $this->assertSame('out_of_order', $room->fresh()->status);
    }

    public function test_cannot_block_a_room_with_a_guest_in_house_and_warns_about_bookings(): void
    {
        $this->as('manager@example.com');
        $occupied = Reservation::where('status', 'checked_in')->firstOrFail()->room;
        $count = MaintenanceTicket::count(); // the demo data already has some tickets
        $this->post('/admin/maintenance', ['title' => 'Leak', 'room_id' => $occupied->id, 'priority' => 'high', 'blocks_room' => 1])->assertSessionHas('err');
        $this->assertSame($count, MaintenanceTicket::count());
        // Logged without blocking is fine.
        $this->post('/admin/maintenance', ['title' => 'Leak', 'room_id' => $occupied->id, 'priority' => 'high'])->assertSessionHas('ok');
        $this->assertNotSame('out_of_order', $occupied->fresh()->status);

        $room = $this->freeRoom();
        Reservation::where('status', 'confirmed')->firstOrFail()->update(['room_id' => $room->id, 'check_in' => today()->addDays(2)->toDateString(), 'check_out' => today()->addDays(3)->toDateString()]);
        $this->post('/admin/maintenance', ['title' => 'Window broken', 'room_id' => $room->id, 'priority' => 'normal', 'blocks_room' => 1])->assertSessionHas('ok');
        $this->assertDatabaseHas('staff_notifications', ['title' => 'Room '.$room->number.' blocked']);
    }

    public function test_ticket_photo_is_stored_privately_and_served_to_staff(): void
    {
        Storage::fake('local');
        $this->as('maintenance@example.com');
        $this->post('/admin/maintenance', ['title' => 'Cracked tile', 'area' => 'Lobby', 'priority' => 'low', 'photo' => UploadedFile::fake()->image('tile.jpg')])->assertSessionHas('ok');
        $t = MaintenanceTicket::where('title', 'Cracked tile')->firstOrFail();
        Storage::disk('local')->assertExists($t->photo_path);
        $this->get("/admin/maintenance/{$t->id}/photo")->assertOk();
        $this->as('kitchen@example.com')->get("/admin/maintenance/{$t->id}/photo")->assertForbidden();
    }

    public function test_lost_and_found_logs_returns_and_finds_the_likely_owner(): void
    {
        $this->as('housekeeping@example.com');
        $res = Reservation::where('status', 'checked_in')->firstOrFail();
        $res->update(['status' => 'checked_out', 'checked_out_at' => now()->subDay()]);

        $this->post('/admin/lost-found', ['item' => 'Blue scarf', 'room_id' => $res->room_id, 'found_on' => today()->toDateString(), 'found_by' => 'Asha'])->assertSessionHas('ok');
        $this->post('/admin/lost-found', ['item' => 'x', 'found_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('found_on');
        $item = LostFoundItem::where('item', 'Blue scarf')->firstOrFail();
        $this->get('/admin/lost-found')->assertOk()->assertSee('Blue scarf')->assertSee($res->guest->name);

        $this->post("/admin/lost-found/{$item->id}", ['status' => 'returned'])->assertSessionHasErrors('claimed_by');
        $this->post("/admin/lost-found/{$item->id}", ['status' => 'returned', 'claimed_by' => 'Mrs Roy'])->assertSessionHas('ok');
        $item->refresh();
        $this->assertSame('returned', $item->status);
        $this->assertSame(today()->toDateString(), $item->returned_on->toDateString());
        $this->get('/admin/lost-found?status=returned')->assertSee('Mrs Roy');
    }

    public function test_staff_app_shows_each_role_its_own_work_and_access_is_limited(): void
    {
        $this->as('housekeeping@example.com');
        $room = $this->freeRoom();
        $room->update(['status' => 'dirty']);
        HousekeepingTask::query()->delete();
        HousekeepingService::createTask($room, ['assigned_to' => null]);
        $this->get('/staff')->assertOk()->assertSee('My rooms to clean')->assertSee('Room '.$room->number)->assertDontSee('Repairs');

        MaintenanceService::report(['title' => 'Fan noisy', 'room_id' => $room->id, 'priority' => 'normal']);
        $this->as('maintenance@example.com')->get('/staff')->assertOk()->assertSee('Fan noisy')->assertSee('Report a problem')->assertDontSee('My rooms to clean');

        $this->as('maintenance@example.com')->get('/admin/housekeeping')->assertForbidden();
        $this->as('kitchen@example.com')->get('/admin/housekeeping')->assertForbidden();
        $this->as('kitchen@example.com')->get('/admin/maintenance')->assertForbidden();
        $this->as('accounts@example.com')->get('/admin/lost-found')->assertForbidden();
        $this->as('manager@example.com')->get('/admin/maintenance')->assertOk();
        $this->as('manager@example.com')->get('/admin/lost-found')->assertOk();
    }
}
