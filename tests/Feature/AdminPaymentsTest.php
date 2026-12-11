<?php

use App\Models\Charge;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use App\Support\WhatsApp;
use Livewire\Livewire;

beforeEach(function () {
    config(['app.name' => 'Dari']);
    $this->admin = User::factory()->admin()->create();
    $this->building = Property::factory()->create(['name' => 'Cedar Tower']);
    $this->owner = User::factory()->client()->create(['phone' => '03123456', 'locale' => null]);
    $this->apt = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '3B', 'area' => 100, 'owner_id' => $this->owner->id]);

    // $150.00 owed.
    $expense = Expense::create(['property_id' => $this->building->id, 'title' => 'Diesel', 'amount_cents' => 15000, 'expense_date' => '2026-12-01']);
    Charge::create(['expense_id' => $expense->id, 'property_id' => $this->apt->id, 'amount_cents' => 15000]);

    $this->actingAs($this->admin);
});

function recordPayment(Property $apt, string $amount, string $notes = ''): Payment
{
    Livewire::test('pages::admin.payment-form', ['property' => $apt])
        ->set('amount', $amount)
        ->set('notes', $notes)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.properties.show', $apt));

    return Payment::latest('id')->firstOrFail();
}

/** The decoded ?text= of a wa.me link. */
function waText(string $url): string
{
    return rawurldecode(substr($url, strpos($url, '?text=') + 6));
}

test('recording a payment reduces the balance; Arabic digits, decimal comma, Beirut date, cash', function () {
    Livewire::test('pages::admin.payment-form', ['property' => $this->apt])
        ->assertSet('payment_date', now('Asia/Beirut')->toDateString());

    $payment = recordPayment($this->apt, '١٠٠,٥٠', 'December');

    expect($payment->amount_cents)->toBe(10050)
        ->and($payment->method)->toBe('cash')
        ->and($payment->notes)->toBe('December')
        ->and($payment->payment_date->toDateString())->toBe(now('Asia/Beirut')->toDateString())
        ->and($this->apt->balanceCents())->toBe(4950);

    $this->get(route('admin.properties.show', $this->apt))
        ->assertOk()
        ->assertSee('$49.50')
        ->assertSeeInOrder(['Payment', 'Diesel']);
});

test('invalid amounts are rejected', function (string $amount) {
    Livewire::test('pages::admin.payment-form', ['property' => $this->apt])
        ->set('amount', $amount)
        ->call('save')
        ->assertHasErrors('amount');

    expect(Payment::count())->toBe(0);
})->with(['', '0', 'abc', '1.234', '-5']);

test('editing and deleting a payment updates the balance', function () {
    $payment = recordPayment($this->apt, '100');
    expect($this->apt->balanceCents())->toBe(5000);

    Livewire::test('pages::admin.payment-form', ['payment' => $payment])
        ->assertSet('amount', '100.00')
        ->set('amount', '120')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.properties.show', $this->apt));
    expect($this->apt->balanceCents())->toBe(3000);

    Livewire::test('pages::admin.payment-form', ['payment' => $payment])
        ->call('delete')
        ->assertRedirect(route('admin.properties.show', $this->apt));
    expect(Payment::count())->toBe(0)
        ->and($this->apt->balanceCents())->toBe(15000);
});

test('paying more than the balance leaves a credit', function () {
    recordPayment($this->apt, '200');

    expect($this->apt->balanceCents())->toBe(-5000);

    $this->get(route('admin.properties.show', $this->apt))->assertSee('Credit')->assertSee('$50.00');
    $this->get(route('admin.buildings.show', $this->building))->assertSee('Credit')->assertSee('$50.00');
});

test('after saving, the apartment page shows the receipt link with the international phone and amounts', function () {
    $this->owner->update(['locale' => 'en']);
    $payment = recordPayment($this->apt, '100');

    $url = WhatsApp::receiptUrl($payment);
    expect($url)->toStartWith('https://wa.me/9613123456?text=')
        ->and(waText($url))->toContain('Cedar Tower', '3B', 'Amount received: $100.00', 'Remaining balance: $50.00', "Thank you.\nDari");

    // save() flashes the payment id; the apartment page then shows the receipt button.
    expect(session('receipt_payment_id'))->toBe($payment->id);

    $this->withSession(['receipt_payment_id' => $payment->id])
        ->get(route('admin.properties.show', $this->apt))
        ->assertSee('Send receipt on WhatsApp')
        ->assertSee(e($url), false);

    $this->flushSession()->get(route('admin.properties.show', $this->apt))->assertDontSee('Send receipt on WhatsApp');
});

