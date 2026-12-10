<?php

use App\Models\Announcement;
use App\Models\Apartment;
use App\Models\Building;
use App\Models\Charge;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\BalanceReminder;
use App\Notifications\NewAnnouncement;
use App\Notifications\NewExpense;
use App\Notifications\OwnerNotification;
use App\Support\Locales;
use App\Support\WhatsApp;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\SubscriptionInterface;
use Minishlink\WebPush\WebPush;
use NotificationChannels\WebPush\WebPushChannel;

const LRM = "\u{200E}";

beforeEach(function () {
    config(['app.name' => 'Dari']);
    config(['webpush.vapid.public_key' => 'test-public-key', 'webpush.vapid.private_key' => 'test-private-key']);

    // The admin works in English; the owner reads Arabic.
    $this->admin = User::factory()->admin()->create(['locale' => 'en']);
    $this->owner = User::factory()->owner()->create(['locale' => 'ar', 'phone' => '03123456']);
    $this->building = Building::factory()->create(['name' => 'Cedar Tower']);
    $this->apartment = Apartment::create(['building_id' => $this->building->id, 'number' => 'A1', 'area' => 100, 'owner_id' => $this->owner->id]);

    $this->owner->updatePushSubscription('https://push.example.com/phone', 'key', 'auth');
    $this->pushed = new ArrayObject;
    $webPush = Mockery::mock(WebPush::class);
    $webPush->shouldReceive('queueNotification')->andReturnUsing(function (SubscriptionInterface $subscription, string $payload): void {
        $this->pushed[] = json_decode($payload, true);
    });
    $webPush->shouldReceive('flush')->andReturnUsing(function (): Generator {
        foreach ($this->pushed as $push) {
            yield new MessageSentReport(new Request('POST', 'https://push.example.com/phone'), new Response(201), true, 'OK');
        }
    });
    app()->when(WebPushChannel::class)->needs(WebPush::class)->give(fn () => $webPush);

    // The request that triggers everything is the English-speaking admin's.
    app()->setLocale('en');
    $this->actingAs($this->admin);
});

/** The saved notification's text as the list renders it in the given language. */
function listText(User $user, string $locale): string
{
    return Locales::with($locale, fn () => OwnerNotification::textFor($user->notifications()->sole()));
}

function whatsappText(string $url): string
{
    return rawurldecode(substr($url, strpos($url, '?text=') + 6));
}

test('an expense added by an English admin reaches the Arabic owner in Arabic: saved, pushed and listed', function () {
    Livewire::test('pages::admin.expense-form', ['building' => $this->building])
        ->set('title', 'Diesel')->set('amount', '95')
        ->call('save')->assertHasNoErrors();

    $expected = 'مصروف جديد: Diesel، حصتك '.LRM.'$95.00 عن الشقة A1';

    // Saved as a kind and parameters, not as text.
    $data = $this->owner->notifications()->sole()->data;
    expect($data)->toMatchArray(['kind' => 'expense', 'params' => ['title' => 'Diesel', 'cents' => 9500, 'apartment' => 'A1']])
        ->and($data)->not->toHaveKey('text');

    // Pushed in Arabic, tagged Arabic and right-to-left.
    expect($this->pushed)->toHaveCount(1)
        ->and($this->pushed[0])->toMatchArray(['title' => 'داري · مصروف جديد', 'body' => $expected, 'lang' => 'ar', 'dir' => 'rtl']);

    // Listed in Arabic for the Arabic owner.
    $this->actingAs($this->owner)->get(route('owner.notifications.index'))->assertSee($expected);

    expect(app()->getLocale())->toBe('ar'); // the owner's own request; the admin's was English throughout
});

