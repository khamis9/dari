<?php

use App\Models\Charge;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use App\Pdf\Documents;
use App\Support\Locales;
use App\Support\Statement;
use App\Support\WhatsApp;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
| Receipt vouchers (one per payment, numbered year/sequence) and account statements, as PDF files:
| for the admin, for the client who owns the property (only theirs), and as signed links that expire
| (sent on WhatsApp).
*/

beforeEach(function () {
    config(['app.name' => 'Dari', 'building.documents.link_days' => 7]);
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00', 'Asia/Beirut'));

    $this->admin = User::factory()->admin()->create(['name' => 'Rami Admin']);
    $this->building = Property::factory()->create(['name' => 'Cedar Tower']);
    $this->owner = User::factory()->client()->create(['name' => 'Georges Haddad', 'phone' => '03123456', 'locale' => 'en']);
    $this->apt = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '3B', 'area' => 100, 'owner_id' => $this->owner->id]);

    $this->other = User::factory()->client()->create(['phone' => '03999888']);
    $this->otherApt = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '4A', 'area' => 100, 'owner_id' => $this->other->id]);
});

function receiptCharge(Property $property, int $cents, string $date, string $title = 'Diesel'): void
{
    $expense = Expense::create(['property_id' => $property->building_id ?? $property->id, 'title' => $title, 'amount_cents' => $cents, 'expense_date' => $date]);
    Charge::create(['expense_id' => $expense->id, 'property_id' => $property->id, 'amount_cents' => $cents]);
}

function receiptPay(Property $property, int $cents, string $date = '2026-06-15'): Payment
{
    return Payment::create(['property_id' => $property->id, 'amount_cents' => $cents, 'payment_date' => $date, 'method' => 'cash']);
}

function receiptWaText(string $url): string
{
    return rawurldecode(substr($url, strpos($url, '?text=') + 6));
}

function receiptSharedLink(string $text): string
{
    preg_match('#https?://\S+/d/\S+#', $text, $m);

    return $m[0];
}

// ---------------------------------------------------------------- numbering

test('receipts are numbered year/sequence; the sequence restarts each year and a number is never reused', function () {
    $first = receiptPay($this->apt, 1000);
    $second = receiptPay($this->otherApt, 2000);

    expect($first->receiptNumber())->toBe('2026/1')
        ->and($second->receiptNumber())->toBe('2026/2');

    // Deleting the last one does not free its number.
    $second->delete();
    expect(receiptPay($this->apt, 3000)->receiptNumber())->toBe('2026/3');

    // A new year starts again at 1 (Beirut time: 1 January 00:30 in Beirut is still 31 December in UTC).
    $this->travelTo(CarbonImmutable::parse('2027-01-01 00:30', 'Asia/Beirut'));
    expect(receiptPay($this->apt, 4000, '2026-12-31')->receiptNumber())->toBe('2027/1')
        ->and(receiptPay($this->apt, 5000)->receiptNumber())->toBe('2027/2');

    // Editing a payment keeps its number.
    $first->update(['amount_cents' => 1500]);
    expect($first->fresh()->receiptNumber())->toBe('2026/1');
});

