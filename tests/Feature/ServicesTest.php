<?php

use App\Enums\AdminAlert;
use App\Enums\OptionList;
use App\Enums\ServiceFrequency;
use App\Enums\ServiceStatus;
use App\Enums\ServiceSubtype;
use App\Enums\ServiceType;
use App\Models\Expense;
use App\Models\Property;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use App\Notifications\Admin\FollowUpDue;
use App\Notifications\NewExpense;
use App\Support\MainNav;
use App\Support\Options;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schedule;
use Livewire\Livewire;

/*
| Services: the catalogue, the schedule of each, recording what was done or paid, charging it to the client, and the
| reminders of follow-up payments.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-14 10:00:00', 'Asia/Beirut'));

    $this->admin = User::factory()->admin()->create(['locale' => 'en']);
    $this->nadine = User::factory()->client()->create(['name' => 'Nadine Khoury', 'locale' => 'en']);
    $this->karim = User::factory()->client()->create(['name' => 'Karim Fares']);
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
    $this->unit = Property::factory()->unitOf($this->building, $this->nadine)->create(['name' => '1B', 'floor' => 1, 'area' => 100]);
    $this->karimUnit = Property::factory()->unitOf($this->building, $this->karim)->create(['name' => '2A', 'floor' => 2, 'area' => 300]);
    $this->villa = Property::factory()->standalone($this->nadine)->create(['name' => 'Villa Faqra']);
});

function service(Property|User $for, ServiceSubtype $subtype, array $attributes = [], ?string $next = null): Service
{
    $service = Service::create($attributes + [
        'property_id' => $for instanceof Property ? $for->id : null,
        'client_id' => $for instanceof User ? $for->id : null,
        'subtype' => $subtype,
        'frequency' => ServiceFrequency::Monthly,
    ]);
    $service->planNext($next);

    return $service->fresh();
}

function recordForm(Service $service)
{
    return Livewire::test('pages::admin.service-item-form', ['service' => $service]);
}

describe('the catalogue', function () {
    test('it has the six types with their kinds, named in both languages', function () {
        $catalogue = [];
        foreach (Options::all(OptionList::ServiceType) as $type) {
            $catalogue[$type->label()] = Options::all(OptionList::ServiceSubtype, $type->value)->map->label()->all();
        }

        expect($catalogue)->toBe([
            'Maintenance' => ['Electrical', 'Sanitary', 'Fixing', 'Other'],
            'Renovation' => ['Outside', 'Inside', 'Painting', 'Tiling', 'Other'],
            'Follow-up' => ['Municipality fees', 'Telephone', 'Electricity', 'Common charges', 'Generator fuel', 'Other'],
            'Caring' => ['Cleaning', 'Pest control', 'Laundry', 'Buying goods', 'Other'],
            'Marketing' => ['Buying', 'Selling', 'Renting', 'Collecting rent', 'Campaigns', 'Other'],
            'Legal' => ['Inheritance', 'Transfer of ownership', 'Registration', 'Other'],
        ]);

        app()->setLocale('ar');
        foreach ([...Options::all(OptionList::ServiceType), ...Options::all(OptionList::ServiceSubtype), ...ServiceFrequency::cases(), ...ServiceStatus::cases()] as $case) {
            expect($case->label())->toMatch('/\p{Arabic}/u');
        }
    });

    test('Services is in the admin’s sections only', function () {
        expect(array_column(MainNav::items($this->admin), 'label'))->toContain('Services')
            ->and(array_column(MainNav::items($this->nadine), 'label'))->not->toContain('Services');
    });
});

describe('the schedule', function () {
    test('the next date follows from the first one, month ends included', function (ServiceFrequency $frequency, string $anchor, array $dates) {
        $after = CarbonImmutable::parse($anchor);
        foreach ($dates as $date) {
            $after = $frequency->nextDate(CarbonImmutable::parse($anchor), $after);
            expect($after->toDateString())->toBe($date);
        }
    })->with([
        'weekly' => [ServiceFrequency::Weekly, '2026-12-28', ['2027-01-04', '2027-01-11']],
        'monthly from the 31st' => [ServiceFrequency::Monthly, '2026-12-31', ['2027-01-31', '2027-02-28', '2027-03-31']],
        'quarterly from the 30th' => [ServiceFrequency::Quarterly, '2026-11-30', ['2027-02-28', '2027-05-30']],
        'yearly from 29 February' => [ServiceFrequency::Yearly, '2028-02-29', ['2029-02-28', '2030-02-28', '2031-02-28', '2032-02-29']],
        'twice a month from the 5th' => [ServiceFrequency::TwiceMonthly, '2026-12-05', ['2026-12-20', '2027-01-05', '2027-01-20']],
        'twice a month from the 20th' => [ServiceFrequency::TwiceMonthly, '2026-12-20', ['2027-01-05', '2027-01-20', '2027-02-05']],
        'twice a month from the 15th' => [ServiceFrequency::TwiceMonthly, '2027-01-15', ['2027-01-30', '2027-02-15', '2027-02-28', '2027-03-15']],
    ]);

    test('one-time and on-request services have no next date', function () {
        $date = CarbonImmutable::parse('2026-12-14');

        expect(ServiceFrequency::OneTime->nextDate($date, $date))->toBeNull()
            ->and(ServiceFrequency::OnRequest->nextDate($date, $date))->toBeNull();
    });
});

describe('adding and editing', function () {
    test('a service is added for a property, with its next date and usual cost', function () {
        $this->actingAs($this->admin);

        Livewire::withQueryParams(['property' => $this->unit->id, 'subtype' => 'follow_up.municipality'])->test('pages::admin.service-form')
            ->assertSet('property_id', (string) $this->unit->id)
            ->assertSet('type', 'follow_up')
            ->set('frequency', 'yearly')
            ->set('next_on', '2027-01-31')
            ->set('cost', '420.50')
            ->set('notes', 'Take the old receipt')
            ->call('save')->assertHasNoErrors()
            ->assertRedirect(route('admin.services.show', Service::sole()));

        $service = Service::sole();
        expect($service->displayTitle())->toBe('Municipality fees')
            ->and($service->type->equals(ServiceType::FollowUp))->toBeTrue()
            ->and($service->status)->toBe(ServiceStatus::Planned)
            ->and($service->cost_cents)->toBe(42050)
            ->and($service->property_id)->toBe($this->unit->id)
            ->and($service->client_id)->toBeNull()
            ->and($service->openItem->due_on->toDateString())->toBe('2027-01-31');

        $this->get(route('admin.services.show', $service))->assertOk()
            ->assertSee('Municipality fees')->assertSee('Nadine Khoury')->assertSee('Take the old receipt')->assertSee('$420.50');
    });

    test('a client without a property can have one, and it can stay without a date', function () {
        Livewire::actingAs($this->admin)->test('pages::admin.service-form')
            ->set('for', 'client')->set('client_id', (string) $this->nadine->id)
            ->set('type', 'legal')->assertSet('subtype', 'legal.inheritance')
            ->set('frequency', 'one_time')
            ->call('save')->assertHasNoErrors();

        $service = Service::sole();
        expect($service->client_id)->toBe($this->nadine->id)
            ->and($service->property_id)->toBeNull()
            ->and($service->placeLabel())->toBe('Nadine Khoury')
            // Waiting to be done, without a date.
            ->and($service->openItem)->not->toBeNull()
            ->and($service->openItem->due_on)->toBeNull();
    });

    test('what is missing or does not match is refused', function () {
        Livewire::actingAs($this->admin)->test('pages::admin.service-form')
            ->set('type', 'caring')->set('subtype', 'caring.other')
            ->set('cost', 'abc')
            ->call('save')
            ->assertHasErrors(['title', 'property_id', 'next_on', 'cost'])
            // A kind of another type, and an admin as the client.
            ->set('subtype', 'legal.inheritance')->set('for', 'client')->set('client_id', (string) $this->admin->id)
            ->call('save')
            ->assertHasErrors(['subtype', 'client_id']);

        expect(Service::count())->toBe(0);
    });

    test('changing the date moves the schedule and its reminders; the place is fixed once something was recorded', function () {
        $service = service($this->unit, ServiceSubtype::Cleaning, ['cost_cents' => 5000], '2026-12-31');
        $service->openItem->forceFill(['due_soon_notified_at' => now()])->save();
        $this->actingAs($this->admin);

        Livewire::test('pages::admin.service-form', ['service' => $service])
            ->set('next_on', '2027-01-10')->call('save')->assertHasNoErrors();

        $service->refresh()->load('openItem');
        expect($service->items()->count())->toBe(1)
            ->and($service->anchor_on->toDateString())->toBe('2027-01-10')
            ->and($service->openItem->due_soon_notified_at)->toBeNull();

        recordForm($service)->set('done_on', '2026-12-14')->call('save')->assertHasNoErrors();

        Livewire::test('pages::admin.service-form', ['service' => $service->fresh()])
            ->assertSeeHtml('data-test="service-place-locked"')
            ->set('property_id', (string) $this->villa->id)->call('save')->assertHasNoErrors();

        expect($service->fresh()->property_id)->toBe($this->unit->id);
    });

    test('a cancelled service no longer falls due, and can be taken up again', function () {
        $service = service($this->unit, ServiceSubtype::MunicipalityFees, [], '2026-12-15');
        FollowUpDue::sendFor($service->openItem, now: false);
        $this->actingAs($this->admin);

        Livewire::test('pages::admin.service', ['service' => $service])
            ->call('setStatus', 'in_progress')->call('setStatus', 'cancelled');

        expect($service->fresh()->status)->toBe(ServiceStatus::Cancelled)
            ->and(ServiceItem::query()->due()->count())->toBe(0)
            ->and($this->admin->notifications()->count())->toBe(0);
        $this->get(route('admin.services.record', $service))->assertNotFound();

        Livewire::test('pages::admin.service', ['service' => $service->fresh()])->call('setStatus', 'planned');
        expect(ServiceItem::query()->due()->count())->toBe(1);
    });

    test('a service is deleted with what was recorded, unless something was charged', function () {
        $this->actingAs($this->admin);
        $service = service($this->unit, ServiceSubtype::MunicipalityFees, ['cost_cents' => 5000], '2026-12-15');
        recordForm($service)->call('save')->assertHasNoErrors();

        Livewire::test('pages::admin.service-form', ['service' => $service->fresh()])
            ->assertSeeHtml('data-test="cannot-delete"')
            ->call('delete')->assertForbidden();

        $other = service($this->unit, ServiceSubtype::Cleaning, [], '2026-12-15');
        Livewire::test('pages::admin.service-form', ['service' => $other])->call('delete')->assertRedirect(route('admin.services.index'));

        expect(Service::pluck('id')->all())->toBe([$service->id])
            ->and(ServiceItem::where('service_id', $other->id)->exists())->toBeFalse();
    });
});

describe('recording and charging', function () {
    test('a follow-up payment for a unit is charged to its client in full, and the next one opens', function () {
        $service = service($this->unit, ServiceSubtype::Electricity, ['cost_cents' => 3800, 'title' => 'EDL bill'], '2026-12-31');
        $this->actingAs($this->admin);

        recordForm($service)
            ->assertSet('charge', true)->assertSet('amount', '38.00')->assertSet('done_on', '2026-12-14')->assertSet('next_on', '2027-01-31')
            ->set('amount', '41.25')
            ->call('save')->assertHasNoErrors()
            ->assertRedirect(route('admin.services.show', $service));

        $item = $service->items()->whereNotNull('done_on')->sole();
        $expense = Expense::sole();
        expect($item->amount_cents)->toBe(4125)
            ->and($item->recorded_by_id)->toBe($this->admin->id)
            ->and($item->expense_id)->toBe($expense->id)
            ->and($expense->title)->toBe('EDL bill')
            ->and($expense->property_id)->toBe($this->unit->id)
            ->and($expense->charges()->sole()->amount_cents)->toBe(4125)
            ->and($this->unit->balanceCents())->toBe(4125)
            ->and($this->karimUnit->balanceCents())->toBe(0)
            ->and($this->nadine->notifications()->where('type', NewExpense::class)->count())->toBe(1)
            ->and($service->fresh()->openItem->due_on->toDateString())->toBe('2027-01-31');

        // The client sees an expense like any other, nothing of the service.
        $this->actingAs($this->nadine)->get(route('client.properties.show', $this->unit))->assertOk()->assertSee('EDL bill')->assertSee('$41.25');
    });

    test('other services are not charged unless asked', function () {
        $this->actingAs($this->admin);
        $service = service($this->villa, ServiceSubtype::PestControl, ['frequency' => ServiceFrequency::Quarterly], '2026-12-10');

        // The amount is only needed to charge it.
        recordForm($service)->assertSet('charge', false)->set('charge', true)->call('save')->assertHasErrors('amount')
            ->set('charge', false)->call('save')->assertHasNoErrors();

        expect(Expense::count())->toBe(0)
            ->and($service->items()->whereNotNull('done_on')->sole()->amount_cents)->toBeNull()
            ->and($service->fresh()->openItem->due_on->toDateString())->toBe('2027-03-10');
    });

    test('for a building it goes on to the expense form, split by area, and is charged once', function () {
        $this->actingAs($this->admin);
        $service = service($this->building, ServiceSubtype::Cleaning, ['cost_cents' => 10001], '2026-12-14');

        recordForm($service)->set('charge', true)->call('save')->assertHasNoErrors()
            ->assertRedirect(route('admin.service-items.charge', $service->items()->whereNotNull('done_on')->sole()));
        $item = $service->items()->whereNotNull('done_on')->sole();
        expect($item->expense_id)->toBeNull();

        $form = Livewire::test('pages::admin.expense-form', ['serviceItem' => $item])
            ->assertSet('title', 'Cleaning')->assertSet('amount', '100.01')->assertSet('expense_date', '2026-12-14')
            ->call('save')->assertHasNoErrors()->assertRedirect(route('admin.services.show', $service));

        $expense = Expense::sole();
        expect($expense->charges()->orderBy('property_id')->pluck('amount_cents')->all())->toBe([2500, 7501])
            ->and($item->fresh()->expense_id)->toBe($expense->id);

        $form->call('save')->assertHasErrors('title');
        expect(Expense::count())->toBe(1);
        $this->get(route('admin.service-items.charge', $item))->assertNotFound();
    });

    test('a building’s service can be split manually', function () {
        $this->actingAs($this->admin);
        $service = service($this->building, ServiceSubtype::GeneratorFuel, ['cost_cents' => 10000], '2026-12-14');
        recordForm($service)->call('save');
        $item = $service->items()->whereNotNull('done_on')->sole();

        Livewire::test('pages::admin.expense-form', ['serviceItem' => $item])
            ->set('split_mode', 'manual')->set('chosen', [(string) $this->karimUnit->id])->set("amounts.{$this->karimUnit->id}", '100')
            ->call('save')->assertHasNoErrors();

        expect($this->karimUnit->balanceCents())->toBe(10000)->and($this->unit->balanceCents())->toBe(0)
            ->and($item->fresh()->expense_id)->not->toBeNull();
    });

    test('for a client the admin picks which of their properties is charged; without one it is only recorded', function () {
        $this->actingAs($this->admin);
        $service = service($this->nadine, ServiceSubtype::FollowUpOther, ['title' => 'Court fees', 'frequency' => ServiceFrequency::OneTime]);

        recordForm($service)->set('amount', '90')->call('save')->assertHasErrors('charge_to')
            // Another client's property.
            ->set('charge_to', (string) $this->karimUnit->id)->call('save')->assertHasErrors('charge_to')
            ->set('charge_to', (string) $this->villa->id)->call('save')->assertHasNoErrors();

        expect($this->villa->balanceCents())->toBe(9000)
            ->and($service->fresh()->status)->toBe(ServiceStatus::Completed)
            ->and($service->fresh()->openItem)->toBeNull();

        $alone = User::factory()->client()->create();
        $other = service($alone, ServiceSubtype::Inheritance, ['frequency' => ServiceFrequency::OneTime]);
        recordForm($other)->assertSeeHtml('data-test="not-chargeable"')->assertSet('charge', false)
            ->set('amount', '50')->call('save')->assertHasNoErrors();
        expect(Expense::count())->toBe(1);
    });

    test('recording twice changes nothing the second time', function () {
        $this->actingAs($this->admin);
        $service = service($this->unit, ServiceSubtype::Electricity, ['cost_cents' => 3800], '2026-12-31');

        $first = recordForm($service);
        $second = recordForm($service->fresh());
        $first->call('save')->assertHasNoErrors();
        $second->call('save')->assertHasErrors('done_on');

        expect(Expense::count())->toBe(1)->and($service->items()->count())->toBe(2);
    });

    test('an on-request service is recorded each time, without a next date', function () {
        $this->actingAs($this->admin);
        $service = service($this->villa, ServiceSubtype::BuyingGoods, ['frequency' => ServiceFrequency::OnRequest]);
        expect($service->openItem)->toBeNull();

        recordForm($service)->set('amount', '12')->call('save')->assertHasNoErrors();
        recordForm($service->fresh())->set('amount', '15')->call('save')->assertHasNoErrors();

        expect($service->items()->whereNotNull('done_on')->count())->toBe(2)
            ->and($service->items()->open()->count())->toBe(0);
    });

    test('a date in the future, or a next date that is not later, is refused', function () {
        $this->actingAs($this->admin);
        $service = service($this->unit, ServiceSubtype::Cleaning, [], '2026-12-31');

        recordForm($service)->set('done_on', '2026-12-15')->set('next_on', '2026-12-31')->call('save')->assertHasErrors(['done_on', 'next_on']);
    });

    test('another next date moves the schedule', function () {
        $this->actingAs($this->admin);
        $service = service($this->unit, ServiceSubtype::Cleaning, [], '2026-12-05');

        recordForm($service)->set('next_on', '2027-01-08')->call('save')->assertHasNoErrors();

        expect($service->fresh()->anchor_on->toDateString())->toBe('2027-01-08');
        $this->travelTo(Carbon::parse('2027-01-09 10:00', 'Asia/Beirut'));
        recordForm($service->fresh())->assertSet('next_on', '2027-02-08');
    });

    test('what was recorded can be charged later, corrected and removed; once charged its amount is fixed', function () {
        $this->actingAs($this->admin);
        $service = service($this->unit, ServiceSubtype::Cleaning, ['cost_cents' => 5000, 'frequency' => ServiceFrequency::OneTime], '2026-12-10');
        recordForm($service)->call('save')->assertHasNoErrors();
        $item = $service->items()->sole();

        $form = fn () => Livewire::test('pages::admin.service-item-form', ['serviceItem' => $item->fresh()]);
        $form()->set('amount', '60')->set('done_on', '2026-12-11')->call('save')->assertHasNoErrors();
        $form()->call('chargeNow')->assertHasNoErrors();

        $item->refresh();
        expect($item->amount_cents)->toBe(6000)
            ->and($item->expense->expense_date->toDateString())->toBe('2026-12-11')
            ->and($this->nadine->notifications()->count())->toBe(1);

        // Again: nothing. The amount stays the expense's, and it cannot be removed.
        $form()->call('chargeNow');
        $form()->set('amount', '10')->set('notes', 'Windows too')->call('save')->assertHasNoErrors();
        $form()->call('delete')->assertForbidden();
        expect(Expense::count())->toBe(1)->and($item->fresh()->amount_cents)->toBe(6000)->and($item->fresh()->notes)->toBe('Windows too');

        // The expense deleted, it can be charged again, or removed: the one-time service is planned again.
        Livewire::test('pages::admin.expense-form', ['expense' => $item->expense])->call('delete');
        expect($item->fresh()->canBeCharged())->toBeTrue();
        $form()->call('delete')->assertRedirect(route('admin.services.show', $service));

        expect($service->fresh()->status)->toBe(ServiceStatus::Planned)
            ->and($service->fresh()->openItem->due_on->toDateString())->toBe('2026-12-10');
    });

    test('a property with something recorded keeps its history; without, its services go with it', function () {
        $service = service($this->villa, ServiceSubtype::Cleaning, [], '2026-12-10');
        expect($this->villa->hasMoneyHistory())->toBeFalse();

        $this->actingAs($this->admin);
        $service->record($service->openItem->id, ['done_on' => '2026-12-10', 'amount_cents' => null, 'notes' => null], '2027-01-10');
        expect($this->villa->hasMoneyHistory())->toBeTrue();

        service($this->karimUnit, ServiceSubtype::Cleaning, [], '2026-12-10');
        $this->karimUnit->delete();
        expect(Service::where('property_id', $this->karimUnit->id)->exists())->toBeFalse();
    });
});

describe('reminders of follow-up payments', function () {
    test('admins are told 7 days before and on the due date, once each, and no longer once it is paid', function () {
        $other = User::factory()->admin()->create(['locale' => 'ar']);
        $muted = User::factory()->admin()->create(['muted_alerts' => [AdminAlert::FollowUp->value]]);
        $service = service($this->unit, ServiceSubtype::MunicipalityFees, ['cost_cents' => 42000], '2026-12-22');
        // Not a payment: on the home screen, but no reminder.
        service($this->unit, ServiceSubtype::Cleaning, [], '2026-12-15');

        $run = fn () => $this->artisan('notifications:follow-ups')->assertSuccessful();
        $texts = fn (User $user) => $user->notifications()->get()->map(fn ($n) => FollowUpDue::render($n->data['params']))->all();

        $run();
        expect($this->admin->notifications()->count())->toBe(0);

        $this->travelTo(Carbon::parse('2026-12-15 09:00', 'Asia/Beirut'));
        $run();
        $run();
        expect($texts($this->admin))->toBe(['Municipality fees for apartment 1B is due on 22 December 2026 ($420.00)'])
            ->and($other->notifications()->count())->toBe(1)
            ->and($muted->notifications()->count())->toBe(0);

        $this->travelTo(Carbon::parse('2026-12-22 09:00', 'Asia/Beirut'));
        $run();
        $run();
        expect($this->admin->notifications()->count())->toBe(2);

        $this->actingAs($this->admin)->get(route('admin.notifications.index'))->assertOk()->assertSee('To pay now: Municipality fees');
        $this->actingAs($other)->get(route('admin.notifications.index'))->assertOk()->assertSee('رسوم البلدية');

        $this->actingAs($this->admin);
        recordForm($service->fresh())->call('save')->assertHasNoErrors();
        expect($this->admin->notifications()->where('type', FollowUpDue::class)->count())->toBe(0);
    });

    test('one already overdue is announced once, as to pay now', function () {
        service($this->nadine, ServiceSubtype::Telephone, [], '2026-12-01');

        $this->artisan('notifications:follow-ups');
        $this->artisan('notifications:follow-ups');

        $data = $this->admin->notifications()->sole()->data;
        expect(FollowUpDue::render($data['params']))->toBe('To pay now: Telephone for Nadine Khoury, due 1 December 2026');
    });

    test('it runs every day, Beirut time', function () {
        $event = collect(Schedule::events())->first(fn ($e) => str_contains((string) $e->command, 'notifications:follow-ups'));

        expect($event->expression)->toBe('0 9 * * *')->and($event->timezone)->toBe('Asia/Beirut');
    });
});

describe('the lists', function () {
    test('services are listed with the next due first, searched and filtered', function () {
        $later = service($this->unit, ServiceSubtype::Cleaning, ['title' => 'Stairs'], '2027-02-01');
        $sooner = service($this->villa, ServiceSubtype::MunicipalityFees, [], '2026-12-16');
        $undated = service($this->nadine, ServiceSubtype::Inheritance, ['frequency' => ServiceFrequency::OneTime]);
        $cancelled = service($this->karimUnit, ServiceSubtype::Laundry, ['status' => ServiceStatus::Cancelled]);
        $this->actingAs($this->admin);

        $page = Livewire::test('pages::admin.services');
        $ids = fn () => $page->instance()->services->modelKeys();

        expect($ids())->toBe([$sooner->id, $later->id, $undated->id]);
        $page->call('show', 'due');
        expect($ids())->toBe([$sooner->id]);
        $page->call('show', 'cancelled');
        expect($ids())->toBe([$cancelled->id]);
        $page->call('show', 'nonsense')->assertSet('filter', 'active');

        foreach (['stairs' => [$later->id], 'faqra fees' => [$sooner->id], 'sahat' => [$later->id], 'inheritance' => [$undated->id], 'nadine legal' => [$undated->id], 'zzz' => []] as $search => $expected) {
            $page->set('search', $search);
            expect($ids())->toBe($expected);
        }
    });

    test('the home shows what is overdue or due within 7 days', function () {
        $this->actingAs($this->admin)->get(route('admin.home'))->assertOk()->assertDontSee('Services due');

        service($this->villa, ServiceSubtype::PestControl, [], '2026-12-01');
        service($this->unit, ServiceSubtype::Cleaning, [], '2026-12-21');
        service($this->unit, ServiceSubtype::Laundry, [], '2026-12-22');

        $this->get(route('admin.home'))->assertOk()->assertSee('Services due')
            ->assertSee('Pest control')->assertSee('Overdue since 1 Dec')->assertSee('Cleaning')->assertDontSee('Laundry');
    });

    test('a property, its building and its client each show their services', function () {
        service($this->unit, ServiceSubtype::Laundry, [], '2026-12-21');
        service($this->building, ServiceSubtype::Cleaning, [], '2026-12-21');
        service($this->nadine, ServiceSubtype::Inheritance, ['frequency' => ServiceFrequency::OneTime]);
        $this->actingAs($this->admin);

        $this->get(route('admin.properties.show', $this->unit))->assertOk()->assertSee('Laundry')->assertDontSee('Inheritance');
        $this->get(route('admin.buildings.show', $this->building))->assertOk()->assertSee('Cleaning')->assertDontSee('Laundry');
        $this->get(route('admin.clients.show', $this->nadine))->assertOk()->assertSee('Laundry')->assertSee('Inheritance')->assertDontSee('Cleaning');
    });
});

describe('tracking', function () {
    test('municipality fees and cleaning invoices are listed, open or paid', function () {
        $this->actingAs($this->admin);
        $fees = service($this->unit, ServiceSubtype::MunicipalityFees, ['cost_cents' => 42000], '2026-12-16');
        service($this->building, ServiceSubtype::Cleaning, ['cost_cents' => 15000], '2026-12-20');
        recordForm($fees)->call('save');

        $this->get(route('admin.tracking.index', ['area' => 'municipality']))->assertOk()
            ->assertSee('Sahat Residence')->assertSee('16 Jan 2027')->assertDontSee('$150.00');
        $this->get(route('admin.tracking.index', ['area' => 'municipality', 'filter' => 'done']))->assertOk()->assertSee('14 Dec 2026')->assertSee('Charged');
        $this->get(route('admin.tracking.index', ['area' => 'cleaning']))->assertOk()->assertSee('$150.00')->assertDontSee('$420.00');
        $this->get(route('admin.tracking.index', ['area' => 'nonsense']))->assertOk()->assertSee('Municipality fees');
    });

    test('contract renewals, lease renewals and pest control are one list by date', function () {
        $this->nadine->contract()->create(['type' => 'yearly', 'starts_on' => '2026-03-01', 'renews_on' => '2027-03-01']);
        $tenant = User::factory()->tenant()->create(['name' => 'Rami Haddad']);
        makeLease(['property_id' => $this->karimUnit->id, 'tenant_id' => $tenant->id, 'ends_on' => '2027-01-31']);
        service($this->villa, ServiceSubtype::PestControl, [], '2026-12-10');

        $this->actingAs($this->admin)->get(route('admin.tracking.index', ['area' => 'dates']))->assertOk()
            ->assertSeeInOrder(['10 Dec 2026', 'Pest control', 'Villa Faqra', '31 Jan 2027', 'Lease', 'Rami Haddad', '1 Mar 2027', 'Client contract', 'Nadine Khoury']);

        $this->get(route('admin.services.index'))->assertOk()->assertSeeInOrder(['Renewals and pest control', '2 due or overdue']);
    });
});

test('nobody but an admin opens or changes services', function (string $role) {
    $service = service($this->unit, ServiceSubtype::MunicipalityFees, ['cost_cents' => 100], '2026-12-16');
    $item = $service->openItem;
    $user = $role === 'owner' ? $this->nadine : User::factory()->{$role}()->create();
    $this->actingAs($user);

    foreach ([
        route('admin.services.index'), route('admin.services.create'), route('admin.services.show', $service), route('admin.services.edit', $service),
        route('admin.services.record', $service), route('admin.service-items.edit', $item), route('admin.service-items.charge', $item), route('admin.tracking.index'),
    ] as $url) {
        $this->get($url)->assertForbidden();
    }

    foreach ([['pages::admin.services', []], ['pages::admin.service-form', []], ['pages::admin.service', ['service' => $service]], ['pages::admin.service-item-form', ['service' => $service]], ['pages::admin.tracking', []]] as [$page, $params]) {
        Livewire::test($page, $params)->assertForbidden();
    }
})->with(['owner', 'client', 'tenant', 'concierge']);
