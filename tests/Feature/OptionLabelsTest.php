<?php

use App\Enums\ContractType;
use App\Enums\MaintenanceStatus;
use App\Enums\OptionList;
use App\Enums\PettyCashStatus;
use App\Enums\ServiceFrequency;
use App\Enums\ServiceStatus;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Option;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Service;
use App\Models\User;
use App\Notifications\MaintenanceStatusChanged;
use App\Support\Locales;
use App\Support\Options;
use App\Support\WhatsApp;
use Livewire\Livewire;

/*
| A renamed option shows its new name wherever the name stands alone, in the reader's language; until then every
| place keeps the wording it had.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['locale' => 'en']);
    $this->client = User::factory()->client()->create(['locale' => 'en', 'phone' => '03123456']);
    $this->building = Property::factory()->create(['name' => 'Cedar Tower', 'region' => 'metn']);
    $this->unit = Property::factory()->unitOf($this->building, $this->client)->create(['name' => '3B']);
    $this->actingAs($this->admin);
});

function rename_option(OptionList $list, string $value, string $en, string $ar): void
{
    Options::find($list, $value)->update(['name_en' => $en, 'name_ar' => $ar]);
}

test('every fixed option starts with the name the app had, in both languages', function () {
    $enums = [
        [OptionList::MaintenanceStatus, MaintenanceStatus::cases()], [OptionList::ServiceStatus, ServiceStatus::cases()],
        [OptionList::PettyCashStatus, PettyCashStatus::cases()], [OptionList::ServiceFrequency, ServiceFrequency::cases()], [OptionList::ContractType, ContractType::cases()],
    ];

    foreach (['en', 'ar'] as $locale) {
        app()->setLocale($locale);
        foreach ($enums as [$list, $cases]) {
            expect(Options::all($list)->pluck('value')->all())->toBe(array_column($cases, 'value'));
            // Without its row, the label comes from the translation files: the same words.
            $fromTable = array_map(fn ($case) => $case->label(), $cases);
            $rows = Option::where('list', $list)->get();
            Option::where('list', $list)->delete();
            Options::flush();
            expect(array_map(fn ($case) => $case->label(), $cases))->toBe($fromTable);
            $rows->each(fn (Option $o) => Option::query()->insert($o->getAttributes()));
            Options::flush();
        }
    }
});

test('a renamed status shows on chips, pickers and in the notification of a request', function () {
    $request = MaintenanceRequest::create(['property_id' => $this->unit->id, 'requester_id' => $this->client->id, 'category' => 'electrical', 'description' => 'Lift light', 'status' => 'assigned']);
    rename_option(OptionList::MaintenanceStatus, 'assigned', 'Sent to technician', 'أُرسل إلى الفني');
    rename_option(OptionList::MaintenanceCategory, 'electrical', 'Power', 'طاقة');

    $this->get(route('admin.maintenance.index'))->assertOk()->assertSee('Sent to technician');
    $this->get(route('admin.maintenance.show', $request))->assertOk()->assertSee('Sent to technician')->assertSee('Power');

    $text = fn (string $locale) => Locales::with($locale, fn () => MaintenanceStatusChanged::render((new MaintenanceStatusChanged($request->fresh()))->params()));
    expect($text('en'))->toBe('Your maintenance request for apartment 3B: Sent to technician')
        ->and($text('ar'))->toContain('أُرسل إلى الفني');

    $this->actingAs($this->client)->get(route('maintenance.show', $request))->assertOk()->assertSee('Sent to technician')->assertSee('Power');
});

test('renamed services, frequencies and contract types show on their pages and forms', function () {
    $service = Service::create(['property_id' => $this->unit->id, 'subtype' => 'caring.cleaning', 'frequency' => 'monthly']);
    $this->client->contract()->create(['type' => 'yearly', 'starts_on' => '2026-01-10', 'renews_on' => '2027-01-10']);
    rename_option(OptionList::ServiceSubtype, 'caring.cleaning', 'Housekeeping', 'تدبير منزلي');
    rename_option(OptionList::ServiceFrequency, 'monthly', 'Each month', 'مرة في الشهر');
    rename_option(OptionList::ContractType, 'yearly', 'Annual agreement', 'اتفاقية سنوية');

    $this->get(route('admin.services.show', $service))->assertOk()->assertSee('Housekeeping')->assertSee('Each month');
    $this->get(route('admin.services.create', ['subtype' => 'caring.cleaning']))->assertOk()->assertSee('Housekeeping')->assertSee('Each month');
    $this->get(route('admin.clients.show', $this->client))->assertOk()->assertSee('Annual agreement');

    // Search finds it by the new name, in either language.
    foreach (['housekeep', 'تدبير'] as $word) {
        Livewire::test('pages::admin.services')->set('search', $word)->assertSee('Housekeeping');
    }
});

test('renamed rent and lease names show on the lease, and how often rent is paid', function () {
    $this->travelTo('2026-06-15 10:00:00');
    $tenant = User::factory()->tenant()->create(['locale' => 'en']);
    $lease = makeLease(['property_id' => $this->unit->id, 'tenant_id' => $tenant->id]);
    $this->get(route('admin.leases.show', $lease))->assertOk()->assertSee('Active');

    rename_option(OptionList::LeaseStatus, 'active', 'Running', 'جارٍ');
    rename_option(OptionList::RentStatus, 'upcoming', 'Not yet', 'ليس بعد');
    rename_option(OptionList::RentFrequency, '1', 'Per month', 'شهري');

    expect(Lease::frequencyLabel(1))->toBe('Per month')->and(Locales::with('ar', fn () => Lease::frequencyLabel(1)))->toBe('شهري');
    $this->get(route('admin.leases.show', $lease))->assertOk()->assertSee('Running')->assertSee('Not yet')->assertSee('Per month');
    $this->actingAs($tenant)->get(route('tenant.leases.show', $lease))->assertOk()->assertSee('Per month');
});

test('renaming Apartment and Commercial renames the units; before that they keep their exact wording', function () {
    $shop = Property::factory()->unitOf($this->building, $this->client)->create(['name' => '2', 'type' => 'commercial']);
    $payment = Payment::create(['property_id' => $this->unit->id, 'amount_cents' => 1000, 'payment_date' => '2026-12-20', 'method' => 'cash']);

    expect($this->unit->label())->toBe('Apartment 3B')->and($shop->label())->toBe('Commercial unit 2');

    rename_option(OptionList::PropertyType, 'apartment', 'Flat', 'مسكن');
    rename_option(OptionList::PropertyType, 'commercial', 'Shop', 'محل');

    expect($this->unit->label())->toBe('Flat 3B')
        ->and($shop->label())->toBe('Shop 2')
        ->and(Locales::with('ar', fn () => $this->unit->label()))->toBe("مسكن \u{200E}3B")
        ->and(rawurldecode(WhatsApp::receiptUrl($payment)))->toContain('Flat: 3B')
        ->and(view('pdf.receipt', ['payment' => $payment])->render())->toContain('Flat')->not->toContain('Apartment');
    $this->get(route('admin.properties.show', $this->unit))->assertOk()->assertSee('Flat 3B')->assertDontSee('Apartment 3B');
});

test('roles and building or unit are not options: their words stay in the translation files', function () {
    expect(array_column(OptionList::cases(), 'value'))->not->toContain('role', 'property_kind')
        ->and(Options::all(OptionList::PropertyType)->pluck('value'))->not->toContain('building')
        ->and(Options::get(OptionList::PropertyType, 'building')->label('ar'))->toBe(__('Building', [], 'ar'));
});
