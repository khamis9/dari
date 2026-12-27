<?php

use App\Models\Property;
use App\Models\User;
use App\Pdf\Documents;
use App\Support\Locales;
use App\Support\Search;
use Livewire\Livewire;

/*
| Cadastral area and neighborhood (buildings and standalone properties), "For sale" with an optional asking price
| (units and standalone properties, admins only), and the Arabic wording of bare counts.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->owner = User::factory()->client()->create(['locale' => 'en']);
    $this->building = Property::factory()->create(['name' => 'Cedar Tower']);
    $this->apt = Property::create(['type' => 'apartment', 'building_id' => $this->building->id, 'name' => '3B', 'area' => 100, 'owner_id' => $this->owner->id]);
    $this->villa = Property::create(['type' => 'villa', 'name' => 'Villa Faqra', 'owner_id' => $this->owner->id, 'region' => 'metn']);
});

test('buildings and standalone properties take a cadastral area and a neighborhood, shown in details and searchable', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.property-form', ['property' => $this->building])
        ->set('region', 'beirut')
        ->set('cadastral_area', 'Mazraa')
        ->call('save')
        ->assertHasErrors('cadastral_area')
        ->call('addOption', 'cadastral_area', ['name_en' => 'Mazraa', 'name_ar' => 'المزرعة'])
        ->call('addOption', 'neighborhood', ['name_en' => 'Badaro', 'name_ar' => 'بدارو'])
        ->call('save')
        ->assertHasNoErrors();

    expect($this->building->fresh())->cadastral_area->label()->toBe('Mazraa')->neighborhood->label('ar')->toBe('بدارو');

    foreach (['المزرعة', 'mazraa', 'badaro', 'بدارو'] as $search) {
        $found = Property::query()->topLevel();
        Search::topLevelProperties($found, $search);
        expect($found->pluck('name')->all())->toBe(['Cedar Tower']);
    }

    // The building's page, and its units (which take them from their building).
    foreach ([route('admin.buildings.show', $this->building), route('admin.properties.show', $this->apt)] as $page) {
        $this->get($page)->assertOk()->assertSeeInOrder(['Neighborhood', 'Badaro', 'Cadastral area', 'Mazraa']);
    }
});

test('a unit or standalone property can be marked for sale, with an optional asking price', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.property-form', ['property' => $this->apt])
        ->set('for_sale', true)
        ->set('asking_price', 'abc')
        ->call('save')
        ->assertHasErrors('asking_price')
        ->set('asking_price', '150,000')
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test('pages::admin.property-form', ['property' => $this->villa])
        ->set('for_sale', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($this->apt->fresh()->asking_price_cents)->toBe(15000000)
        ->and($this->villa->fresh()->for_sale)->toBeTrue()
        ->and($this->villa->fresh()->asking_price_cents)->toBeNull()
        ->and($this->apt->fresh()->toArray())->not->toHaveKeys(['for_sale', 'asking_price_cents']);

    $this->get(route('admin.properties.show', $this->apt))->assertSee('For sale')->assertSee('$150,000');
    $this->get(route('admin.buildings.show', $this->building))->assertSee('For sale');

    // The "For sale" filter lists units and standalone properties that are for sale, nothing else.
    Livewire::test('pages::admin.home')
        ->assertSee('For sale')
        ->call('show', 'sale')
        ->assertSet('type', 'sale')
        ->assertCount('properties', 2);

    // Taking it off the market drops the price.
    Livewire::test('pages::admin.property-form', ['property' => $this->apt->fresh()])
        ->set('for_sale', false)
        ->call('save');

    expect($this->apt->fresh()->only('for_sale', 'asking_price_cents'))->toBe(['for_sale' => false, 'asking_price_cents' => null]);
});

test('clients and building contacts never see that a property is for sale', function () {
    $this->apt->update(['for_sale' => true, 'asking_price_cents' => 15000000]);
    $keeper = User::factory()->concierge()->create(['locale' => 'en']);
    $this->building->forceFill(['concierge_id' => $keeper->id])->save();

    $this->actingAs($this->owner);
    foreach ([route('client.home'), route('client.properties.show', $this->apt)] as $page) {
        $this->get($page)->assertOk()->assertDontSee('For sale')->assertDontSee('150,000');
    }

    $this->actingAs($keeper)->get(route('contact.buildings.show', $this->building))
        ->assertOk()->assertDontSee('For sale')->assertDontSee('150,000');
});

test('in Arabic a bare count is introduced by عدد, never an amount of money', function () {
    $this->admin->update(['locale' => 'ar']);

    $this->actingAs($this->admin)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('عدد طلبات الصيانة المفتوحة')
        ->assertSee('عدد العملاء')
        ->assertDontSee('عدد إجمالي المستحق');

    $this->get(route('admin.home'))->assertSee('عدد العقارات المُدارة');
});

test('an English PDF carries no direction marks, and an Arabic one keeps a unit number whole', function () {
    Locales::with('en', function () {
        expect(Documents::ltr('$200.00'))->toBe('$200.00');
    });

    Locales::with('ar', function () {
        expect(Documents::ltr('$200.00'))->toBe("\u{202A}\$200.00\u{202C}")
            ->and(Documents::text("Sahat · الشقة \u{200E}3B"))->toBe("Sahat · الشقة \u{202A}3B\u{202C}")
            ->and(Documents::text('Villa Faqra'))->toBe("\u{202A}Villa Faqra\u{202C}");
    });
});