test('an announcement added by an English admin pushes the Arabic title to the Arabic owner', function () {
    Livewire::test('pages::admin.announcement-form', ['building' => $this->building])
        ->set('title', 'قطع المياه')->set('body', 'x')
        ->call('save')->assertHasNoErrors();

    expect($this->pushed[0])->toMatchArray(['title' => 'داري · إعلان جديد', 'body' => 'قطع المياه', 'lang' => 'ar', 'dir' => 'rtl'])
        ->and($this->owner->notifications()->sole()->data['params'])->toBe(['title' => 'قطع المياه']);
});

test('the monthly reminder is Arabic for an Arabic owner even when run in English, and says so in the push', function () {
    $expense = Expense::create(['building_id' => $this->building->id, 'title' => 'Diesel', 'amount_cents' => 12000, 'expense_date' => '2026-12-01']);
    Charge::create(['expense_id' => $expense->id, 'apartment_id' => $this->apartment->id, 'amount_cents' => 12000]);
    Payment::create(['apartment_id' => $this->apartment->id, 'amount_cents' => 2000, 'payment_date' => '2026-12-02', 'method' => 'cash']);

    $this->artisan('notifications:monthly-reminder')->assertSuccessful();

    expect(app()->getLocale())->toBe('en')
        ->and($this->pushed[0])->toMatchArray(['title' => 'داري · تذكير شهري', 'body' => 'رصيدك المستحق '.LRM.'$100.00', 'lang' => 'ar', 'dir' => 'rtl'])
        ->and(listText($this->owner, 'ar'))->toBe('رصيدك المستحق '.LRM.'$100.00');
});

test('an owner with no saved language gets Arabic notifications', function () {
    $this->owner->update(['locale' => null]);

    NewAnnouncement::sendFor(Announcement::create(['building_id' => $this->building->id, 'title' => 'x', 'body' => 'x', 'announcement_date' => '2026-12-09']));

    expect($this->pushed[0])->toMatchArray(['title' => 'داري · إعلان جديد', 'lang' => 'ar']);
});

test('switching language translates the whole notifications list, old notifications included', function () {
    $expense = Expense::create(['building_id' => $this->building->id, 'title' => 'Diesel', 'amount_cents' => 12000, 'expense_date' => '2026-12-01']);
    Charge::create(['expense_id' => $expense->id, 'apartment_id' => $this->apartment->id, 'amount_cents' => 12000]);
    $this->owner->notify(new NewExpense($expense, $this->apartment, 9500));
    $this->artisan('notifications:monthly-reminder')->assertSuccessful();

    $this->actingAs($this->owner)->get(route('owner.notifications.index'))
        ->assertSee('مصروف جديد: Diesel', false)
        ->assertSee('رصيدك المستحق', false)
        ->assertSee('الإشعارات')
        ->assertDontSee('Your balance is')
        ->assertDontSee('New expense:');

    // The owner switches to English: the same saved notifications now read in English.
    $this->post(route('locale.update'), ['locale' => 'en'])->assertRedirect();
    expect($this->owner->fresh()->locale)->toBe('en');

    $this->get(route('owner.notifications.index'))
        ->assertSee('New expense: Diesel, your share $95.00 for apartment A1')
        ->assertSee('Your balance is $120.00')
        ->assertSee('Notifications')
        ->assertDontSee('رصيدك المستحق');

    // ... and back.
    $this->post(route('locale.update'), ['locale' => 'ar']);
    $this->get(route('owner.notifications.index'))->assertSee('رصيدك المستحق', false);
    expect($this->owner->fresh()->locale)->toBe('ar');

    // Switching never rewrote what is saved.
    expect($this->owner->notifications()->get()->every(fn ($n) => ! isset($n->data['text'])))->toBeTrue();
});

test('the language switch saves the locale on the user from every page that has it', function () {
    $this->actingAs($this->admin);

    foreach ([route('admin.home'), route('profile.edit')] as $page) {
        $this->get($page)->assertSee('data-test="language-switch"', false);
    }

    $this->post(route('locale.update'), ['locale' => 'ar']);
    expect($this->admin->fresh()->locale)->toBe('ar');

    $this->post(route('locale.update'), ['locale' => 'en']);
    expect($this->admin->fresh()->locale)->toBe('en');
});

