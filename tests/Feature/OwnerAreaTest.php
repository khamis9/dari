<?php

use App\Models\Announcement;
use App\Models\Apartment;
use App\Models\Building;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->other = User::factory()->owner()->create();

    // Two apartments of this owner in two buildings; the other owner shares building A.
    $this->a = Building::factory()->create(['name' => 'Cedar Tower']);
    $this->b = Building::factory()->create(['name' => 'Olive Court']);
    $this->c = Building::factory()->create(['name' => 'Pine House']);

    $this->aptA = Apartment::create(['building_id' => $this->a->id, 'number' => 'A1', 'area' => 100, 'owner_id' => $this->owner->id]);
    $this->aptB = Apartment::create(['building_id' => $this->b->id, 'number' => 'B7', 'area' => 80, 'owner_id' => $this->owner->id]);
    $this->otherApt = Apartment::create(['building_id' => $this->a->id, 'number' => 'Unit-A202', 'area' => 300, 'owner_id' => $this->other->id]);
    $this->aptC = Apartment::create(['building_id' => $this->c->id, 'number' => 'Unit-C303', 'area' => 90, 'owner_id' => $this->other->id]);

    // Building A: $400 split 100/300 -> $100 / $300.
    $this->expA = Expense::create(['building_id' => $this->a->id, 'title' => 'Diesel', 'amount_cents' => 40000, 'expense_date' => '2026-12-01', 'notes' => 'Generator, December']);
    $this->expA->recalculateCharges();
    // Building C only: not charged to this owner.
    $this->expC = Expense::create(['building_id' => $this->c->id, 'title' => 'Pine roof', 'amount_cents' => 5000, 'expense_date' => '2026-12-01']);
    $this->expC->recalculateCharges();

    Payment::create(['apartment_id' => $this->aptA->id, 'amount_cents' => 2500, 'payment_date' => '2026-12-03', 'method' => 'cash']);
    // Apartment B paid ahead: in credit.
    Payment::create(['apartment_id' => $this->aptB->id, 'amount_cents' => 1000, 'payment_date' => '2026-12-02', 'method' => 'cash']);

    $this->actingAs($this->owner);
});

test('owner with two apartments in two buildings sees both, with balance or credit', function () {
    $this->get(route('owner.home'))
        ->assertOk()
        ->assertSee(['Cedar Tower', 'A1', '$75.00', 'Olive Court', 'B7', 'Credit', '$10.00'])
        ->assertSee(route('owner.apartments.show', $this->aptA))
        ->assertSee(route('owner.apartments.show', $this->aptB))
        ->assertDontSee(['Unit-A202', 'Unit-C303', 'Pine House']);
});

test('home lists announcements of the owner\'s buildings only, newest first', function () {
    Announcement::create(['building_id' => $this->a->id, 'title' => 'Water cut', 'body' => 'x', 'announcement_date' => '2026-11-20']);
    Announcement::create(['building_id' => $this->b->id, 'title' => 'Elevator repair', 'body' => 'x', 'announcement_date' => '2026-12-04']);
    $foreign = Announcement::create(['building_id' => $this->c->id, 'title' => 'Pine painting', 'body' => 'x', 'announcement_date' => '2026-12-06']);

    $this->get(route('owner.home'))
        ->assertSeeInOrder(['Elevator repair', 'Water cut'])
        ->assertDontSee('Pine painting')
        ->assertDontSee(route('owner.announcements.show', $foreign));
});

test('owner reads the full text of an announcement', function () {
    $a = Announcement::create(['building_id' => $this->b->id, 'title' => 'Elevator repair', 'body' => "Monday 9am.\nUse the stairs.", 'announcement_date' => '2026-12-04']);

    $this->get(route('owner.announcements.show', $a))
        ->assertOk()
        ->assertSee(['Elevator repair', 'Olive Court', 'Use the stairs.']);
});

test('apartment page shows balance and combined history newest first', function () {
    $this->get(route('owner.apartments.show', $this->aptA))
        ->assertOk()
        ->assertSee('$75.00')
        ->assertSeeInOrder(['Payment', '$25.00', 'Diesel', '$100.00'])
        ->assertSee(route('owner.expenses.show', [$this->aptA, $this->expA]));
});

test('expense detail shows title, date, notes, building total and the owner\'s share', function () {
    $this->get(route('owner.expenses.show', [$this->aptA, $this->expA]))
        ->assertOk()
        ->assertSee(['Diesel', 'Generator, December', '$400.00', '$100.00'])
        ->assertDontSee('$300.00');
});

test('another owner\'s apartment, expense share or building returns 404', function () {
    $foreign = Announcement::create(['building_id' => $this->c->id, 'title' => 'Pine painting', 'body' => 'x', 'announcement_date' => '2026-12-06']);

    $this->get(route('owner.apartments.show', $this->otherApt))->assertNotFound();
    $this->get(route('owner.apartments.show', $this->aptC))->assertNotFound();
    // Same building, other owner's apartment.
    $this->get(route('owner.expenses.show', [$this->otherApt, $this->expA]))->assertNotFound();
    // Own apartment, but an expense of a building it is not in.
    $this->get(route('owner.expenses.show', [$this->aptA, $this->expC]))->assertNotFound();
    $this->get(route('owner.expenses.show', [$this->aptB, $this->expA]))->assertNotFound();
    $this->get(route('owner.announcements.show', $foreign))->assertNotFound();
});

