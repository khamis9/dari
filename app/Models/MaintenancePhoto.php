<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A photo of a maintenance request: sent with it, or taken before or after the work. The file is on
 * the private disk and only served to those who may see the request.
 *
 * @property int $id
 * @property int $maintenance_request_id
 * @property string $kind request, before or after
 * @property string $path
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['maintenance_request_id', 'kind', 'path', 'position'])]
class MaintenancePhoto extends Model
{
    /** Photos of the work, taken by the admin or the concierge. */
    public const WORK_KINDS = ['before', 'after'];

    /** Private: never reachable under /storage. */
    public const DISK = 'local';

    public const FOLDER = 'maintenance';

    /** Relative URL, checked against the logged-in user. */
    public function url(): string
    {
        return route('maintenance-photos.show', $this, false);
    }

    /**
     * @return BelongsTo<MaintenanceRequest, $this>
     */
    public function maintenanceRequest(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class);
    }
}
