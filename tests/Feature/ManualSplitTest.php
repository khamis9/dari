<?php

use App\Enums\SplitMode;
use App\Models\Charge;
use App\Models\Expense;
use App\Models\Property;
use App\Models\User;
use App\Notifications\NewExpense;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| Manual split: the manager picks apartments and types the exact amount for each; the total is
| their sum. Same snapshot, notification and edit rules as a split by area.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->building = Property::factory()->create();

    [$this->alice, $this->bob, $this->carol] = User::factory()->client()->count(3)->create(['locale' => 'en'])->all();

    $make = fn (string $number, int $area, User $owner) => Property::create(['type' => 'apartment',
        'building_id' => $this->building->id, 'name' => $number, 'area' => $area, 'owner_id' => $owner->id,
    ]);
    $this->a = $make('1A', 100, $this->alice);
    $this->b = $make('2A', 200, $this->bob);
    $this->c = $make('3A', 300, $this->carol);

    $this->actingAs($this->admin);
});

/** The "Add expense" form, in manual mode, with these apartments picked and amounts typed. */
function manualForm(Property $building, array $amounts): Testable
{
    $form = Livewire::test('pages::admin.expense-form', ['property' => $building])
        ->set('title', 'Pipe repair')
        ->set('split_mode', 'manual')
        ->set('chosen', array_map(strval(...), array_keys($amounts)));

    foreach ($amounts as $id => $amount) {
        $form->set("amounts.{$id}", $amount);
    }

    return $form;
}

function addManualExpense(Property $building, array $amounts): Expense
{
    manualForm($building, $amounts)->call('save')->assertHasNoErrors();

    return Expense::latest('id')->firstOrFail();
}

/** @return array<int, int> apartment id => cents */
function chargesByApartment(Expense $expense): array
{
    return $expense->charges()->orderBy('property_id')->pluck('amount_cents', 'property_id')->all();
}

test('only the chosen apartments are charged exactly what was typed, and the total is their sum', function () {
    $form = manualForm($this->building, [$this->a->id => '12.34', $this->c->id => '١٠٠,٠٧'])
        ->assertSeeInOrder(['Total', '$112.41'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.expenses.show', Expense::sole()));

    $expense = Expense::sole();

    expect($expense->split_mode)->toBe(SplitMode::Manual)
        ->and($expense->amount_cents)->toBe(112_41)
        ->and(chargesByApartment($expense))->toBe([$this->a->id => 12_34, $this->c->id => 100_07])
        ->and($this->a->fresh()->balanceCents())->toBe(12_34)
        ->and($this->b->fresh()->balanceCents())->toBe(0)
        ->and($this->c->fresh()->balanceCents())->toBe(100_07);
});

test('an amount typed for an apartment that is not picked counts for nothing', function () {
    manualForm($this->building, [$this->a->id => '10', $this->b->id => '20'])
        ->set('chosen', [(string) $this->a->id])
        ->assertSeeInOrder(['Total', '$10.00'])
        ->call('save')
        ->assertHasNoErrors();

    expect(Expense::sole()->amount_cents)->toBe(10_00)
        ->and(chargesByApartment(Expense::sole()))->toBe([$this->a->id => 10_00]);
});

test('manual charges are a snapshot: later areas and apartments change nothing', function () {
    $expense = addManualExpense($this->building, [$this->a->id => '30', $this->b->id => '70']);

    $this->a->update(['area' => 900]);
    Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '4A', 'area' => 500]);

    expect(chargesByApartment($expense->fresh()))->toBe([$this->a->id => 30_00, $this->b->id => 70_00])
        ->and($expense->fresh()->amount_cents)->toBe(100_00)
        ->and($expense->charges()->orderBy('property_id')->pluck('area')->all())->toBe(['100.00', '200.00'])
        ->and($expense->fresh()->total_area)->toBeNull();
});

test('editing changes the amounts of the originally charged apartments only', function () {
    $expense = addManualExpense($this->building, [$this->a->id => '30', $this->b->id => '70']);
    $this->a->update(['area' => 900]);
    $later = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '4A', 'area' => 500]);

    Livewire::test('pages::admin.expense-form', ['expense' => $expense])
        ->assertSet('amounts', [$this->a->id => '30.00', $this->b->id => '70.00'])
        ->assertSee(['Amount for Apartment 1A', 'Amount for Apartment 2A'])
        ->assertDontSee(['Amount for Apartment 3A', 'Amount for Apartment 4A'])
        // Trying to add apartments, or to switch to a split by area, does nothing.
        ->set('chosen', [(string) $this->c->id, (string) $later->id])
        ->set('split_mode', 'area')
        ->set("amounts.{$this->c->id}", '999')
        ->set("amounts.{$this->a->id}", '45.50')
        ->call('save')
        ->assertHasNoErrors();

    $expense->refresh();

    expect($expense->split_mode)->toBe(SplitMode::Manual)
        ->and($expense->amount_cents)->toBe(115_50)
        ->and(chargesByApartment($expense))->toBe([$this->a->id => 45_50, $this->b->id => 70_00])
        // The areas saved when it was added, not today's.
        ->and($expense->charges()->orderBy('property_id')->pluck('area')->all())->toBe(['100.00', '200.00'])
        ->and(Charge::count())->toBe(2);
});

test('an expense split by area cannot be turned into a manual one by editing it', function () {
    Livewire::test('pages::admin.expense-form', ['property' => $this->building])
        ->set('title', 'Diesel')->set('amount', '600')->call('save')->assertHasNoErrors();

    Livewire::test('pages::admin.expense-form', ['expense' => Expense::sole()])
        ->set('split_mode', 'manual')
        ->set("amounts.{$this->a->id}", '1')
        ->call('save')
        ->assertHasNoErrors();

    expect(Expense::sole()->split_mode)->toBe(SplitMode::Area)
        ->and(chargesByApartment(Expense::sole()))->toBe([$this->a->id => 100_00, $this->b->id => 200_00, $this->c->id => 300_00]);
});

