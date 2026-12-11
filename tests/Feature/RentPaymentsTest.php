<?php

use App\Models\Payment;
use App\Models\Property;
use App\Models\RentPayment;
use App\Models\User;
use App\Pdf\Documents;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| Rent payments: against one installment, in part or in full (never more), each with a receipt voucher from
| the company's one voucher book. The PDF opens for the admin and the lease's tenant only.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-02-10 10:00:00', 'Asia/Beirut'));
    $this->admin = User::factory()->admin()->create(['name' => 'Georges']);
    $this->client = User::factory()->client()->create(['name' => 'Nadine Owner']);
    $this->tenant = User::factory()->tenant()->create(['name' => 'Rami Haddad', 'phone' => '03123456', 'locale' => 'en']);
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
    $this->unit = Property::factory()->unitOf($this->building, $this->client)->create(['name' => '3B', 'area' => 120]);
    // Quarterly, $2,400 a year: $600 each quarter.
    $this->lease = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $this->tenant->id, 'frequency_months' => 3]);
    $this->first = $this->lease->installments()->first();
    $this->actingAs($this->admin);
});

test('a part of the rent can be paid, then the rest; the form starts with what is left', function () {
    Livewire::test('pages::admin.rent-payment-form', ['installment' => $this->first])
        ->assertSet('amount', '600.00')
        ->set('amount', '250')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.leases.show', $this->lease));

    expect($this->first->fresh()->remainingCents())->toBe(35000)
        ->and($this->first->fresh()->status())->toBe('overdue');

    Livewire::test('pages::admin.rent-payment-form', ['installment' => $this->first->fresh()])
        ->assertSet('amount', '350.00')
        ->call('save')
        ->assertHasNoErrors();

    $first = $this->first->fresh();
    expect($first->isPaid())->toBeTrue()
        ->and($first->status())->toBe('paid')
        ->and(RentPayment::count())->toBe(2)
        ->and(RentPayment::first())->collected_by_id->toBe($this->admin->id)->received_from->toBe('Rami Haddad')->method->toBe('cash');

    // Nothing is left on it: no form.
    Livewire::test('pages::admin.rent-payment-form', ['installment' => $first])->assertNotFound();
});

test('a payment can never be more than what is left on the installment, also when edited', function () {
    Livewire::test('pages::admin.rent-payment-form', ['installment' => $this->first])
        ->set('amount', '600.01')
        ->call('save')
        ->assertHasErrors(['amount']);

    $payment = payRent($this->first, 40000);

    Livewire::test('pages::admin.rent-payment-form', ['rentPayment' => $payment])
        ->assertSet('amount', '400.00')
        ->set('amount', '600')
        ->call('save')
        ->assertHasNoErrors();
    expect($payment->fresh()->amount_cents)->toBe(60000);

    Livewire::test('pages::admin.rent-payment-form', ['rentPayment' => $payment->fresh()])
        ->set('amount', '700')
        ->call('save')
        ->assertHasErrors(['amount']);
});

test('rent payments are not part of the owner\'s balance', function () {
    payRent($this->first, 60000);

    expect($this->unit->fresh()->balanceCents())->toBe(0);
});

test('rent receipts share one voucher book with property payments', function () {
    $propertyPayment = Payment::create(['property_id' => $this->unit->id, 'amount_cents' => 1000, 'payment_date' => '2026-02-01', 'method' => 'cash']);
    $rent = payRent($this->first, 60000);
    $next = Payment::create(['property_id' => $this->unit->id, 'amount_cents' => 1000, 'payment_date' => '2026-02-01', 'method' => 'cash']);

    expect([$propertyPayment->receiptNumber(), $rent->receiptNumber(), $next->receiptNumber()])->toBe(['2026/1', '2026/2', '2026/3']);
});

