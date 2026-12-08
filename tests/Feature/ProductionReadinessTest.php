<?php

use App\Models\User;
use App\Providers\AppServiceProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;

/*
| Production settings: only the admin is ever seeded, HTTPS everywhere, branded error pages,
| daily backups kept 14 days.
*/

function inProduction(): void
{
    app()->detectEnvironment(fn () => 'production');
}

afterEach(function () {
    app()->detectEnvironment(fn () => 'testing');
});

test('the seeder creates only the admin, also in production', function () {
    config(['building.admin' => ['name' => 'Georges', 'username' => 'georges', 'phone' => '03111111', 'password' => 'S3cure!Admin#Pass-2026']]);
    inProduction();
    Password::defaults(fn () => Password::min(12)->mixedCase()->letters()->numbers()->symbols());

    (new DatabaseSeeder)->run();
    (new DatabaseSeeder)->run();

    expect(User::count())->toBe(1)
        ->and(User::first()->isAdmin())->toBeTrue()
        ->and(DB::table('buildings')->count())->toBe(0)
        ->and(DB::table('apartments')->count())->toBe(0);
});

test('in production the seeder refuses a weak admin password', function () {
    config(['building.admin' => ['name' => 'Admin', 'username' => 'admin', 'phone' => '03111111', 'password' => 'password']]);
    inProduction();
    Password::defaults(fn () => Password::min(12)->mixedCase()->letters()->numbers()->symbols());

    expect(fn () => (new DatabaseSeeder)->run())->toThrow(RuntimeException::class, 'ADMIN_PASSWORD is too weak');
    expect(User::count())->toBe(0);
});

test('there is no demo seeder, and the factories are dev-only (faker is a dev dependency)', function () {
    expect(File::files(database_path('seeders')))->toHaveCount(1)
        ->and(json_decode(file_get_contents(base_path('composer.json')), true)['require-dev'])->toHaveKey('fakerphp/faker');
});

test('production forces HTTPS for every generated URL', function () {
    inProduction();
    (new AppServiceProvider(app()))->boot();

    expect(url('/my'))->toStartWith('https://')
        ->and(route('login'))->toStartWith('https://');

    URL::forceHttps(false);
});

test('production sends HSTS over HTTPS', function () {
    inProduction();

    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

test('.env.example is ready for production', function () {
    $env = file_get_contents(base_path('.env.example'));

    foreach ([
        'APP_ENV=production', 'APP_DEBUG=false', 'APP_URL=https://', 'APP_TIMEZONE=Asia/Beirut',
        'DB_CONNECTION=mysql', 'QUEUE_CONNECTION=database', 'SESSION_DRIVER=database',
        'SESSION_SECURE_COOKIE=true', 'SESSION_HTTP_ONLY=true', 'SESSION_SAME_SITE=lax',
        'VAPID_PUBLIC_KEY=', 'VAPID_PRIVATE_KEY=', 'MONTHLY_REMINDER_AT=', 'TRUSTED_PROXIES=', 'BACKUP_KEEP_DAYS=14',
    ] as $line) {
        expect($env)->toContain($line);
    }
});

test('composer requires PHP 8.4, the version the suite runs on', function () {
    expect(json_decode(file_get_contents(base_path('composer.json')), true)['require']['php'])->toBe('^8.4')
        ->and(PHP_VERSION_ID)->toBeGreaterThanOrEqual(80400);
});

// ---- Error pages ----

test('error pages are branded and translated', function (int $code, string $english, string $arabic) {
    $html = view("errors.{$code}")->render();
    expect($html)->toContain($english)->toContain('luc-logo-full.png')->toContain('Error '.$code);

    app()->setLocale('ar');
    expect(view("errors.{$code}")->render())->toContain($arabic)->toContain('dir="rtl"');
})->with([
    [403, 'Access denied', 'الدخول غير مسموح'],
    [404, 'Page not found', 'الصفحة غير موجودة'],
    [419, 'Page expired', 'انتهت صلاحية الصفحة'],
    [429, 'Too many attempts', 'محاولات كثيرة'],
    [500, 'Something went wrong', 'حدث خطأ ما'],
    [503, 'Back soon', 'نعود قريبًا'],
]);

test('an unknown URL shows the 404 page in the visitor\'s language', function () {
    $this->get('/no-such-page')->assertNotFound()->assertSee('Page not found');

    $this->withUnencryptedCookie('locale', 'ar')->get('/no-such-page')
        ->assertNotFound()
        ->assertSee('الصفحة غير موجودة')
        ->assertSee('dir="rtl"', false);
});

test('an owner on an admin page gets the branded 403 page', function () {
    $this->actingAs(User::factory()->owner()->create(['locale' => 'en']))
        ->get(route('admin.home'))
        ->assertForbidden()
        ->assertSee('Access denied')
        ->assertSee('data-test="error-page"', false);
});

test('a server error shows the branded 500 page without details', function () {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/_boom', fn () => throw new RuntimeException('secret detail'));

    $this->get('/_boom')
        ->assertStatus(500)
        ->assertSee('Something went wrong')
        ->assertDontSee('secret detail');
});

// ---- Backups ----

test('the daily backup writes a gzipped copy and keeps 14 days', function () {
    $dir = storage_path('framework/testing/backups-'.uniqid());
    config(['building.backup.path' => $dir, 'building.backup.keep_days' => 14]);
    File::ensureDirectoryExists($dir);

    $old = "{$dir}/backup-2026-11-01-030000.sqlite.gz";
    $recent = "{$dir}/backup-2026-12-01-030000.sqlite.gz";
    File::put($old, 'old');
    File::put($recent, 'recent');
    touch($old, now()->subDays(15)->getTimestamp());
    touch($recent, now()->subDays(13)->getTimestamp());

    // A database file of its own: the test database runs inside a transaction, where SQLite cannot copy itself.
    $database = "{$dir}/app.sqlite";
    touch($database);
    config(['database.connections.backup_test' => ['driver' => 'sqlite', 'database' => $database, 'foreign_key_constraints' => true]]);
    $default = config('database.default');
    config(['database.default' => 'backup_test']);
    DB::statement('create table notes (text varchar(50))');
    DB::table('notes')->insert(['text' => 'Backup check']);

    try {
        expect(Artisan::call('backup:database'))->toBe(0);
    } finally {
        DB::disconnect('backup_test');
        config(['database.default' => $default]);
    }

    $written = collect(File::glob("{$dir}/backup-*.sqlite.gz"))->reject(fn ($f) => in_array($f, [$old, $recent], true));
    expect($written)->toHaveCount(1)
        ->and(gzdecode(file_get_contents($written->first())))->toStartWith('SQLite format 3')->toContain('Backup check')
        ->and(file_exists($old))->toBeFalse()
        ->and(file_exists($recent))->toBeTrue();

    File::deleteDirectory($dir);
});

test('the backup, the monthly reminder and the queue worker are scheduled', function () {
    Artisan::call('schedule:list');
    $list = Artisan::output();

    expect($list)->toContain('backup:database')->toContain('notifications:monthly-reminder')->toContain('queue:work');
});