test('receipt after overpaying shows the credit', function () {
    $this->owner->update(['locale' => 'en']);

    expect(waText(WhatsApp::receiptUrl(recordPayment($this->apt, '175'))))->toContain('Credit: $25.00');
});

test('reminder link has the international phone and current balance', function () {
    $this->owner->update(['locale' => 'en']);

    $url = WhatsApp::reminderUrl($this->apt);
    expect($url)->toStartWith('https://wa.me/9613123456?text=')
        ->and(waText($url))->toContain('Cedar Tower', '3B', 'Remaining balance: $150.00');

    $this->get(route('admin.properties.show', $this->apt))
        ->assertSee('WhatsApp reminder')
        ->assertSee(e($url), false);
});

test('reminder button is hidden when the balance is zero or in credit', function (string $paid) {
    recordPayment($this->apt, $paid);

    $this->get(route('admin.properties.show', $this->apt))
        ->assertOk()
        ->assertDontSee('WhatsApp reminder');

    expect(Livewire::test('pages::admin.property', ['property' => $this->apt])->instance()->reminderUrl)->toBeNull();
})->with(['zero' => '150', 'credit' => '175']);

test('messages default to Arabic and are percent-encoded UTF-8', function () {
    $url = WhatsApp::reminderUrl($this->apt);
    $query = substr($url, strpos($url, '?text=') + 6);

    // Only unreserved ASCII and %XX escapes: no raw Arabic, spaces or new lines in the URL.
    expect($query)->toMatch('/^[A-Za-z0-9\-_.~%]+$/')
        ->and($query)->toContain(rawurlencode('الرصيد المتبقي'), '%0A')
        ->and(waText($url))->toContain('البناية: Cedar Tower', 'الشقة: 3B', "الرصيد المتبقي: \u{200E}\$150.00", "شكرًا لك.\nداري")
        ->and(mb_check_encoding(waText($url), 'UTF-8'))->toBeTrue();
});

test('building page lists latest payments newest first', function () {
    $other = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '7C', 'area' => 80]);
    Payment::create(['property_id' => $this->apt->id, 'amount_cents' => 1111, 'payment_date' => '2026-11-01', 'method' => 'cash']);
    Payment::create(['property_id' => $other->id, 'amount_cents' => 2222, 'payment_date' => '2026-12-05', 'method' => 'cash']);

    $this->get(route('admin.buildings.show', $this->building))
        ->assertSeeInOrder(['Payments', '7C', '$22.22', '3B', '$11.11', 'Announcements'])
        ->assertSee(route('admin.properties.show', $this->apt));
});

test('owners get 403 on apartment and payment pages', function () {
    $payment = Payment::create(['property_id' => $this->apt->id, 'amount_cents' => 100, 'payment_date' => '2026-12-01', 'method' => 'cash']);
    $this->actingAs($this->owner);

    $this->get(route('admin.properties.show', $this->apt))->assertForbidden();
    $this->get(route('admin.payments.create', $this->apt))->assertForbidden();
    $this->get(route('admin.payments.edit', $payment))->assertForbidden();
});

test('"Full balance" fills the amount with what the apartment owes, and only shows when it owes', function () {
    $page = Livewire::test('pages::admin.payment-form', ['property' => $this->apt])
        ->assertSee('Full balance')
        ->assertSee('$150.00')
        ->call('fillFullBalance')
        ->assertSet('amount', '150.00');

    recordPayment($this->apt, '150');
    expect($this->apt->balanceCents())->toBe(0);

    // Settled: no button, and the method does nothing.
    Livewire::test('pages::admin.payment-form', ['property' => $this->apt])
        ->assertDontSee('Full balance')
        ->call('fillFullBalance')
        ->assertSet('amount', '');

    // In credit: still no button.
    recordPayment($this->apt, '20');
    Livewire::test('pages::admin.payment-form', ['property' => $this->apt])->assertDontSee('Full balance');
});

test('"Full balance" is not offered when editing a payment', function () {
    $payment = recordPayment($this->apt, '40');

    Livewire::test('pages::admin.payment-form', ['payment' => $payment])->assertDontSee('Full balance');
});

test('"Payment saved" names the amount paid', function () {
    $payment = recordPayment($this->apt, '1234.50');

    $this->withSession(['receipt_payment_id' => $payment->id])
        ->get(route('admin.properties.show', $this->apt))
        ->assertOk()
        ->assertSee('Payment saved: ', false)
        ->assertSee('$1,234.50');
});
