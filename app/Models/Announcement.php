<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $building_id
 * @property string $title
 * @property string $body
 * @property Carbon $announcement_date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['building_id', 'title', 'body', 'announcement_date'])]
class Announcement extends Model
{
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
     * Announced in the last 7 days (the manager's days, Beirut time): gets the yellow "New" chip.
     */
    public function isNew(): bool
    {
        return $this->announcement_date->toDateString() >= now('Asia/Beirut')->subDays(7)->toDateString();
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }
}
