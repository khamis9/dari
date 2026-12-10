<?php

use App\Models\Apartment;
use App\Models\Building;
use App\Models\Charge;
use App\Models\Expense;
use App\Models\User;
use App\Support\AccountSetup;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->building = Building::factory()->create();
});

function apartment(Building $building, string $number, string|int|float $area): Apartment
{
    return Apartment::create(['building_id' => $building->id, 'number' => $number, 'area' => $area]);
}

function addExpense(Building $building, string $amount, string $title = 'Generator'): Expense
{
    Livewire::test('pages::admin.expense-form', ['building' => $building])
        ->set('title', $title)
        ->set('amount', $amount)
        ->call('save')
        ->assertHasNoErrors();

    return Expense::latest('id')->firstOrFail();
}

/** @return array<string, int> apartment number => cents */
function sharesOf(Expense $expense): array
{
    return $expense->charges()->with('apartment')->get()
        ->mapWithKeys(fn (Charge $c) => [$c->apartment->number => $c->amount_cents])->sort()->all();
}

test('split always sums exactly to the amount', function (int $amount, array $areas) {
    $shares = Expense::split($amount, $areas);

    expect(array_sum($shares))->toBe($amount)
        ->and(array_keys($shares))->toEqualCanonicalizing(array_keys($areas))
        ->and(min($shares))->toBeGreaterThanOrEqual(0);
})->with([
    '$100 over 3 equal' => [10000, [1 => 100, 2 => 100, 3 => 100]],
    'decimal areas' => [123457, [1 => '85.33', 2 => '120.5', 3 => '97.17', 4 => '64.01']],
    'one apartment' => [9999, [7 => '42.42']],
    '1 cent over 3' => [1, [1 => 50, 2 => 60, 3 => 70]],
    'many apartments' => [100001, array_fill(1, 17, '73.3')],
]);

test('$100 over 3 equal apartments: the leftover cent goes to one apartment', function () {
    expect(Expense::split(10000, [1 => 100, 2 => 100, 3 => 100]))->toBe([1 => 3334, 2 => 3333, 3 => 3333]);
});

test('rounding difference goes to the largest apartment, positive or negative', function () {
    // 10 / 3 parts: 3.33 + 3.33 + 3.33 = 9.99, the largest gets +1 cent.
    expect(Expense::split(1000, [1 => 100, 2 => 100, 3 => 100.01]))->toBe([1 => 333, 2 => 333, 3 => 334]);

    // 0.6-cent shares all round up to 1: 4 x 1 = 4 cents for a 3-cent expense, the largest gets -1 cent.
    expect(Expense::split(3, [1 => 100, 2 => 100, 3 => 100, 4 => 200]))->toBe([1 => 1, 2 => 1, 3 => 1, 4 => 0]);
});

test('admin adds an expense: charges split by area, Arabic digits and decimal comma accepted', function () {
    $this->actingAs($this->admin);
    apartment($this->building, '1A', 100);
    apartment($this->building, '2A', 100);
    apartment($this->building, '3A', '100.5');

    Livewire::test('pages::admin.expense-form', ['building' => $this->building])
        ->assertSet('expense_date', now('Asia/Beirut')->toDateString())
        ->set('title', 'Diesel')
        ->set('amount', '١٠٠,٥٠')
        ->set('notes', 'December')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.expenses.show', Expense::sole()));

    $expense = Expense::sole();
    expect($expense->amount_cents)->toBe(10050)
        ->and($expense->notes)->toBe('December')
        ->and(sharesOf($expense))->toBe(['1A' => 3344, '2A' => 3344, '3A' => 3362])
        ->and($expense->charges()->sum('amount_cents'))->toBe(10050);
});

test('invalid amounts are rejected', function (string $amount) {
    $this->actingAs($this->admin);
    apartment($this->building, '1A', 100);

    Livewire::test('pages::admin.expense-form', ['building' => $this->building])
        ->set('title', 'X')
        ->set('amount', $amount)
        ->call('save')
        ->assertHasErrors(['amount']);

    expect(Expense::count())->toBe(0);
})->with(['', '0', 'abc', '10.555', '-5', '1000000.01']);

