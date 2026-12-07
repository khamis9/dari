<?php

use App\Models\User;

test('manifest is served with name, start url, theme color and icons', function () {
    config(['app.name' => 'Darna']);

    $response = $this->get('/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJson([
            'name' => 'Darna',
            'start_url' => '/',
            'display' => 'standalone',
            'theme_color' => '#111111',
        ]);

    foreach ($response->json('icons') as $icon) {
        expect(public_path(ltrim($icon['src'], '/')))->toBeFile();
    }
    expect(collect($response->json('icons'))->pluck('purpose'))->toContain('maskable');
});

test('manifest name is Arabic in Arabic', function () {
    config(['app.name' => 'Darna']);

    $this->withSession(['locale' => 'ar'])
        ->get('/manifest.webmanifest')
        ->assertJson(['name' => 'دارنا', 'dir' => 'rtl', 'lang' => 'ar']);
});

test('pages link the manifest, icons and iOS meta tags', function () {
    expect(public_path('apple-touch-icon.png'))->toBeFile()
        ->and(public_path('favicon.ico'))->toBeFile()
        ->and(public_path('icons/favicon-32.png'))->toBeFile();

    $this->get(route('login'))
        ->assertSee('<link rel="manifest" href="'.route('manifest').'">', false)
        ->assertSee('<link rel="apple-touch-icon" href="/apple-touch-icon.png">', false)
        ->assertSee('name="apple-mobile-web-app-capable" content="yes"', false)
        ->assertSee('<link rel="icon" href="/icons/favicon-32.png" type="image/png" sizes="32x32">', false)
        ->assertSee('<meta name="theme-color" content="#111111">', false);
});

test('start url sends guests to login and users to their own home', function () {
    $this->get('/')->assertRedirect(route('login'));

    $this->actingAs(User::factory()->owner()->create())->get('/')->assertRedirect('/my');
    $this->actingAs(User::factory()->admin()->create())->get('/')->assertRedirect('/admin');
});
