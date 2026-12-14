<?php

use App\Enums\MaintenanceStatus;
use App\Models\Expense;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\User;
use App\Notifications\ClientNotification;
use App\Notifications\MaintenanceStatusChanged;
use App\Notifications\NewExpense;
use App\Support\MainNav;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Maintenance: clients, tenants, concierges and representatives send requests; the admin follows them up,
| and can charge the cost. Contacts never see costs, and nobody but the admin sees the notes.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-14 10:00:00', 'Asia/Beirut'));
    Storage::fake('local');

    $this->admin = User::factory()->admin()->create();
    $this->building = Property::factory()->create(['name' => 'Sahat Residence']);
    $this->other = Property::factory()->create(['name' => 'Marina Tower']);

    $this->nadine = User::factory()->client()->create(['name' => 'Nadine Khoury', 'locale' => 'en']);
    $this->karim = User::factory()->client()->create(['name' => 'Karim Fares']);
    $this->unit = Property::factory()->unitOf($this->building, $this->nadine)->create(['name' => '1B', 'floor' => 1, 'area' => 100]);
    $this->karimUnit = Property::factory()->unitOf($this->building, $this->karim)->create(['name' => '2A', 'floor' => 2, 'area' => 300]);
    $this->otherUnit = Property::factory()->unitOf($this->other, $this->karim)->create(['name' => '7C']);
    $this->villa = Property::factory()->standalone($this->nadine)->create(['name' => 'Villa Faqra']);

    $this->tenant = User::factory()->tenant()->create(['name' => 'Rami Haddad', 'phone' => '03123456', 'locale' => 'en']);
    makeLease(['property_id' => $this->karimUnit->id, 'tenant_id' => $this->tenant->id]);

    $this->concierge = User::factory()->concierge()->create(['name' => 'Abu Ali', 'locale' => 'en']);
    $this->building->forceFill(['concierge_id' => $this->concierge->id, 'representative_id' => $this->nadine->id])->save();
});

function maintenance(Property $property, ?User $requester, array $attributes = []): MaintenanceRequest
{
    return MaintenanceRequest::create($attributes + [
        'property_id' => $property->id,
        'requester_id' => $requester?->id,
        'category' => 'electrical',
        'description' => 'The light does not work',
    ])->fresh();
}

/** @return list<string> */
function reportable(User $user): array
{
    return Property::query()->reportableBy($user)->orderBy('name')->pluck('name')->all();
}

test('Maintenance is in the sidebar of everyone who uses it', function () {
    foreach ([$this->admin, $this->nadine, $this->tenant, $this->concierge] as $user) {
        expect(array_column(MainNav::items($user), 'label'))->toContain('Maintenance');
    }

    $this->actingAs($this->admin)->get(route('admin.maintenance.show', maintenance($this->unit, $this->nadine)))->assertOk();
    expect(collect(MainNav::items($this->admin))->firstWhere('active', true)['label'])->toBe('Maintenance');
});