test('the payment form records who collected it and what it is for; the collector is in the app, never on the PDF', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.payment-form', ['property' => $this->apt])
        ->set('amount', '120')
        ->set('description', 'Common areas, first half')
        ->set('period_from', '2026-01-01')
        ->set('period_to', '2026-06-30')
        ->call('save')
        ->assertHasNoErrors();

    $payment = Payment::sole();
    expect($payment->collected_by_id)->toBe($this->admin->id)
        ->and($payment->received_from)->toBe('Georges Haddad')
        ->and($payment->description)->toBe('Common areas, first half')
        ->and($payment->period_from->toDateString())->toBe('2026-01-01')
        ->and($payment->period_to->toDateString())->toBe('2026-06-30')
        ->and($payment->receiptNumber())->toBe('2026/1');

    // The collection log: on the property's history, the payment and the receipts list.
    $this->get(route('admin.properties.show', $this->apt))->assertOk()->assertSee('Receipt 2026/1 · Collected by Rami Admin');
    $this->get(route('admin.payments.edit', $payment))->assertOk()->assertSeeInOrder(['Receipt', '2026/1', 'Collected by', 'Rami Admin']);
    $this->get(route('admin.receipts.index'))->assertOk()->assertSee('2026/1')->assertSee('Rami Admin')->assertSee('Georges Haddad');

    // The PDF is rendered from a view that never names the collector. One language each.
    $payment->load('property.building');
    $html = view('pdf.receipt', ['payment' => $payment])->render();
    $arabic = Locales::with('ar', fn () => view('pdf.receipt', ['payment' => $payment])->render());
    expect($html)->not->toContain('Rami Admin')
        ->and($html)->toContain('2026/1')
        ->and($html)->toContain('Georges Haddad')
        ->and($html)->toContain('Common areas, first half')
        ->and($html)->toContain('One hundred and twenty US dollars')
        ->and($html)->toContain('Third-party property management')
        ->and($html)->not->toMatch('/\p{Arabic}/u')
        ->and($arabic)->toContain('فقط مئة وعشرون دولاراً أميركياً لا غير', 'إدارة أملاك الغير', 'سند قبض')
        ->and($arabic)->not->toContain('Third-party property management', 'Receipt voucher', 'One hundred');

    $statement = fn (string $locale): string => Locales::with($locale, fn () => view('pdf.statement', [
        'statement' => Statement::forProperty($this->apt, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31')),
    ])->render());
    expect($statement('en'))->toContain('Statement of account', 'Opening balance')->not->toMatch('/\p{Arabic}/u')
        ->and($statement('ar'))->toContain('كشف حساب', 'الرصيد الافتتاحي')->not->toContain('Statement of account', 'Opening balance');
});

test('a period on the receipt needs both dates, in order', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.payment-form', ['property' => $this->apt])
        ->set('amount', '50')
        ->set('period_from', '2026-06-01')
        ->call('save')
        ->assertHasErrors(['period_to' => 'required_with'])
        ->set('period_to', '2026-05-01')
        ->call('save')
        ->assertHasErrors(['period_to' => 'after_or_equal']);

    expect(Payment::count())->toBe(0);
});

test('the receipts log searches by number, client and collector, and is for admins only', function () {
    $this->actingAs($this->admin);
    receiptPay($this->apt, 1000);
    receiptPay($this->otherApt, 2000)->forceFill(['received_from' => 'Someone Else'])->save();

    Livewire::test('pages::admin.receipts')
        ->set('search', '2026/2')->assertSee('Someone Else')->assertDontSee('Georges Haddad')
        ->set('search', 'georges')->assertSee('Georges Haddad')->assertDontSee('Someone Else')
        ->set('search', 'rami')->assertSee('Georges Haddad')->assertSee('Someone Else');

    $this->actingAs($this->owner)->get(route('admin.receipts.index'))->assertForbidden();
});

// ---------------------------------------------------------------- the PDFs

test('the receipt is a real PDF with the Arabic and Latin fonts embedded, downloaded as a file', function () {
    $payment = receiptPay($this->apt, 123456);

    // In the app's language unless another is asked for; Arabic has its own font.
    $arabic = $this->actingAs($this->admin)->get(route('documents.receipt', ['payment' => $payment, 'lang' => 'ar']))->assertOk()->getContent();
    expect($arabic)->toStartWith('%PDF-')->toContain('IBMPlexSansArabic');

    $this->get(route('documents.receipt', ['payment' => $payment, 'print' => 1]))
        ->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename="receipt-2026-1.pdf"');

    $response = $this->actingAs($this->admin)->get(route('documents.receipt', $payment))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="receipt-2026-1.pdf"');

    $pdf = $response->getContent();
    expect($pdf)->toStartWith('%PDF-')
        // English is set in Plus Jakarta Sans only; Arabic in IBM Plex Sans Arabic (shaped by mPDF's OpenType engine).
        ->and($pdf)->toContain('PlusJakartaSans')
        ->and($pdf)->not->toContain('IBMPlexSansArabic');
});