test('only the chosen apartments\' owners are notified, each with their own amount, and not on edit', function () {
    Notification::fake();

    $expense = addManualExpense($this->building, [$this->a->id => '30', $this->c->id => '70']);

    Notification::assertSentTo($this->alice, NewExpense::class, fn (NewExpense $n) => $n->shareCents === 30_00);
    Notification::assertSentTo($this->carol, NewExpense::class, fn (NewExpense $n) => $n->shareCents === 70_00);
    Notification::assertNotSentTo([$this->bob, $this->admin], NewExpense::class);
    Notification::assertCount(2);

    Livewire::test('pages::admin.expense-form', ['expense' => $expense])
        ->set("amounts.{$this->a->id}", '40')->call('save')->assertHasNoErrors();

    Notification::assertCount(2);
});

test('deleting a manual expense removes its charges and notifications', function () {
    $expense = addManualExpense($this->building, [$this->a->id => '30']);
    expect($this->alice->notifications()->count())->toBe(1);

    Livewire::test('pages::admin.expense-form', ['expense' => $expense])->call('delete');

    expect(Expense::count())->toBe(0)
        ->and(Charge::count())->toBe(0)
        ->and($this->alice->notifications()->count())->toBe(0);
});

test('at least one apartment must be picked', function () {
    manualForm($this->building, [])->call('save')->assertHasErrors('chosen')->assertSee('Choose at least one unit.');

    expect(Expense::count())->toBe(0);
});

test('every picked apartment needs a valid amount', function (string $amount) {
    manualForm($this->building, [$this->a->id => '10', $this->b->id => $amount])
        ->call('save')
        ->assertHasErrors("amounts.{$this->b->id}")
        ->assertHasNoErrors("amounts.{$this->a->id}");

    expect(Expense::count())->toBe(0)->and(Charge::count())->toBe(0);
})->with(['', '0', 'abc', '10.555', '-5', '1000000.01']);

test('the total cannot be more than $1,000,000', function () {
    manualForm($this->building, [$this->a->id => '600000', $this->b->id => '400000.01'])
        ->call('save')
        ->assertHasErrors('chosen');

    expect(Expense::count())->toBe(0);
});

test('an apartment of another building cannot be charged', function () {
    $foreign = Property::create(['type' => 'apartment', 'building_id' => Property::factory()->create()->id, 'name' => 'X', 'area' => 50]);

    manualForm($this->building, [$foreign->id => '10'])->call('save')->assertHasErrors('chosen');
    expect(Expense::count())->toBe(0);

    // Mixed with a real one, it is left out.
    $expense = addManualExpense($this->building, [$this->a->id => '10', $foreign->id => '99']);
    expect(chargesByApartment($expense))->toBe([$this->a->id => 10_00])
        ->and($expense->amount_cents)->toBe(10_00);

    // The model refuses it too.
    $direct = Expense::create(['property_id' => $this->building->id, 'title' => 'T', 'amount_cents' => 1, 'split_mode' => SplitMode::Manual, 'expense_date' => '2026-12-01']);
    expect(fn () => $direct->chargeManually([$foreign->id => 100]))->toThrow(InvalidArgumentException::class);
});

test('a manual expense is never re-split by area', function () {
    $expense = addManualExpense($this->building, [$this->a->id => '30']);

    expect(fn () => $expense->recalculateCharges())->toThrow(LogicException::class)
        ->and(chargesByApartment($expense))->toBe([$this->a->id => 30_00]);
});

test('the admin\'s expense page says how it was split', function () {
    $manual = addManualExpense($this->building, [$this->a->id => '30', $this->c->id => '70']);

    $this->get(route('admin.expenses.show', $manual))
        ->assertOk()
        ->assertSeeInOrder(['$100', 'Split', 'Manual'])
        ->assertSeeInOrder(['1A', '$30.00', '3A', '$70.00'])
        ->assertDontSee('units by area')
        ->assertDontSee('<bdi class="truncate">2A</bdi>', false);

    Livewire::test('pages::admin.expense-form', ['property' => $this->building])
        ->set('title', 'Diesel')->set('amount', '600')->call('save');

    $this->get(route('admin.expenses.show', Expense::latest('id')->first()))
        ->assertSeeInOrder(['Split', 'By area'])
        ->assertSee('units by area');
});

test('owners see their exact share of a manual expense, without an area explanation', function () {
    $expense = addManualExpense($this->building, [$this->a->id => '33.33', $this->c->id => '70']);

    $this->actingAs($this->alice)->get(route('client.expenses.show', [$this->a, $expense]))
        ->assertOk()
        ->assertSee(['Pipe repair', '$33.33', '$103.33', 'Manual'])
        ->assertDontSee('How your share was calculated')
        ->assertDontSee('m²')
        ->assertDontSee('$70.00');

    // Not charged: the expense does not exist for this owner.
    $this->actingAs($this->bob)->get(route('client.expenses.show', [$this->b, $expense]))->assertNotFound();
    $this->get(route('client.properties.show', $this->b))->assertDontSee('Pipe repair');
});

test('the form is translated into Arabic', function () {
    app()->setLocale('ar');

    Livewire::test('pages::admin.expense-form', ['property' => $this->building])
        ->assertSee(['طريقة التوزيع', 'حسب المساحة', 'يدوي'])
        ->set('split_mode', 'manual')
        ->assertSee('اختر الوحدات واكتب المبلغ المحدد لكل منها.')
        ->call('save')
        ->assertSee('اختر وحدة واحدة على الأقل.');
});