test('owner gets 403 on the admin area', function () {
    $this->get('/admin')->assertForbidden();
    $this->get(route('admin.buildings.show', $this->a))->assertForbidden();
    $this->get(route('admin.apartments.show', $this->aptA))->assertForbidden();
    $this->get(route('admin.expenses.show', $this->expA))->assertForbidden();
});

test('admin cannot open owner pages', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('owner.apartments.show', $this->aptA))->assertForbidden();
});

test('expense detail shows how the share was calculated, from the area at the time', function () {
    // Building A: 100 m² + 300 m² = 400 m²: this owner holds 25%.
    $this->get(route('owner.expenses.show', [$this->aptA, $this->expA]))
        ->assertOk()
        ->assertSee('How your share was calculated')
        ->assertSeeHtml('<bdi dir="ltr" class="font-latin">100</bdi> m² of <bdi dir="ltr" class="font-latin">400</bdi> m² (<bdi dir="ltr" class="font-latin">25%</bdi>)');

    // Areas change later: the expense keeps the figures it was split by.
    $this->aptA->update(['area' => 700]);

    $this->get(route('owner.expenses.show', [$this->aptA, $this->expA]))
        ->assertSeeHtml('<bdi dir="ltr" class="font-latin">100</bdi> m² of <bdi dir="ltr" class="font-latin">400</bdi> m² (<bdi dir="ltr" class="font-latin">25%</bdi>)');
});

test('the percentage has one decimal: 140 of 1,240 m² is 11.3%', function () {
    $building = Building::factory()->create();
    $mine = Apartment::create(['building_id' => $building->id, 'number' => 'M1', 'area' => 140, 'owner_id' => $this->owner->id]);
    Apartment::create(['building_id' => $building->id, 'number' => 'M2', 'area' => 1100]);
    $expense = Expense::create(['building_id' => $building->id, 'title' => 'Roof', 'amount_cents' => 100000, 'expense_date' => '2026-12-01']);
    $expense->recalculateCharges();

    expect($expense->fresh()->total_area)->toBe('1240.00')
        ->and($mine->charges()->sole()->area)->toBe('140.00');

    $this->get(route('owner.expenses.show', [$mine, $expense]))
        ->assertSeeHtml('<bdi dir="ltr" class="font-latin">140</bdi> m² of <bdi dir="ltr" class="font-latin">1,240</bdi> m² (<bdi dir="ltr" class="font-latin">11.3%</bdi>)');
});

test('the area snapshot migration backfills existing charges and expenses from current areas', function () {
    // An expense from before the snapshot existed: no area on it or its charges.
    $this->expA->charges()->update(['area' => null]);
    $this->expA->forceFill(['total_area' => null])->saveQuietly();

    $migration = require database_path('migrations/2026_12_08_000001_add_area_snapshots_to_charges_and_expenses.php');
    $migration->down();
    $migration->up();

    expect($this->expA->fresh()->total_area)->toBe('400.00')
        ->and($this->aptA->charges()->where('expense_id', $this->expA->id)->sole()->area)->toBe('100.00')
        ->and($this->otherApt->charges()->where('expense_id', $this->expA->id)->sole()->area)->toBe('300.00');
});

test('announcements from the last 7 days (Beirut) get a "New" chip on home', function () {
    $today = now('Asia/Beirut')->toDateString();
    Announcement::create(['building_id' => $this->a->id, 'title' => 'Fresh one', 'body' => 'x', 'announcement_date' => $today]);
    Announcement::create(['building_id' => $this->a->id, 'title' => 'Week old', 'body' => 'x', 'announcement_date' => now('Asia/Beirut')->subDays(7)->toDateString()]);
    Announcement::create(['building_id' => $this->a->id, 'title' => 'Stale one', 'body' => 'x', 'announcement_date' => now('Asia/Beirut')->subDays(8)->toDateString()]);

    $html = $this->get(route('owner.home'))->assertOk()->getContent();

    // Two fresh ones, each in the desktop table and in the phone cards.
    expect(substr_count($html, '>New</span>'))->toBe(4);
    $this->get(route('owner.home'))->assertSeeInOrder(['Fresh one', 'New', 'Week old', 'New', 'Stale one']);
});

test('Beirut time decides what is new, not UTC', function () {
    // 23:30 UTC on Dec 1 is already Dec 2 in Beirut (UTC+2).
    $this->travelTo(Carbon::parse('2026-12-01 23:30:00', 'UTC'));

    expect((new Announcement(['announcement_date' => '2026-11-25']))->isNew())->toBeTrue()   // 7 days before Dec 2
        ->and((new Announcement(['announcement_date' => '2026-11-24']))->isNew())->toBeFalse();
});
