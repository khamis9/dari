<?php

use App\Enums\ServiceFrequency;
use App\Enums\ServiceSubtype;
use App\Models\Attachment;
use App\Models\PettyCashEntry;
use App\Models\Property;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

/*
| Documents (PDFs and photos) of services, their items, petty cash spendings, contracts and leases: private files, for
| admins only.
*/

beforeEach(function () {
    Storage::fake('local');

    $this->admin = User::factory()->admin()->create();
    $this->client = User::factory()->client()->create();
    $this->villa = Property::factory()->standalone($this->client)->create();
    $this->service = Service::create(['property_id' => $this->villa->id, 'subtype' => ServiceSubtype::Cleaning, 'frequency' => ServiceFrequency::Monthly]);
    $this->service->planNext('2026-12-20');
});

function pdf(string $name = 'invoice.pdf', int $kb = 20): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n".str_repeat("% filler line\n", intdiv($kb * 1024, 14)).'%%EOF');
}

test('documents are added, listed and removed on each kind of record', function (Closure $make) {
    $record = $make($this);
    $this->actingAs($this->admin);

    $component = Livewire::test('attachments', ['record' => $record])
        ->set('pickedDocuments', [pdf('فاتورة 12.pdf'), UploadedFile::fake()->image('stairs.jpg', 800, 600)])
        ->assertHasNoErrors()->assertSee('فاتورة 12.pdf')->assertSee('stairs.jpg');

    $files = $record->attachments()->get();
    expect($files->pluck('name')->all())->toBe(['فاتورة 12.pdf', 'stairs.jpg'])
        ->and($files[0]->isPdf())->toBeTrue()
        ->and($files[0]->uploaded_by_id)->toBe($this->admin->id);
    Storage::disk('local')->assertExists($files->pluck('path')->all());

    $component->call('removeAttachment', $files[0]->id)->assertDontSee('فاتورة 12.pdf');
    Storage::disk('local')->assertMissing($files[0]->path);

    $record->delete();
    expect(Attachment::count())->toBe(0);
    Storage::disk('local')->assertMissing($files[1]->path);
})->with([
    'service' => [fn ($t): Model => $t->service],
    'service item' => [fn ($t): Model => $t->service->openItem],
    'contract' => [fn ($t): Model => $t->client->contract()->create(['type' => 'one_time', 'starts_on' => '2026-01-01'])],
    'lease' => [fn ($t): Model => makeLease(['property_id' => $t->villa->id, 'tenant_id' => User::factory()->tenant()->create()->id])],
]);

test('only PDFs and photos up to 5 MB, ten per record', function () {
    $this->actingAs($this->admin);
    $component = Livewire::test('attachments', ['record' => $this->service]);

    foreach ([UploadedFile::fake()->createWithContent('page.html', '<script>alert(1)</script>'), pdf('large.pdf', 5200)] as $file) {
        $component->set('pickedDocuments', [$file])->assertHasErrors('pickedDocuments');
    }
    expect(Attachment::count())->toBe(0);

    // Its name says PDF, its content does not (a real file: Livewire's fake uploads go by the name).
    $path = tempnam(sys_get_temp_dir(), 'doc');
    file_put_contents($path, '<html><script>alert(1)</script></html>');
    $check = Validator::make(['file' => new UploadedFile($path, 'invoice.pdf', 'application/pdf', null, true)], ['file' => [Attachment::rule()]]);
    expect($check->fails())->toBeTrue();
    file_put_contents($path, "%PDF-1.4\n%%EOF");
    expect(Validator::make(['file' => new UploadedFile($path, 'invoice.pdf', 'application/pdf', null, true)], ['file' => [Attachment::rule()]])->passes())->toBeTrue();
    unlink($path);

    $component->set('pickedDocuments', array_map(fn (int $i) => pdf("{$i}.pdf"), range(1, 11)))->assertHasErrors('pickedDocuments');
    expect(Attachment::count())->toBe(Attachment::MAX_FILES);
});

test('a document opens for admins only, and is never kept by a proxy', function () {
    $this->service->attachFiles([pdf()]);
    $url = route('admin.attachments.show', Attachment::sole());

    $this->get($url)->assertRedirect(route('login'));
    foreach (['client', 'tenant', 'concierge'] as $role) {
        $this->actingAs(User::factory()->{$role}()->create())->get($url)->assertForbidden();
    }
    // Not even the client it is about.
    $this->actingAs($this->client)->get($url)->assertForbidden();

    $response = $this->actingAs($this->admin)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');

    Storage::disk('local')->delete(Attachment::sole()->path);
    $this->get($url)->assertNotFound();
});

test('the component refuses everyone else, and the receipts of petty cash', function () {
    $this->actingAs($this->client);
    Livewire::test('attachments', ['record' => $this->service])->assertForbidden();

    $this->actingAs($this->admin);
    $entry = PettyCashEntry::create(['holder_id' => $this->admin->id, 'kind' => 'spent', 'amount_cents' => 100, 'entry_date' => '2026-12-01', 'description' => 'Stamps']);
    Livewire::test('attachments', ['record' => $entry])->assertNotFound();

    // A document of another record is not removed through this one.
    $other = Service::create(['property_id' => $this->villa->id, 'subtype' => ServiceSubtype::Laundry, 'frequency' => ServiceFrequency::OnRequest]);
    $other->attachFiles([pdf()]);
    Livewire::test('attachments', ['record' => $this->service])->call('removeAttachment', Attachment::sole()->id)->assertNotFound();
    expect(Attachment::count())->toBe(1);
});

test('documents picked in the service and record forms are saved with them', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.service-form')
        ->set('property_id', (string) $this->villa->id)->set('next_on', '2026-12-20')
        ->set('pickedDocuments', [pdf('offer.pdf'), pdf('second.pdf')])->call('discardDocument', 1)
        ->call('save')->assertHasNoErrors();
    expect(Service::query()->latest('id')->first()->attachments()->pluck('name')->all())->toBe(['offer.pdf']);

    $item = $this->service->openItem;
    Livewire::test('pages::admin.service-item-form', ['service' => $this->service])
        ->set('done_on', now('Asia/Beirut')->toDateString())
        ->set('pickedDocuments', [pdf('december.pdf')])->call('save')->assertHasNoErrors();
    expect($item->attachments()->pluck('name')->all())->toBe(['december.pdf']);
});

test('deleting a client deletes the files of their contract and services', function () {
    $client = User::factory()->client()->create();
    $contract = $client->contract()->create(['type' => 'one_time', 'starts_on' => '2026-01-01']);
    $service = Service::create(['client_id' => $client->id, 'subtype' => ServiceSubtype::Inheritance, 'frequency' => ServiceFrequency::OneTime]);
    $contract->attachFiles([pdf()]);
    $service->attachFiles([pdf()]);
    $paths = Attachment::pluck('path')->all();

    $client->delete();

    expect(Attachment::count())->toBe(0);
    Storage::disk('local')->assertMissing($paths);
});
