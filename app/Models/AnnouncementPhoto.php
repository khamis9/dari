<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A photo of an announcement: in its gallery, or in its "Before" or "After" set. The file is on
 * the private disk and only served to those who may read the announcement.
 *
 * @property int $id
 * @property int $announcement_id
 * @property string $kind gallery, before or after
 * @property string $path
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['announcement_id', 'kind', 'path', 'position'])]
class AnnouncementPhoto extends Model
{
    /** In the order they are shown (and the order that decides the "first photo"). */
    public const KINDS = ['gallery', 'before', 'after'];

    /** Private: never reachable under /storage. */
    public const DISK = 'local';

    /**
     * The same checks as a building photo: a real JPEG, PNG or WebP image, at most 5 MB.
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['required', ...array_values(array_diff(Building::photoRules(), ['nullable']))];
    }

    /** Relative URL, checked against the logged-in user. */
    public function url(): string
    {
        return route('announcement-photos.show', $this, false);
    }

    /**
     * @return BelongsTo<Announcement, $this>
     */
    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }
}