test('after saving, the lease page offers the receipt on WhatsApp and as a PDF', function () {
    Livewire::test('pages::admin.rent-payment-form', ['installment' => $this->first])
        ->set('amount', '600')
        ->call('save');

    $page = Livewire::test('pages::admin.lease', ['lease' => $this->lease])
        ->assertSee('Payment saved')
        ->assertSeeHtml('data-test="rent-receipt-card"')
        ->assertSeeHtml('2026/1</bdi>')
        ->assertSee('Send receipt PDF on WhatsApp');

    $payment = RentPayment::sole();
    $text = rawurldecode(\Illuminate\Support\Str::after(App\Support\WhatsApp::rentReceiptPdfUrl($payment), '?text='));
    expect(App\Support\WhatsApp::rentReceiptPdfUrl($payment))->toStartWith('https://wa.me/9613123456?text=')
        ->and($text)->toContain('Receipt voucher 2026/1')
        ->and($text)->toContain('Sahat Residence')
        ->and($text)->toContain('1 January 2026 – 31 March 2026')
        ->and($text)->toContain('$600.00');

    expect(rawurldecode(App\Support\WhatsApp::rentReceiptUrl($payment)))->toContain('This period is fully paid.');
});

test('the rent receipt is a PDF for the admin and the lease\'s tenant only', function () {
    $payment = payRent($this->first, 60000);
    $other = User::factory()->tenant()->create();

    $this->get(route('documents.rent-receipt', $payment))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="receipt-2026-1.pdf"');

    $this->actingAs($this->tenant)->get(route('documents.rent-receipt', $payment))->assertOk();
    $this->actingAs($other)->get(route('documents.rent-receipt', $payment))->assertNotFound();
    // The property's owner sees the rent collected, not the tenant's receipts.
    $this->actingAs($this->client)->get(route('documents.rent-receipt', $payment))->assertNotFound();
});

test('the rent receipt voucher says rent, the period, the tenant and the rental department', function () {
    $payment = payRent($this->first, 60000)->load('lease.property.building', 'installment');

    $html = view('pdf.receipt', ['rentPayment' => $payment])->render();

    expect($html)->toContain('Rental management')
        ->and($html)->toContain('Rami Haddad')
        ->and($html)->toContain('1 January 2026 – 31 March 2026')
        ->and($html)->toContain('2026/1')
        ->and($html)->toContain('Six hundred');
});

test('a signed rent receipt link opens without logging in, and cannot be changed to another receipt', function () {
    $mine = payRent($this->first, 30000);
    $theirs = payRent($this->first, 30000);

    $link = Documents::sharedRentReceiptUrl($mine);
    auth()->logout();

    $this->get($link)->assertOk()->assertHeader('Content-Disposition', 'inline; filename="receipt-2026-1.pdf"');
    $this->get(str_replace('/rent-receipts/'.$mine->id, '/rent-receipts/'.$theirs->id, $link))->assertForbidden();
    $this->get(route('documents.shared.rent-receipt', $mine))->assertForbidden();
});

test('the receipts log lists rent receipts too, marked rent, in number order', function () {
    Payment::create(['property_id' => $this->unit->id, 'amount_cents' => 1000, 'payment_date' => '2026-02-01', 'method' => 'cash']);
    payRent($this->first, 60000);

    Livewire::test('pages::admin.receipts')
        ->assertSeeInOrder(['2026/2', '2026/1'])
        ->assertSee('Rent')
        ->set('search', 'Rami')
        ->assertSee('2026/2')
        ->assertDontSee('2026/1');

    expect(Livewire::test('pages::admin.receipts')->instance()->total)->toBe(2);
});

test('a rent payment can be deleted: that rent is due again', function () {
    $payment = payRent($this->first, 60000);

    Livewire::test('pages::admin.rent-payment-form', ['rentPayment' => $payment])
        ->call('delete')
        ->assertRedirect(route('admin.leases.show', $this->lease));

    expect(RentPayment::count())->toBe(0)
        ->and($this->first->fresh()->remainingCents())->toBe(60000);
});

test('only the admin records rent payments', function () {
    $this->actingAs($this->tenant)->get(route('admin.rent-payments.create', $this->first))->assertForbidden();
    $this->actingAs($this->client)->get(route('admin.rentals.index'))->assertForbidden();
});