test('statement: opening balance, every charge and payment of the period with the running balance, closing balance', function () {
    receiptCharge($this->apt, 10000, '2025-12-01');                 // before the period
    receiptPay($this->apt, 4000, '2025-12-20');                     // before the period: opening = 60.00
    receiptCharge($this->apt, 25050, '2026-02-01', 'Elevator');
    receiptPay($this->apt, 30000, '2026-03-10');
    receiptCharge($this->apt, 999, '2026-07-01');                   // after the period
    receiptCharge($this->otherApt, 50000, '2026-02-01');            // someone else's

    $s = Statement::forProperty($this->apt, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-06-30'));

    expect($s->openingCents)->toBe(6000)
        ->and($s->rows)->toHaveCount(2)
        ->and($s->rows[0]['title'])->toBe('Elevator')
        ->and($s->rows[0]['balance'])->toBe(31050)
        ->and($s->rows[1]['payment'])->toBe(30000)
        ->and($s->rows[1]['receipt'])->toBe('2026/2')
        ->and($s->rows[1]['balance'])->toBe(1050)
        ->and($s->chargesCents())->toBe(25050)
        ->and($s->paymentsCents())->toBe(30000)
        ->and($s->closingCents())->toBe(1050);

    // The client's statement covers all their properties.
    $villa = Property::create(['type' => 'villa', 'name' => 'Villa Faqra', 'owner_id' => $this->owner->id]);
    receiptCharge($villa, 7000, '2026-04-01', 'Garden');

    $all = Statement::forClient($this->owner, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-06-30'));
    expect($all->properties)->toHaveCount(2)
        ->and($all->showsProperty())->toBeTrue()
        ->and($all->closingCents())->toBe(8050);

    $this->actingAs($this->owner)
        ->get(route('documents.statements.client', ['client' => $this->owner, 'from' => '2026-01-01', 'to' => '2026-06-30']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="statement-2026-01-01-2026-06-30.pdf"');
});

test('a statement period must be real dates in order', function () {
    $this->actingAs($this->admin)
        ->get(route('documents.statements.property', ['property' => $this->apt, 'from' => '2026-06-30', 'to' => '2026-01-01']))
        ->assertSessionHasErrors('to');

    Livewire::test('account-statement', ['property' => $this->apt])
        ->set('from', '2026-06-30')
        ->set('to', '2026-01-01')
        ->assertHasErrors(['to' => 'after_or_equal'])
        ->assertDontSee('Download PDF');
});

// ---------------------------------------------------------------- who may open them

test('a client opens their own receipt and statements, never another client\'s (404)', function () {
    $mine = receiptPay($this->apt, 1000);
    $theirs = receiptPay($this->otherApt, 1000);

    $this->actingAs($this->owner);

    $this->get(route('documents.receipt', $mine))->assertOk();
    $this->get(route('documents.statements.property', $this->apt))->assertOk();
    $this->get(route('documents.statements.client', $this->owner))->assertOk();

    $this->get(route('documents.receipt', $theirs))->assertNotFound();
    $this->get(route('documents.statements.property', $this->otherApt))->assertNotFound();
    $this->get(route('documents.statements.client', $this->other))->assertNotFound();
    $this->get(route('documents.statements.property', $this->building))->assertNotFound();
    $this->get(route('documents.statements.client', $this->admin))->assertNotFound();

    // Nor through the statement card.
    Livewire::test('account-statement', ['property' => $this->otherApt])->assertNotFound();
    Livewire::test('account-statement', ['client' => $this->other])->assertNotFound();
});

test('guests are sent to the login page', function () {
    $this->get(route('documents.receipt', receiptPay($this->apt, 1000)))->assertRedirect(route('login'));
    $this->get(route('documents.statements.client', $this->owner))->assertRedirect(route('login'));
});

test('the client sees each payment\'s receipt in their history, as a PDF link', function () {
    $payment = receiptPay($this->apt, 1000);

    $this->actingAs($this->owner)->get(route('client.properties.show', $this->apt))
        ->assertOk()
        ->assertSee('Receipt 2026/1')
        ->assertSee(route('documents.receipt', $payment), false)
        ->assertSee('Statement of account');
});

// ---------------------------------------------------------------- WhatsApp links

test('after a payment, "Send receipt PDF on WhatsApp" sends the client a signed link that expires', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.payment-form', ['property' => $this->apt])
        ->set('amount', '75')
        ->call('save');

    $page = Livewire::test('pages::admin.property', ['property' => $this->apt->fresh()]);
    $page->assertSee('Send receipt PDF on WhatsApp')->assertSee('Receipt 2026/1');

    $url = $page->instance()->receiptPdfUrl;
    expect($url)->toStartWith('https://wa.me/9613123456?text=');

    $text = receiptWaText($url);
    expect($text)->toContain('Receipt voucher 2026/1')
        ->and($text)->toContain('$75.00')
        ->and($text)->toContain('valid for 7 days');

    $link = receiptSharedLink($text);
    auth()->logout();

    // Opens without logging in, shown in the browser.
    $this->get($link)->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename="receipt-2026-1.pdf"');

    // Still valid just before the end of day 7, expired after it.
    $this->travel(7)->days();
    $this->travel(-1)->minutes();
    $this->get($link)->assertOk();
    $this->travel(2)->minutes();
    $this->get($link)->assertForbidden();
});

test('a signed link cannot be changed to open another receipt or another period', function () {
    $mine = receiptPay($this->apt, 1000);
    $theirs = receiptPay($this->otherApt, 1000);

    $link = Documents::sharedReceiptUrl($mine);
    $this->get($link)->assertOk();
    $this->get(str_replace('/receipts/'.$mine->id, '/receipts/'.$theirs->id, $link))->assertForbidden();

    $statement = Documents::sharedStatementUrl($this->apt, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-03-31'));
    $this->get($statement)->assertOk();
    $this->get(str_replace('to=2026-03-31', 'to=2026-12-31', $statement))->assertForbidden();

    // No signature at all.
    $this->get(route('documents.shared.receipt', $mine))->assertForbidden();
});

test('the statement goes to the client on WhatsApp in their language; a client shares their own', function () {
    $this->owner->update(['locale' => 'ar']);
    $this->actingAs($this->admin);

    $card = Livewire::test('account-statement', ['client' => $this->owner])
        ->set('from', '2026-01-01')
        ->set('to', '2026-06-30')
        ->assertSee('Send statement on WhatsApp');

    $text = receiptWaText($card->instance()->whatsappUrl);
    expect($card->instance()->whatsappUrl)->toStartWith('https://wa.me/9613123456?text=')
        ->and($text)->toContain('كشف حسابك من 1 يناير 2026 إلى 30 يونيو 2026')
        ->and($text)->toContain('جميع عقاراتك');

    $link = receiptSharedLink($text);
    expect($link)->toContain('lang=ar');

    // The admin may choose English instead: the message and the PDF both.
    $english = receiptWaText(WhatsApp::statementUrl($this->owner, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-06-30'), 'en'));
    expect($english)->toContain('Your statement of account from 1 January 2026')
        ->and(receiptSharedLink($english))->toContain('lang=en');
    $card->assertSee(e(WhatsApp::statementUrl($this->owner, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-06-30'), 'en')), false);

    auth()->logout();
    $this->get($link)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->travel(8)->days();
    $this->get($link)->assertForbidden();

    // The client shares their own statement with whoever they pick (no number in the link).
    $this->travelBack();
    $this->actingAs($this->owner);
    $own = Livewire::test('account-statement', ['property' => $this->apt])->assertSee('Share on WhatsApp');
    expect($own->instance()->whatsappUrl)->toStartWith('https://wa.me/?text=');
});
