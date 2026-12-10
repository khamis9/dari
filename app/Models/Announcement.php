<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * For the owners of one building (building_id), or personal: for one owner (owner_id).
 *
 * @property int $id
 * @property int|null $building_id
 * @property int|null $owner_id
 * @property string $title
 * @property string $body
 * @property Carbon $announcement_date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['building_id', 'owner_id', 'title', 'body', 'announcement_date'])]
class Announcement extends Model
{
    /** Photos per announcement, gallery, before and after together. */
    public const MAX_PHOTOS = 6;

    /**
     * Deleting an announcement deletes its photos, the files once the deletion is committed.
     */
    protected static function booted(): void
    {
        static::deleting(function (Announcement $announcement): void {
            $paths = $announcement->photos()->pluck('path')->all();
            $announcement->photos()->delete();

            DB::afterCommit(fn () => Storage::disk(AnnouncementPhoto::DISK)->delete($paths));
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'announcement_date' => 'date',
        ];
    }

    /**
     * What an owner may read: announcements of the buildings where they own an apartment, and
     * their own personal ones.
     *
     * @param  Builder<Announcement>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $owner): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('owner_id', $owner->id)
            ->orWhereIn('building_id', $owner->apartments()->select('building_id')));
    }

    public function isPersonal(): bool
    {
        return $this->owner_id !== null;
    }

    /**
     * Announced in the last 7 days (the manager's days, Beirut time): gets the gold "New" chip.
     */
    public function isNew(): bool
    {
        return $this->announcement_date->toDateString() >= now('Asia/Beirut')->subDays(7)->toDateString();
    }

    /** The photo a phone notification shows: the first of the gallery, else of before, else of after. */
    public function firstPhoto(): ?AnnouncementPhoto
    {
        $photos = $this->photos()->get();

        foreach (AnnouncementPhoto::KINDS as $kind) {
            if ($photo = $photos->firstWhere('kind', $kind)) {
                return $photo;
            }
        }

        return null;
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<AnnouncementPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(AnnouncementPhoto::class)->orderBy('position')->orderBy('id');
    }
}