test('editing an expense recalculates its charges', function () {
    $this->actingAs($this->admin);
    apartment($this->building, '1A', 100);
    apartment($this->building, '2A', 300);
    $expense = addExpense($this->building, '100');
    expect(sharesOf($expense))->toBe(['1A' => 2500, '2A' => 7500]);

    Livewire::test('pages::admin.expense-form', ['expense' => $expense])
        ->assertSet('amount', '100.00')
        ->set('amount', '200')
        ->call('save')
        ->assertHasNoErrors();

    expect(sharesOf($expense->fresh()))->toBe(['1A' => 5000, '2A' => 15000])
        ->and(Charge::count())->toBe(2);
});

test('deleting an expense deletes its charges', function () {
    $this->actingAs($this->admin);
    apartment($this->building, '1A', 100);
    $expense = addExpense($this->building, '50');
    $other = addExpense($this->building, '20');

    Livewire::test('pages::admin.expense-form', ['expense' => $expense])
        ->call('delete')
        ->assertRedirect(route('admin.buildings.show', $this->building));

    expect($expense->fresh())->toBeNull()
        ->and(Charge::pluck('expense_id')->all())->toBe([$other->id]);
});

test('charges are a snapshot: changing areas or adding apartments later does not change past expenses', function () {
    $this->actingAs($this->admin);
    $a = apartment($this->building, '1A', 100);
    apartment($this->building, '2A', 100);
    $expense = addExpense($this->building, '100');

    $a->update(['area' => 300]);
    apartment($this->building, '3A', 500);

    expect(sharesOf($expense->fresh()))->toBe(['1A' => 5000, '2A' => 5000]);

    $later = addExpense($this->building, '90');
    expect(sharesOf($later))->toBe(['2A' => 1000, '1A' => 3000, '3A' => 5000]);
});

test('adding an expense is blocked when the building has no apartments', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.expense-form', ['building' => $this->building])
        ->assertSee('This building has no apartments yet.')
        ->set('title', 'Diesel')
        ->set('amount', '100')
        ->call('save')
        ->assertHasErrors(['apartments']);

    expect(Expense::count())->toBe(0);

    $this->get(route('admin.buildings.show', $this->building))
        ->assertSee('Add apartments to this building first.')
        ->assertDontSee(route('admin.expenses.create', $this->building));
});

test('building page lists expenses newest first and shows apartment balances', function () {
    $this->actingAs($this->admin);
    apartment($this->building, '1A', 100);
    apartment($this->building, '2A', 300);
    Expense::create(['building_id' => $this->building->id, 'title' => 'Old', 'amount_cents' => 1000, 'expense_date' => '2026-01-01'])->recalculateCharges();
    Expense::create(['building_id' => $this->building->id, 'title' => 'New', 'amount_cents' => 2000, 'expense_date' => '2026-06-01'])->recalculateCharges();

    $this->get(route('admin.buildings.show', $this->building))
        ->assertOk()
        ->assertSeeInOrder(['New', '$20.00', 'Old', '$10.00'])
        ->assertSeeInOrder(['1A', '$7.50', '2A', '$22.50']);
});

test('expense detail page shows total, date, notes and each share', function () {
    $this->actingAs($this->admin);
    apartment($this->building, '1A', 100);
    apartment($this->building, '2A', 300);
    $expense = Expense::create(['building_id' => $this->building->id, 'title' => 'Water', 'amount_cents' => 123456, 'expense_date' => '2026-03-15', 'notes' => 'Tank refill']);
    $expense->recalculateCharges();

    $this->get(route('admin.expenses.show', $expense))
        ->assertOk()
        ->assertSee(['Water', '$1,234.56', '15 Mar 2026', 'Tank refill'])
        ->assertSeeInOrder(['1A', '$308.64', '2A', '$925.92']);
});

