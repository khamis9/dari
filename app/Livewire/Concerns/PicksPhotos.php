<?php

namespace App\Livewire\Concerns;

use App\Models\AnnouncementPhoto;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Livewire\WithFileUploads;

/**
 * The photo sets of a maintenance form (x-photo-field), up to MaintenanceRequest::MAX_PHOTOS of each kind.
 * Each photo is checked as it is picked, then waits in $uploads until the form is saved.
 */
trait PicksPhotos
{
    use WithFileUploads;

    /** What the file inputs just picked, per kind; checked, then moved to $uploads. */
    public array $picked = [];

    /** New photos waiting for Save, per kind. */
    public array $uploads = [];

    /** @return list<string> */
    abstract protected function photoKinds(): array;

    /** Photos of this kind that are already saved and staying. */
    protected function savedPhotoCount(string $kind): int
    {
        return 0;
    }

    public function mountPicksPhotos(): void
    {
        $this->picked = $this->uploads = array_fill_keys($this->photoKinds(), []);
    }

    protected function photoCount(string $kind): int
    {
        return $this->savedPhotoCount($kind) + count($this->uploads[$kind] ?? []);
    }

    public function updatedPicked(): void
    {
        foreach ($this->photoKinds() as $kind) {
            $files = Arr::wrap($this->picked[$kind] ?? []);

            if ($files === []) {
                continue;
            }

            $this->resetErrorBag("picked.{$kind}");

            foreach ($files as $file) {
                if ($this->photoCount($kind) >= MaintenanceRequest::MAX_PHOTOS) {
                    $this->addError("picked.{$kind}", $this->tooManyPhotos());
                    break;
                }

                $check = Validator::make(['photo' => $file], ['photo' => AnnouncementPhoto::rules()], Property::photoMessages(), ['photo' => __('Photo')]);

                if ($check->fails()) {
                    $this->addError("picked.{$kind}", $check->errors()->first('photo'));

                    continue;
                }

                $this->uploads[$kind][] = $file;
            }

            $this->picked[$kind] = [];
        }
    }

    public function discardUpload(string $kind, int $index): void
    {
        if (isset($this->uploads[$kind][$index])) {
            array_splice($this->uploads[$kind], $index, 1);
            $this->resetErrorBag();
        }
    }

    /**
     * Rules, messages and names of the waiting photos, for the form's own validate().
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, string>}
     */
    protected function photoValidation(): array
    {
        $rules = $messages = $names = [];

        foreach ($this->photoKinds() as $kind) {
            $rules["uploads.{$kind}"] = [function (string $attribute, mixed $value, Closure $fail) use ($kind): void {
                if ($this->photoCount($kind) > MaintenanceRequest::MAX_PHOTOS) {
                    $fail($this->tooManyPhotos());
                }
            }];
            $rules["uploads.{$kind}.*"] = AnnouncementPhoto::rules();
            $messages += Property::photoMessages("uploads.{$kind}.*");
            $names["uploads.{$kind}.*"] = __('Photo');
        }

        return [$rules, $messages, $names];
    }

    private function tooManyPhotos(): string
    {
        return __('At most :max photos here.', ['max' => MaintenanceRequest::MAX_PHOTOS]);
    }
}
