<?php

use App\Enums\AdminAlert;
use App\Enums\PettyCashStatus;
use App\Models\Attachment;
use App\Models\PettyCashEntry;
use App\Models\User;
use App\Notifications\Admin\PettyCashAwaitingApproval;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Petty cash: cash given to an admin, their spendings with a receipt, and the approval that makes them count.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-14 10:00:00', 'Asia/Beirut'));
    Storage::fake('local');

    $this->admin = User::factory()->admin()->create(['name' => 'Hussein', 'locale' => 'en']);
    $this->maya = User::factory()->admin()->create(['name' => 'Maya Saab', 'locale' => 'en']);
});

function given(User $holder, int $cents, string $date = '2026-12-01'): PettyCashEntry
{
    return PettyCashEntry::create(['holder_id' => $holder->id, 'kind' => PettyCashEntry::GIVEN, 'amount_cents' => $cents, 'entry_date' => $date])->fresh();
}

function spent(User $holder, int $cents, string $description = 'Light bulbs', string $date = '2026-12-10'): PettyCashEntry
{
    $entry = PettyCashEntry::create(['holder_id' => $holder->id, 'kind' => PettyCashEntry::SPENT, 'amount_cents' => $cents, 'entry_date' => $date, 'description' => $description, 'recorded_by_id' => $holder->id]);
    $entry->attachFiles([UploadedFile::fake()->image('receipt.jpg', 600, 400)]);

    return $entry->fresh();
}

/** @return array{balance: int, pending: int} */
function held(User $holder): array
{
    $row = PettyCashEntry::holders()->first(fn (array $row) => $row['holder']->is($holder));

    return ['balance' => $row['balance'], 'pending' => $row['pending']];
}

test('cash given counts at once; a spending only once it is approved', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.petty-cash-form', ['kind' => 'given'])
        ->call('save')->assertHasErrors(['holder_id', 'amount'])
        ->set('holder_id', (string) $this->maya->id)->set('amount', '500')->call('save')->assertHasNoErrors()
        ->assertRedirect(route('admin.petty-cash.holder', $this->maya));
    expect(held($this->maya))->toBe(['balance' => 50000, 'pending' => 0])
        ->and(PettyCashEntry::sole()->recorded_by_id)->toBe($this->admin->id);

    Livewire::actingAs($this->maya)->test('pages::admin.petty-cash-form', ['kind' => 'spent'])
        ->set('amount', '64.50')->set('description', 'Light bulbs')
        ->set('pickedDocuments', [UploadedFile::fake()->image('receipt.jpg', 600, 400)])
        ->call('save')->assertHasNoErrors();

    $entry = PettyCashEntry::where('kind', 'spent')->sole();
    expect($entry->status)->toBe(PettyCashStatus::Pending)
        ->and($entry->holder_id)->toBe($this->maya->id)
        ->and($entry->attachments()->count())->toBe(1)
        ->and(held($this->maya))->toBe(['balance' => 50000, 'pending' => 6450]);

    // The other admin is told, not the one who spent it.
    expect($this->maya->notifications()->count())->toBe(0)
        ->and(PettyCashAwaitingApproval::render($this->admin->notifications()->sole()->data['params']))->toBe('Maya Saab spent $64.50 from petty cash: Light bulbs. Awaiting approval');
    $this->actingAs($this->admin)->get(route('admin.petty-cash.index'))->assertOk()->assertSee('Light bulbs')->assertSee('$500.00');
    $this->get(route('admin.services.index'))->assertOk()->assertSee('1 to approve');

    Livewire::test('pages::admin.petty-cash-entry', ['entry' => $entry])->assertSee('Light bulbs')->call('approve');

    expect($entry->fresh()->status)->toBe(PettyCashStatus::Approved)
        ->and($entry->fresh()->decided_by_id)->toBe($this->admin->id)
        ->and(held($this->maya))->toBe(['balance' => 43550, 'pending' => 0])
        ->and($this->admin->notifications()->count())->toBe(0);
});

test('a spending needs a receipt, a description and a date that is not in the future', function () {
    Livewire::actingAs($this->maya)->test('pages::admin.petty-cash-form', ['kind' => 'spent'])
        ->set('amount', '0')->set('entry_date', '2026-12-15')
        ->call('save')->assertHasErrors(['amount', 'description', 'entry_date'])
        ->set('amount', '5')->set('entry_date', '2026-12-14')->set('description', 'Stamps')
        ->call('save')->assertHasErrors('documents');

    expect(PettyCashEntry::count())->toBe(0);
});

test('a rejected spending tells why, and waits for approval again once its holder corrects it', function () {
    given($this->maya, 10000);
    $entry = spent($this->maya, 9900);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.petty-cash-entry', ['entry' => $entry])
        ->call('reject')->assertHasErrors('reason')
        ->set('reason', 'The receipt says 39')->call('reject')->assertHasNoErrors()
        ->assertSee('The receipt says 39');
    expect($entry->fresh()->status)->toBe(PettyCashStatus::Rejected)->and(held($this->maya)['balance'])->toBe(10000);

    // Only its holder changes it.
    $this->get(route('admin.petty-cash.edit', $entry))->assertForbidden();

    $receipt = $entry->attachments()->sole();
    Livewire::actingAs($this->maya)->test('pages::admin.petty-cash-form', ['entry' => $entry->fresh()])
        ->assertSee('The receipt says 39')
        ->set('amount', '39')
        ->call('removeAttachment', $receipt->id)->call('save')->assertHasErrors('documents')
        ->set('pickedDocuments', [UploadedFile::fake()->image('clear.jpg', 600, 400)])
        ->call('save')->assertHasNoErrors();

    $entry->refresh();
    expect($entry->status)->toBe(PettyCashStatus::Pending)
        ->and($entry->rejection_reason)->toBeNull()
        ->and($entry->amount_cents)->toBe(3900)
        ->and($entry->attachments()->pluck('name')->all())->toBe(['clear.jpg'])
        ->and($this->admin->notifications()->count())->toBe(1);
    Storage::disk('local')->assertMissing($receipt->path);
});