test('owners cannot reach expense pages', function () {
    $owner = User::factory()->owner()->create();
    apartment($this->building, '1A', 100);
    $expense = Expense::create(['building_id' => $this->building->id, 'title' => 'X', 'amount_cents' => 100, 'expense_date' => '2026-01-01']);

    $this->actingAs($owner);
    $this->get(route('admin.expenses.create', $this->building))->assertForbidden();
    $this->get(route('admin.expenses.show', $expense))->assertForbidden();
    $this->get(route('admin.expenses.edit', $expense))->assertForbidden();
});

test('owner passwords need only 8 characters; the admin keeps the strong rule', function () {
    app()->detectEnvironment(fn () => 'production');
    $owner = User::factory()->owner()->create(['password' => Hash::make('old-password')]);
    $apt = apartment($this->building, '1A', 100);

    // Creating the password from a setup link: 8 characters are enough for an owner.
    $link = AccountSetup::newLink($owner);
    // (APP_ENV=production turns CSRF checks back on in tests.)
    $this->withoutMiddleware(PreventRequestForgery::class);
    $this->from($link)->post($link, ['password' => 'short12'])->assertSessionHasErrors('password');
    $this->post($link, ['password' => 'abcdefgh'])->assertRedirect('/my');
    auth()->logout();

    // An admin's setup link needs the strong rule in production.
    $other = User::factory()->admin()->create();
    $adminLink = AccountSetup::newLink($other);
    $this->from($adminLink)->post($adminLink, ['password' => 'abcdefgh'])->assertSessionHasErrors('password');

    $this->actingAs($owner->fresh());
    Livewire::test('pages::settings.security')
        ->set('current_password', 'abcdefgh')
        ->set('password', 'qwertyui')->set('password_confirmation', 'qwertyui')
        ->call('updatePassword')->assertHasNoErrors();

    $this->admin->update(['password' => Hash::make('admin-password')]);
    $this->actingAs($this->admin);
    Livewire::test('pages::settings.security')
        ->set('current_password', 'admin-password')
        ->set('password', 'qwertyui')->set('password_confirmation', 'qwertyui')
        ->call('updatePassword')->assertHasErrors(['password']);
});

test('editing an expense re-splits over the originally charged apartments using saved areas', function () {
    $a = apartment($this->building, '1A', 100);
    $b = apartment($this->building, '2A', 300);
    $expense = Expense::create(['building_id' => $this->building->id, 'title' => 'Water', 'amount_cents' => 1000, 'expense_date' => '2026-01-01']);
    $expense->recalculateCharges();

    $expense->update(['amount_cents' => 2000]);
    $expense->recalculateCharges();

    expect($expense->charges()->pluck('amount_cents', 'apartment_id')->all())->toBe([$a->id => 500, $b->id => 1500]);
});

test('an apartment added after an expense is not charged when the expense is edited', function () {
    $a = apartment($this->building, '1A', 100);
    $b = apartment($this->building, '2A', 100);
    $expense = Expense::create(['building_id' => $this->building->id, 'title' => 'Water', 'amount_cents' => 1000, 'expense_date' => '2026-01-01']);
    $expense->recalculateCharges();

    $c = apartment($this->building, '3A', 200);
    $expense->update(['amount_cents' => 3000]);
    $expense->recalculateCharges();

    expect($expense->charges()->count())->toBe(2)
        ->and($expense->charges()->where('apartment_id', $c->id)->exists())->toBeFalse()
        ->and($expense->charges()->sum('amount_cents'))->toBe(3000)
        ->and($expense->fresh()->total_area)->toBe('200.00');
});

test('a changed apartment area is ignored when the expense is edited', function () {
    $a = apartment($this->building, '1A', 100);
    $b = apartment($this->building, '2A', 300);
    $expense = Expense::create(['building_id' => $this->building->id, 'title' => 'Water', 'amount_cents' => 1000, 'expense_date' => '2026-01-01']);
    $expense->recalculateCharges();

    $a->update(['area' => 900]);
    $expense->update(['amount_cents' => 4000]);
    $expense->recalculateCharges();

    expect($expense->charges()->pluck('amount_cents', 'apartment_id')->all())->toBe([$a->id => 1000, $b->id => 3000]);
});
