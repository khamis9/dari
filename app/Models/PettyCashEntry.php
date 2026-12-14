<?php

namespace App\Models;

use App\Enums\PettyCashStatus;
use App\Models\Concerns\HasAttachments;
use App\Notifications\Admin\PettyCashAwaitingApproval;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Petty cash: cash given to an admin (the holder), or something the holder paid for with it. A spending has
 * its receipt attached and only counts in the balance once an admin approves it. A holder's balance is the
 * cash given minus the approved spendings; below zero, the company owes them.
 *
 * @property int $id
 * @property int $holder_id
 * @property string $kind given or spent
 * @property int $amount_cents USD, integer cents.
 * @property Carbon $entry_date
 * @property string|null $description
 * @property PettyCashStatus $status
 * @property int|null $recorded_by_id
 * @property int|null $decided_by_id
 * @property Carbon|null $decided_at
 * @property string|null $rejection_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['holder_id', 'kind', 'amount_cents', 'entry_date', 'description', 'recorded_by_id'])]
class PettyCashEntry extends Model
{
    use HasAttachments;

    public const GIVEN = 'given';

    public const SPENT = 'spent';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending'];

    protected static function booted(): void
    {
        // Cash given needs no approval.
        static::creating(function (PettyCashEntry $entry): void {
            if (! $entry->isSpending()) {
                $entry->status = PettyCashStatus::Approved;
            }
        });

        static::deleting(fn (PettyCashEntry $entry) => PettyCashAwaitingApproval::forgetFor($entry));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'entry_date' => 'date',
            'status' => PettyCashStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    public function isSpending(): bool
    {
        return $this->kind === self::SPENT;
    }

    public function isPending(): bool
    {
        return $this->isSpending() && $this->status === PettyCashStatus::Pending;
    }

    /** What it adds to (cash given) or takes from (an approved spending) the holder's balance, in cents. */
    public function balanceCents(): int
    {
        return match (true) {
            ! $this->isSpending() => $this->amount_cents,
            $this->status === PettyCashStatus::Approved => -$this->amount_cents,
            default => 0,
        };
    }

    /** What an admin approves: it changes with the amount, the date, the text and the receipts. */
    public function version(): string
    {
        return md5(json_encode([$this->amount_cents, $this->entry_date->toDateString(), $this->description, $this->attachments()->pluck('id')->all()], JSON_THROW_ON_ERROR));
    }

    /**
     * Approve it, or with a reason reject it. False when someone already decided, or when the holder changed it
     * since the admin opened it ($version): they look again.
     */
    public function decide(User $admin, string $version, ?string $rejectionReason = null): bool
    {
        $decided = DB::transaction(function () use ($admin, $version, $rejectionReason): bool {
            $entry = static::query()->lockForUpdate()->find($this->id);

            if ($entry === null || ! $entry->isPending() || $entry->version() !== $version) {
                return false;
            }

            $entry->forceFill([
                'status' => $rejectionReason === null ? PettyCashStatus::Approved : PettyCashStatus::Rejected,
                'decided_by_id' => $admin->id,
                'decided_at' => now(),
                'rejection_reason' => $rejectionReason,
            ])->save();

            PettyCashAwaitingApproval::forgetFor($entry);

            return true;
        });

        $this->refresh();

        return $decided;
    }

    /** Changed by its holder, it waits for approval again. */
    public function resetDecision(): void
    {
        $this->forceFill(['status' => PettyCashStatus::Pending, 'decided_by_id' => null, 'decided_at' => null, 'rejection_reason' => null]);
    }

    /**
     * Every admin who holds or held petty cash, with their balance and what awaits approval.
     *
     * @return Collection<int, array{holder: User, balance: int, pending: int, pending_count: int}>
     */
    public static function holders(): Collection
    {
        $rows = static::query()->toBase()
            ->selectRaw('holder_id,
                sum(case when kind = ? then amount_cents else 0 end) as given,
                sum(case when kind = ? and status = ? then amount_cents else 0 end) as spent,
                sum(case when kind = ? and status = ? then amount_cents else 0 end) as pending,
                sum(case when kind = ? and status = ? then 1 else 0 end) as pending_count',
                [self::GIVEN, self::SPENT, PettyCashStatus::Approved->value, self::SPENT, PettyCashStatus::Pending->value, self::SPENT, PettyCashStatus::Pending->value])
            ->groupBy('holder_id')
            ->get()
            ->keyBy('holder_id');

        return User::query()->whereIn('id', $rows->keys())->orderBy('name')->get()
            ->map(fn (User $user): array => [
                'holder' => $user,
                'balance' => (int) $rows[$user->id]->given - (int) $rows[$user->id]->spent,
                'pending' => (int) $rows[$user->id]->pending,
                'pending_count' => (int) $rows[$user->id]->pending_count,
            ])->values();
    }

    /**
     * @param  Builder<PettyCashEntry>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where('kind', self::SPENT)->where('status', PettyCashStatus::Pending->value);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }
}