test('what changed since the admin opened it is not approved unseen, and it is decided once', function () {
    $entry = spent($this->maya, 1000);
    $this->actingAs($this->admin);

    $page = Livewire::test('pages::admin.petty-cash-entry', ['entry' => $entry]);
    $entry->update(['amount_cents' => 90000]);
    $page->call('approve');
    expect($entry->fresh()->status)->toBe(PettyCashStatus::Pending);

    // Looked at again, as it is now.
    $page->call('approve');
    expect($entry->fresh()->status)->toBe(PettyCashStatus::Approved);
    $page->set('reason', 'No')->call('reject');
    expect($entry->fresh()->status)->toBe(PettyCashStatus::Approved);
});

test('an approved spending is fixed, for its holder too', function () {
    $entry = spent($this->maya, 1000);
    $this->actingAs($this->maya);

    $form = Livewire::test('pages::admin.petty-cash-form', ['entry' => $entry]);
    $delete = Livewire::test('pages::admin.petty-cash-form', ['entry' => $entry]);

    // Any admin approves, their own too.
    Livewire::test('pages::admin.petty-cash-entry', ['entry' => $entry])->call('approve');
    expect($entry->fresh()->status)->toBe(PettyCashStatus::Approved);

    $form->set('amount', '1')->call('save')->assertForbidden();
    $delete->call('delete')->assertForbidden();
    $this->get(route('admin.petty-cash.edit', $entry))->assertForbidden();
    expect($entry->fresh()->amount_cents)->toBe(1000);
});

test('a holder’s page shows the running balance, below zero as owed to them', function () {
    given($this->maya, 10000, '2026-12-01');
    spent($this->maya, 12500, 'Cleaning products', '2026-12-05')->forceFill(['status' => PettyCashStatus::Approved])->save();
    spent($this->maya, 700, 'Parking', '2026-12-06');

    expect(held($this->maya))->toBe(['balance' => -2500, 'pending' => 700]);
    $this->actingAs($this->admin)->get(route('admin.petty-cash.holder', $this->maya))->assertOk()
        ->assertSee('Owed to them')->assertSee('$25.00')
        ->assertSeeInOrder(['Parking', 'Cleaning products', 'Cash given'])
        // Maya's own page has the button, not someone else's view of it.
        ->assertDontSeeHtml('data-test="record-spending"');
    $this->actingAs($this->maya)->get(route('admin.petty-cash.holder', $this->maya))->assertSeeHtml('data-test="record-spending"');
});

test('cash given can be corrected or deleted by any admin; a pending spending goes with its receipt', function () {
    $cash = given($this->maya, 10000);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.petty-cash-form', ['entry' => $cash])->set('amount', '80')->call('save')->assertHasNoErrors();
    expect(held($this->maya)['balance'])->toBe(8000);
    Livewire::test('pages::admin.petty-cash-form', ['entry' => $cash->fresh()])->call('delete');
    expect(PettyCashEntry::count())->toBe(0);

    $entry = spent($this->maya, 1000);
    PettyCashAwaitingApproval::sendFor($entry);
    $path = $entry->attachments()->sole()->path;
    Livewire::actingAs($this->maya)->test('pages::admin.petty-cash-form', ['entry' => $entry])->call('delete');

    expect(PettyCashEntry::count())->toBe(0)->and(Attachment::count())->toBe(0)->and($this->admin->notifications()->count())->toBe(0);
    Storage::disk('local')->assertMissing($path);
});

test('the switch in Settings turns the alert off', function () {
    $this->admin->forceFill(['muted_alerts' => [AdminAlert::PettyCash->value]])->save();
    $this->actingAs($this->maya);

    PettyCashAwaitingApproval::sendFor(spent($this->maya, 1000));

    expect($this->admin->notifications()->count())->toBe(0);
    $this->actingAs($this->admin)->get(route('admin.notification-settings.edit'))->assertOk()
        ->assertSee('Petty cash to approve')->assertSee('Follow-up payments due');
});

test('nobody but an admin sees petty cash', function (string $role) {
    $entry = spent($this->maya, 1000);
    $user = User::factory()->{$role}()->create();
    $this->actingAs($user);

    foreach ([
        route('admin.petty-cash.index'), route('admin.petty-cash.create', 'given'), route('admin.petty-cash.create', 'spent'),
        route('admin.petty-cash.holder', $this->maya), route('admin.petty-cash.show', $entry), route('admin.petty-cash.edit', $entry),
    ] as $url) {
        $this->get($url)->assertForbidden();
    }

    foreach ([['petty-cash', []], ['petty-cash-form', ['kind' => 'spent']], ['petty-cash-holder', ['holder' => $this->maya]], ['petty-cash-entry', ['entry' => $entry]]] as [$page, $params]) {
        Livewire::test('pages::admin.'.$page, $params)->assertForbidden();
    }
})->with(['client', 'tenant', 'concierge']);