test('a language chosen on the login page is saved on the account that logs in, unless it has one', function () {
    $fresh = User::factory()->owner()->create(['locale' => null, 'username' => 'fresh', 'password' => 'secret-pass-1']);
    $saved = User::factory()->owner()->create(['locale' => 'ar', 'username' => 'saved', 'password' => 'secret-pass-1']);
    auth()->logout();

    $this->post(route('locale.update'), ['locale' => 'en']);
    $this->post(route('login.store'), ['login' => 'fresh', 'password' => 'secret-pass-1'])->assertRedirect();
    expect($fresh->fresh()->locale)->toBe('en');

    auth()->logout();
    $this->post(route('login.store'), ['login' => 'saved', 'password' => 'secret-pass-1'])->assertRedirect();
    expect($saved->fresh()->locale)->toBe('ar');
});

test('WhatsApp receipts and reminders follow the owner\'s language, whatever the admin\'s', function () {
    $expense = Expense::create(['building_id' => $this->building->id, 'title' => 'Diesel', 'amount_cents' => 15000, 'expense_date' => '2026-12-01']);
    Charge::create(['expense_id' => $expense->id, 'apartment_id' => $this->apartment->id, 'amount_cents' => 15000]);
    $payment = Payment::create(['apartment_id' => $this->apartment->id, 'amount_cents' => 10000, 'payment_date' => '2026-12-09', 'method' => 'cash']);

    $this->admin->update(['locale' => 'en']);
    app()->setLocale('en');

    $receipt = whatsappText(WhatsApp::receiptUrl($payment));
    $reminder = whatsappText(WhatsApp::reminderUrl($this->apartment));

    expect($receipt)->toContain('إيصال دفع', 'المبلغ المستلم: '.LRM.'$100.00', '9 كانون الأول 2026', 'الرصيد المتبقي: '.LRM.'$50.00')
        ->and($receipt)->not->toContain('Payment receipt')
        ->and($reminder)->toContain('الرصيد المتبقي: '.LRM.'$50.00')->not->toContain('Remaining balance');

    // An English owner gets English even when the admin's screen is Arabic.
    $this->owner->update(['locale' => 'en']);
    app()->setLocale('ar');

    expect(whatsappText(WhatsApp::receiptUrl($payment->fresh())))->toContain('Payment receipt', 'Amount received: $100.00', 'Remaining balance: $50.00')
        ->and(whatsappText(WhatsApp::reminderUrl($this->apartment->fresh())))->toContain('Remaining balance: $50.00');

    // No saved language: Arabic.
    $this->owner->update(['locale' => null]);
    app()->setLocale('en');

    expect(whatsappText(WhatsApp::reminderUrl($this->apartment->fresh())))->toContain('الرصيد المتبقي');
});

test('amounts keep their left-to-right mark in every Arabic text', function () {
    $texts = Locales::with('ar', fn () => [
        NewExpense::render(['title' => 'x', 'cents' => 9500, 'apartment' => 'A1']),
        BalanceReminder::render(['apartments' => [['id' => 1, 'number' => 'A1', 'cents' => 5000]]]),
        BalanceReminder::render(['apartments' => [['id' => 1, 'number' => 'A1', 'cents' => 5000], ['id' => 2, 'number' => 'A2', 'cents' => 7000]]]),
        WhatsApp::balanceLine(5000, 'ar'),
        WhatsApp::balanceLine(-5000, 'ar'),
        WhatsApp::balanceLine(0, 'ar'),
        __('whatsapp.receipt', ['building' => 'b', 'apartment' => 'a', 'amount' => '$1.00', 'date' => 'd', 'balance' => 'x'], 'ar'),
    ]);

    foreach ($texts as $text) {
        // Every "$" that starts an amount is preceded by the mark.
        expect(preg_match_all('/\$\d/', $text))->toBe(preg_match_all('/\x{200E}\$\d/u', $text));
    }
});