describe('sending a request', function () {
    test('each person picks from their own properties: units and buildings they own, rent or look after', function () {
        expect(reportable($this->karim))->toBe(['2A', '7C'])
            // Representative of Sahat Residence: its common areas and units, and their own villa.
            ->and(reportable($this->nadine))->toBe(['1B', '2A', 'Sahat Residence', 'Villa Faqra'])
            ->and(reportable($this->tenant))->toBe(['2A'])
            ->and(reportable($this->concierge))->toBe(['1B', '2A', 'Sahat Residence'])
            ->and(reportable($this->admin))->toBe([]);

        // The lease is over: nothing left to ask for.
        $this->travelTo(Carbon::parse('2027-02-01'));
        expect(reportable($this->tenant))->toBe([]);
        $this->actingAs($this->tenant)->get(route('maintenance.create'))->assertOk()->assertSee('No property is linked to your account at the moment.');
    });

    test('it is sent with its category, priority, description and private photos', function () {
        Livewire::actingAs($this->tenant)->test('pages::maintenance.create')
            ->assertSet('property_id', (string) $this->karimUnit->id)
            ->set('category', 'sanitary')
            ->set('priority', 'urgent')
            ->set('description', '  Water under the sink  ')
            ->set('picked.request', [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('maintenance.show', MaintenanceRequest::sole()));

        $request = MaintenanceRequest::sole();
        expect($request)
            ->property_id->toBe($this->karimUnit->id)
            ->requester_id->toBe($this->tenant->id)
            ->category->value->toBe('sanitary')
            ->priority->value->toBe('urgent')
            ->status->toBe(MaintenanceStatus::Submitted)
            ->description->toBe('Water under the sink')
            ->and($request->photos)->toHaveCount(2);

        Storage::disk('local')->assertExists($request->photos->first()->path);

        $this->get(route('maintenance.show', $request))->assertOk()
            ->assertSee('Water under the sink')->assertSee('Submitted')->assertSee($request->photos->first()->url());
        $this->get(route('maintenance.index'))->assertOk()->assertSee('Apartment 2A');
    });

    test('the property must be one of theirs, and the form complete', function () {
        Livewire::actingAs($this->tenant)->test('pages::maintenance.create')
            ->set('property_id', (string) $this->unit->id)
            ->set('category', 'plumbing')
            ->set('priority', 'now')
            ->call('save')
            ->assertHasErrors(['property_id', 'category', 'priority', 'description' => 'required']);

        expect(MaintenanceRequest::count())->toBe(0);
    });

    test('photos are real images, six at most', function () {
        $photos = array_map(fn (int $i) => UploadedFile::fake()->image("{$i}.jpg"), range(1, 7));

        $form = Livewire::actingAs($this->tenant)->test('pages::maintenance.create')
            ->set('picked.request', [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
            ->assertHasErrors('picked.request')
            ->set('picked.request', $photos);

        expect($form->errors()->first('picked.request'))->toBe('At most 6 photos here.')
            ->and($form->get('uploads.request'))->toHaveCount(6);
    });

    test('the admin has no request form, and the admin pages are the admin\'s only', function () {
        $request = maintenance($this->unit, $this->nadine);

        $this->actingAs($this->admin)->get(route('maintenance.create'))->assertForbidden();
        foreach ([$this->nadine, $this->tenant, $this->concierge] as $user) {
            $this->actingAs($user)->get(route('admin.maintenance.index'))->assertForbidden();
            $this->get(route('admin.maintenance.show', $request))->assertForbidden();
            $this->get(route('admin.maintenance.charge', $request))->assertForbidden();
            Livewire::actingAs($user)->test('pages::admin.maintenance-request', ['maintenanceRequest' => $request])->assertForbidden();
        }
    });
});

describe('who sees a request', function () {
    test('the sender, the property\'s client, the concierge; the representative for the common areas only', function () {
        $byTenant = maintenance($this->karimUnit, $this->tenant);
        $lobby = maintenance($this->building, $this->concierge);
        $elsewhere = maintenance($this->otherUnit, $this->karim);

        $sees = fn (User $user): array => MaintenanceRequest::query()->visibleTo($user)->orderBy('id')->pluck('id')->all();

        expect($sees($this->tenant))->toBe([$byTenant->id])
            ->and($sees($this->karim))->toBe([$byTenant->id, $elsewhere->id])
            ->and($sees($this->concierge))->toBe([$byTenant->id, $lobby->id])
            // Karim's unit is not the representative's business.
            ->and($sees($this->nadine))->toBe([$lobby->id]);

        $this->actingAs($this->nadine)->get(route('maintenance.show', $byTenant))->assertNotFound();
        $this->actingAs($this->tenant)->get(route('maintenance.show', $lobby))->assertNotFound();
        $this->actingAs($this->concierge)->get(route('maintenance.show', $elsewhere))->assertNotFound();
    });

    test('photos follow the request', function () {
        $request = maintenance($this->karimUnit, $this->tenant);
        $request->addPhotos('request', [UploadedFile::fake()->image('a.jpg')]);
        $photo = $request->photos()->sole();

        foreach ([$this->admin, $this->tenant, $this->karim, $this->concierge] as $user) {
            $this->actingAs($user)->get(route('maintenance-photos.show', $photo))->assertOk()->assertHeader('Cache-Control', 'max-age=86400, private');
        }
        $this->actingAs($this->nadine)->get(route('maintenance-photos.show', $photo))->assertNotFound();

        auth()->logout();
        $this->get(route('maintenance-photos.show', $photo))->assertRedirect(route('login'));
    });

    test('a contact sees that a tenant or client sent it, never a name', function () {
        $this->actingAs($this->concierge)->get(route('maintenance.show', maintenance($this->karimUnit, $this->tenant)))->assertOk()
            ->assertSee('Tenant')->assertDontSee('Rami Haddad')->assertDontSee('Karim Fares');
    });
});

describe('follow-up by the admin', function () {
    test('the admin sets the status, assigns it, adds notes and a cost', function () {
        $request = maintenance($this->unit, $this->nadine);

        Livewire::actingAs($this->admin)->test('pages::admin.maintenance-request', ['maintenanceRequest' => $request])
            ->set('status', 'in_progress')
            ->set('assigned_to', 'Tony Electric')
            ->set('notes', 'Call before 5 pm')
            ->set('cost', '125.50')
            ->call('save')
            ->assertHasNoErrors();

        expect($request->fresh())
            ->status->toBe(MaintenanceStatus::InProgress)
            ->assigned_to->toBe('Tony Electric')
            ->notes->toBe('Call before 5 pm')
            ->cost_cents->toBe(12550);
    });

    test('one tap moves it to the next status; assigned needs a name', function () {
        $request = maintenance($this->unit, $this->nadine);

        $page = Livewire::actingAs($this->admin)->test('pages::admin.maintenance-request', ['maintenanceRequest' => $request])
            ->call('advance')->assertHasNoErrors();
        expect($request->fresh()->status)->toBe(MaintenanceStatus::Received);

        $page->call('advance')->assertHasErrors('assigned_to');
        expect($request->fresh()->status)->toBe(MaintenanceStatus::Received);

        $page->set('assigned_to', 'Abu Ali')->call('advance')->assertHasNoErrors();
        expect($request->fresh()->status)->toBe(MaintenanceStatus::Assigned);

        $page->call('advance')->call('advance')->call('advance')->call('advance');
        expect($request->fresh()->status)->toBe(MaintenanceStatus::Closed);
    });

    test('a wrong cost or status is refused', function (string $cost) {
        Livewire::actingAs($this->admin)->test('pages::admin.maintenance-request', ['maintenanceRequest' => maintenance($this->unit, $this->nadine)])
            ->set('cost', $cost)->set('status', 'lost')
            ->call('save')
            ->assertHasErrors(['cost', 'status']);
    })->with(['0', '-5', 'abc', '1000000.01']);

    test('the list filters by status and searches property, person, assignee and description', function () {
        $tap = maintenance($this->karimUnit, $this->tenant, ['category' => 'sanitary', 'description' => 'Leaking tap']);
        $light = maintenance($this->building, $this->concierge, ['status' => 'assigned', 'assigned_to' => 'Tony Electric']);
        $done = maintenance($this->villa, $this->nadine, ['status' => 'completed']);

        $list = Livewire::actingAs($this->admin)->test('pages::admin.maintenance');
        $ids = fn (): array => $list->instance()->requests->modelKeys();

        expect($ids())->toBe([$light->id, $tap->id]);
        foreach (['new' => [$tap->id], 'completed' => [$done->id], 'closed' => []] as $filter => $expected) {
            $list->call('show', $filter);
            expect($ids())->toBe($expected);
        }

        $list->call('show', 'open');
        foreach (['leaking' => [$tap->id], 'sahat' => [$light->id, $tap->id], 'tony' => [$light->id], 'rami 2a' => [$tap->id], '03 123' => [$tap->id], 'zzz' => []] as $search => $expected) {
            $list->set('search', $search);
            expect($ids())->toBe($expected);
        }
    });
});

describe('notifications', function () {
    test('whoever sent it is notified at each status change, and only then', function () {
        Notification::fake();
        $request = maintenance($this->karimUnit, $this->tenant);

        $page = Livewire::actingAs($this->admin)->test('pages::admin.maintenance-request', ['maintenanceRequest' => $request])
            ->set('notes', 'Nothing new')->call('save');
        Notification::assertNothingSent();

        $page->call('advance')->set('status', 'in_progress')->call('save');
        Notification::assertSentToTimes($this->tenant, MaintenanceStatusChanged::class, 2);
        Notification::assertNotSentTo([$this->karim, $this->concierge, $this->admin], MaintenanceStatusChanged::class);
    });

    test('it reads in the viewer\'s language and opens the request; a concierge has the page too', function () {
        $request = maintenance($this->building, $this->concierge);
        $request->update(['status' => 'completed']);
        MaintenanceStatusChanged::sendFor($request);

        $notification = $this->concierge->notifications()->sole();
        expect(ClientNotification::textFor($notification))->toBe('Your maintenance request for Sahat Residence: Completed');
        app()->setLocale('ar');
        expect(ClientNotification::textFor($notification))->toBe('طلب الصيانة عن Sahat Residence: مكتمل');
        app()->setLocale('en');

        $this->actingAs($this->concierge)->get(route('client.notifications.index'))->assertOk()->assertSee('Completed');
        $this->get(route('client.notifications.open', $notification->id))->assertRedirect(route('maintenance.show', $request, false));
        $this->get(route('contact.home'))->assertOk();
        $this->postJson(route('client.push-subscriptions.store'), ['endpoint' => 'https://push.example.test/c', 'keys' => ['p256dh' => 'key', 'auth' => 'token']])->assertSuccessful();
    });

    test('a deleted or deactivated account is simply not notified', function () {
        $request = maintenance($this->building, $this->concierge);
        $this->concierge->forceFill(['deactivated_at' => now()])->save();
        MaintenanceStatusChanged::sendFor($request->fresh());
        MaintenanceStatusChanged::sendFor(maintenance($this->unit, null));

        expect(DB::table('notifications')->count())->toBe(0);
    });
});

describe('charging the cost', function () {
    test('on a building by area: every unit pays its share, and the clients are told', function () {
        Notification::fake();
        $request = maintenance($this->building, $this->concierge, ['cost_cents' => 10001]);

        $this->actingAs($this->admin)->get(route('admin.maintenance.show', $request))->assertOk()->assertSee('data-test="charge-cost"', false);

        Livewire::test('pages::admin.expense-form', ['maintenanceRequest' => $request])
            ->assertSet('title', 'Maintenance - Electrical')
            ->assertSet('amount', '100.01')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.maintenance.show', $request));

        $expense = Expense::sole();
        expect($request->fresh()->expense_id)->toBe($expense->id)
            ->and($expense->charges()->pluck('amount_cents', 'property_id')->all())->toBe([$this->unit->id => 2500, $this->karimUnit->id => 7501]);
        Notification::assertSentTo([$this->nadine, $this->karim], NewExpense::class);
    });

    test('on a building manually: the amounts typed for the picked units', function () {
        $request = maintenance($this->building, $this->nadine, ['cost_cents' => 9000]);

        Livewire::actingAs($this->admin)->test('pages::admin.expense-form', ['maintenanceRequest' => $request])
            ->set('split_mode', 'manual')
            ->set('chosen', [(string) $this->karimUnit->id])
            ->set("amounts.{$this->karimUnit->id}", '90')
            ->call('save')
            ->assertHasNoErrors();

        expect($this->karimUnit->balanceCents())->toBe(9000)
            ->and($this->unit->balanceCents())->toBe(0);
    });

    test('on one property: the whole amount, also for a unit of a building', function (string $which) {
        $property = $this->{$which};
        $request = maintenance($property, $this->nadine, ['cost_cents' => 12550]);

        Livewire::actingAs($this->admin)->test('pages::admin.expense-form', ['maintenanceRequest' => $request])
            ->call('save')->assertHasNoErrors();

        expect($property->balanceCents())->toBe(12550)
            ->and($this->karimUnit->balanceCents())->toBe(0);

        // The client follows it from the request to their charge.
        $link = route('client.expenses.show', [$property, Expense::sole()]);
        $this->actingAs($this->nadine)->get(route('maintenance.show', $request))->assertOk()
            ->assertSee('$125.50')->assertSee($link);
        $this->get($link)->assertOk();
        $this->actingAs($this->admin)->get(route('admin.maintenance.show', $request))->assertOk()->assertSee('data-test="charged"', false);
    })->with(['unit', 'villa']);

    test('only once, and only with a cost; deleting the expense lets it be charged again', function () {
        $request = maintenance($this->unit, $this->nadine);
        $this->actingAs($this->admin)->get(route('admin.maintenance.charge', $request))->assertNotFound();

        $request->update(['cost_cents' => 5000]);
        $first = Livewire::test('pages::admin.expense-form', ['maintenanceRequest' => $request->fresh()]);
        $second = Livewire::test('pages::admin.expense-form', ['maintenanceRequest' => $request->fresh()]);

        $first->call('save')->assertHasNoErrors();
        $second->call('save')->assertHasErrors('title');
        expect(Expense::count())->toBe(1)->and($this->unit->balanceCents())->toBe(5000);
        $this->get(route('admin.maintenance.charge', $request))->assertNotFound();

        // The cost is fixed while it is charged.
        Livewire::test('pages::admin.maintenance-request', ['maintenanceRequest' => $request->fresh()])
            ->set('cost', '70')->call('save')->assertHasNoErrors();
        expect($request->fresh()->cost_cents)->toBe(5000);

        Livewire::test('pages::admin.expense-form', ['expense' => Expense::sole()])->call('delete');
        expect($request->fresh())->expense_id->toBeNull()
            ->and($request->fresh()->canBeCharged())->toBeTrue()
            ->and($this->unit->balanceCents())->toBe(0);
    });

    test('a unit still takes no expense outside a maintenance request', function () {
        $this->actingAs($this->admin)->get(route('admin.expenses.create', $this->unit))->assertNotFound();
    });
});

test('contacts and tenants never see a cost or a charge, and nobody but the admin sees the notes', function () {
    // The concierge's and the representative's request on the building, and one on a unit, all with a cost and charged.
    $lobby = maintenance($this->building, $this->concierge, ['cost_cents' => 43217, 'notes' => 'SECRET note']);
    $flat = maintenance($this->karimUnit, $this->tenant, ['cost_cents' => 43217, 'notes' => 'SECRET note']);
    // The representative reported another client's unit: theirs to follow, not to see charged.
    $reported = maintenance($this->karimUnit, $this->nadine, ['cost_cents' => 43217, 'notes' => 'SECRET note']);

    foreach ([$lobby, $flat, $reported] as $request) {
        Livewire::actingAs($this->admin)->test('pages::admin.expense-form', ['maintenanceRequest' => $request])->call('save')->assertHasNoErrors();
    }

    $views = [
        [$this->concierge, [$lobby, $flat, $reported]],
        [$this->nadine, [$lobby, $reported]],
        [$this->tenant, [$flat]],
    ];

    foreach ($views as [$user, $requests]) {
        $pages = [route('maintenance.index'), ...array_map(fn ($r) => route('maintenance.show', $r), $requests)];
        foreach ($pages as $url) {
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
            expect($html)->not->toMatch('/\$\s?\d/')->not->toContain('432.17')->not->toContain('43217')
                ->not->toContain('SECRET')->not->toContain('request-charge')->not->toContain('cost');
        }
    }

    // The unit's own client sees the charge, still not the notes.
    $this->actingAs($this->karim)->get(route('maintenance.show', $flat))->assertOk()->assertSee('$432.17')->assertDontSee('SECRET');
});

describe('before and after photos', function () {
    test('the concierge adds them, the client compares them on the request', function () {
        $request = maintenance($this->unit, $this->nadine, ['status' => 'in_progress']);

        Livewire::actingAs($this->concierge)->test('work-photos', ['maintenanceRequest' => $request])
            ->set('picked.before', [UploadedFile::fake()->image('before.jpg')])
            ->call('save')->assertHasNoErrors()
            ->assertDontSee('data-test="compare"', false)
            ->set('picked.after', [UploadedFile::fake()->image('after.jpg')])
            ->call('save')->assertHasNoErrors()
            ->assertSee('data-test="compare"', false);

        expect($request->photos()->pluck('kind')->all())->toBe(['before', 'after']);

        $html = $this->actingAs($this->nadine)->get(route('maintenance.show', $request))->assertOk()
            ->assertSee('data-test="compare"', false)->getContent();
        expect($html)->not->toContain('data-test="work-photos-form"');
    });

    test('the admin adds and removes them, with the file', function () {
        $request = maintenance($this->villa, $this->nadine);
        $request->addPhotos('before', [UploadedFile::fake()->image('wrong.jpg')]);
        $wrong = $request->photos()->sole();

        Livewire::actingAs($this->admin)->test('work-photos', ['maintenanceRequest' => $request])
            ->call('removePhoto', $wrong->id)
            ->set('picked.before', [UploadedFile::fake()->image('right.jpg')])
            ->call('save')->assertHasNoErrors();

        expect($request->photos()->sole()->id)->not->toBe($wrong->id);
        Storage::disk('local')->assertMissing($wrong->path);
    });

    test('clients, tenants and the representative cannot add them; a concierge not once it is closed, nor remove any', function () {
        $request = maintenance($this->building, $this->nadine);
        $request->addPhotos('before', [UploadedFile::fake()->image('a.jpg')]);

        Livewire::actingAs($this->nadine)->test('work-photos', ['maintenanceRequest' => $request])->call('save')->assertForbidden();
        Livewire::actingAs($this->tenant)->test('work-photos', ['maintenanceRequest' => $request])->assertNotFound();

        Livewire::actingAs($this->concierge)->test('work-photos', ['maintenanceRequest' => $request])
            ->call('removePhoto', $request->photos()->value('id'))->assertForbidden();
        Livewire::actingAs($this->concierge)->test('work-photos', ['maintenanceRequest' => $request])
            ->set('removed', [$request->photos()->value('id')])->call('save')->assertForbidden();

        $request->update(['status' => 'closed']);
        Livewire::actingAs($this->concierge)->test('work-photos', ['maintenanceRequest' => $request->fresh()])->call('save')->assertForbidden();
        expect($request->photos()->count())->toBe(1);
    });

    test('six of each at most', function () {
        $request = maintenance($this->building, $this->concierge);
        $request->addPhotos('before', array_map(fn (int $i) => UploadedFile::fake()->image("{$i}.jpg"), range(1, 5)));

        $photos = Livewire::actingAs($this->concierge)->test('work-photos', ['maintenanceRequest' => $request])
            ->set('picked.before', [UploadedFile::fake()->image('6.jpg'), UploadedFile::fake()->image('7.jpg')])
            ->assertHasErrors('picked.before');

        expect($photos->get('uploads.before'))->toHaveCount(1);
    });
});

test('deleting a property deletes its requests, their photos and notifications; deleting an account keeps its requests', function () {
    $request = maintenance($this->unit, $this->nadine);
    $request->addPhotos('request', [UploadedFile::fake()->image('a.jpg')]);
    $path = $request->photos()->value('path');
    MaintenanceStatusChanged::sendFor($request);
    $kept = maintenance($this->building, $this->concierge);

    $this->unit->delete();

    expect(MaintenanceRequest::pluck('id')->all())->toBe([$kept->id])
        ->and($this->nadine->notifications()->count())->toBe(0);
    Storage::disk('local')->assertMissing($path);

    $this->concierge->delete();
    expect($kept->fresh()->requester_id)->toBeNull();
    $this->actingAs($this->admin)->get(route('admin.maintenance.show', $kept))->assertOk()->assertSee('Deleted account');
});

test('the lists run a fixed number of queries', function () {
    $count = function (User $user, string $url): int {
        $this->actingAs($user)->get($url)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $pages = [[$this->admin, route('admin.maintenance.index')], [$this->concierge, route('maintenance.index')]];

    maintenance($this->unit, $this->nadine);
    $before = array_map(fn ($p) => $count(...$p), $pages);
    foreach (range(1, 4) as $i) {
        maintenance($this->building, $this->concierge);
        maintenance($this->karimUnit, $this->tenant);
    }

    expect(array_map(fn ($p) => $count(...$p), $pages))->toBe($before)
        ->and(max($before))->toBeLessThanOrEqual(12);
});
