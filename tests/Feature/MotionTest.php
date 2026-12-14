<?php

use App\Models\User;
use Illuminate\Support\Facades\File;

test('every internal link in the views uses wire:navigate', function () {
    $missing = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        $blade = preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());
        // "->" and "=>" would otherwise end the tag early.
        preg_match_all('/<a\s[^>]*>/s', str_replace(['->', '=>'], '.', $blade), $tags);

        foreach ($tags[0] as $tag) {
            // A new tab, a download or a phone number is not a page of the app.
            if (! preg_match('/wire:navigate|target="_blank"|\sdownload[\s>]|href="tel:/', $tag)) {
                $missing[] = $file->getRelativePathname().': '.$tag;
            }
        }
    }

    expect($missing)->toBe([]);
});

test('the phone tab bar is kept across page changes, and the page says which tab is current', function () {
    $this->actingAs(User::factory()->client()->create());

    $html = $this->get(route('profile.edit'))->assertOk()->getContent();

    expect($html)->toContain('x-persist="tab-bar"')
        ->toContain('data-tab-indicator')
        ->and(preg_match('/data-tab-state="([^"]+)"/', $html, $match))->toBe(1);

    $state = json_decode(html_entity_decode($match[1]), true);

    expect(array_column($state, 'active'))->toBe([false, false, false, true]);
});

test('the app draws its own loading bar instead of Livewire\'s', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('admin.home'))->assertOk()->assertSee('data-no-progress-bar', false);
});