test('notifications saved as plain text before this change are converted, or still shown as saved', function () {
    $announcement = Announcement::create(['building_id' => $this->building->id, 'title' => 'Water cut', 'body' => 'x', 'announcement_date' => '2026-12-08']);
    $expense = Expense::create(['building_id' => $this->building->id, 'title' => 'Diesel', 'amount_cents' => 12000, 'expense_date' => '2026-12-01']);
    Charge::create(['expense_id' => $expense->id, 'apartment_id' => $this->apartment->id, 'amount_cents' => 12000]);

    $insert = function (string $type, array $data): string {
        $id = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $id, 'type' => $type, 'notifiable_type' => $this->owner->getMorphClass(), 'notifiable_id' => $this->owner->id,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    };

    $a = $insert(NewAnnouncement::class, ['kind' => 'announcement', 'text' => 'Water cut', 'url' => '/x', 'building' => 'Cedar Tower', 'announcement_id' => $announcement->id]);
    $e = $insert(NewExpense::class, ['kind' => 'expense', 'text' => 'New expense: Diesel, your share $120.00 for apartment A1', 'url' => '/x', 'expense_id' => $expense->id, 'apartment_id' => $this->apartment->id]);
    $b = $insert(BalanceReminder::class, ['kind' => 'balance', 'text' => 'Your balance is $1,250.50', 'url' => route('owner.apartments.show', $this->apartment, false)]);
    $m = $insert(BalanceReminder::class, ['kind' => 'balance', 'text' => "رصيدك المستحق \u{200E}\$170.00 (الشقة B1: \u{200E}\$50.00، الشقة B2: \u{200E}\$120.00)", 'url' => '/my']);
    $gone = $insert(NewAnnouncement::class, ['kind' => 'announcement', 'text' => 'Deleted one', 'url' => '/x', 'announcement_id' => 999]);

    (require database_path('migrations/2026_12_09_000001_store_notification_params.php'))->up();

    $data = fn (string $id) => json_decode(DB::table('notifications')->where('id', $id)->value('data'), true);

    expect($data($a)['params'])->toBe(['title' => 'Water cut'])
        ->and($data($e)['params'])->toBe(['title' => 'Diesel', 'cents' => 12000, 'apartment' => 'A1'])
        ->and($data($b)['params']['apartments'])->toBe([['id' => $this->apartment->id, 'number' => 'A1', 'cents' => 125050]])
        ->and($data($m)['params']['apartments'])->toBe([['id' => null, 'number' => 'B1', 'cents' => 5000], ['id' => null, 'number' => 'B2', 'cents' => 12000]])
        ->and($data($a))->not->toHaveKey('text')
        // Its announcement is gone: it keeps the text it was saved with.
        ->and($data($gone))->not->toHaveKey('params')->and($data($gone)['text'])->toBe('Deleted one');

    $render = fn (string $id, string $locale) => Locales::with($locale, fn () => OwnerNotification::textFor($this->owner->notifications()->findOrFail($id)));

    expect($render($e, 'ar'))->toBe('مصروف جديد: Diesel، حصتك '.LRM.'$120.00 عن الشقة A1')
        ->and($render($e, 'en'))->toBe('New expense: Diesel, your share $120.00 for apartment A1')
        ->and($render($b, 'ar'))->toBe('رصيدك المستحق '.LRM.'$1,250.50')
        ->and($render($m, 'en'))->toBe('Your balance is $170.00 (apartment B1: $50.00, apartment B2: $120.00)')
        ->and($render($gone, 'ar'))->toBe('Deleted one');

    // Running it again changes nothing.
    $before = DB::table('notifications')->pluck('data', 'id')->all();
    (require database_path('migrations/2026_12_09_000001_store_notification_params.php'))->up();
    expect(DB::table('notifications')->pluck('data', 'id')->all())->toBe($before);
});
