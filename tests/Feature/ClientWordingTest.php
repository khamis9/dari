<?php

use Illuminate\Support\Facades\File;

/*
| "Owner" is "Client" (عميل) everywhere the user reads: translation files, and the strings that Blade
| views and app code translate. Names in code (owner_id, the owner() relation) are not shown.
*/

function translatedValues(): array
{
    $values = [];

    foreach (['en', 'ar'] as $locale) {
        $json = lang_path("{$locale}.json");
        $values += collect(File::exists($json) ? json_decode(File::get($json), true) : [])
            ->mapWithKeys(fn ($v, $k) => ["{$locale}.json: {$k}" => $v])->all();

        foreach (File::files(lang_path($locale)) as $file) {
            $values += collect(Arr::dot(require $file->getPathname()))
                ->mapWithKeys(fn ($v, $k) => ["{$locale}/{$file->getFilename()}: {$k}" => $v])->all();
        }
    }

    return $values;
}

test('no translation says owner', function () {
    // ملاك (owners), but not inside أملاك (holdings: "إدارة أملاك الغير", third-party property management).
    $owner = collect(translatedValues())
        ->filter(fn ($value) => is_string($value) && preg_match('/\bowners?\b|مالك|المالك|(?<!أ)ملاك/iu', $value) === 1);

    expect($owner->all())->toBe([]);
});

test('no string the app translates says owner', function () {
    $files = collect(File::allFiles(resource_path('views')))->merge(File::allFiles(app_path()))
        ->filter(fn ($file) => str_ends_with($file->getFilename(), '.php'));

    $found = [];
    foreach ($files as $file) {
        preg_match_all("/(?:__|trans_choice)\(\s*'((?:[^'\\\\]|\\\\.)*)'/", File::get($file->getPathname()), $matches);
        foreach ($matches[1] as $string) {
            // The owners' union is what a building's union is called; it is not a word for a client.
            if (preg_match('/\bowners?\b/i', str_replace("owners\\' union", '', $string)) === 1) {
                $found[] = $file->getFilename().': '.$string;
            }
        }
    }

    expect($found)->toBe([]);
});

test('the client words are translated into Arabic', function () {
    app()->setLocale('ar');

    expect(__('Client'))->toBe('العميل')
        ->and(__('Clients'))->toBe('العملاء')
        ->and(__('New client'))->toBe('عميل جديد')
        ->and(__('Properties'))->toBe('العقارات');
});
