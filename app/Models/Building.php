<?php

namespace App\Models;

use Database\Factories\BuildingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $name
 * @property string|null $address
 * @property string|null $photo_path
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'address', 'photo_path', 'notes'])]
class Building extends Model
{
    /** @use HasFactory<BuildingFactory> */
    use HasFactory;

    /** Largest photo upload, in kilobytes. */
    public const PHOTO_MAX_KB = 5120;

    /**
     * Announcements are deleted one by one, so their photo files go too.
     */
    protected static function booted(): void
    {
        static::deleting(fn (Building $building) => $building->announcements()->get()->each->delete());
    }

    /**
     * A building photo: a real JPEG, PNG or WebP image (type sniffed from the content, not the
     * file name; never SVG, which can carry scripts), at most 5 MB. The dimensions check makes
     * PHP actually read the image, so a renamed non-image fails.
     *
     * @return list<string>
     */
    public static function photoRules(): array
    {
        return [
            'nullable',
            'file',
            'mimes:jpg,jpeg,png,webp',
            'mimetypes:image/jpeg,image/png,image/webp',
            'dimensions:min_width=1,min_height=1,max_width=12000,max_height=12000',
            'max:'.self::PHOTO_MAX_KB,
        ];
    }

    /**
     * Plain messages for photoRules() on $field (a wildcard like "uploads.gallery.*" works too):
     * the limit in MB, not "5120 kilobytes", and no field names.
     *
     * @return array<string, string>
     */
    public static function photoMessages(string $field = 'photo'): array
    {
        $type = __('Choose a JPEG, PNG or WebP photo.');

        return [
            "{$field}.max" => __('This photo is too large: :mb MB at most.', ['mb' => self::PHOTO_MAX_KB / 1024]),
            "{$field}.mimes" => $type,
            "{$field}.mimetypes" => $type,
            "{$field}.file" => __('This photo could not be uploaded. Try again, or choose a smaller photo.'),
            "{$field}.uploaded" => __('This photo could not be uploaded. Try again, or choose a smaller photo.'),
            "{$field}.dimensions" => __('This photo could not be read. Choose another one.'),
        ];
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    /**
     * @return HasMany<Apartment, $this>
     */
    public function apartments(): HasMany
    {
        return $this->hasMany(Apartment::class);
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * @return HasMany<Announcement, $this>
     */
    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class);
    }
}
