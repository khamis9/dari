<?php

namespace App\Models;

use App\Notifications\Admin\PaymentRecorded;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * A cash payment, with its receipt voucher (سند قبض) number "year/sequence".
 *
 * @property int $id
 * @property int $property_id
 * @property int|null $receipt_year The year the receipt was issued (Beirut time).
 * @property int|null $receipt_number Sequence within the year: restarts each year, never reused.
 * @property int $amount_cents USD, integer cents.
 * @property Carbon $payment_date
 * @property string $method Cash only.
 * @property int|null $collected_by_id The admin who recorded (collected) it. Shown in the app, never on the PDF.
 * @property string|null $received_from Who paid: the client's name when it was recorded.
 * @property string|null $description What it is for; the receipt says "Payment on account" when empty.
 * @property Carbon|null $period_from
 * @property Carbon|null $period_to
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['property_id', 'amount_cents', 'payment_date', 'method', 'description', 'period_from', 'period_to', 'notes'])]
class Payment extends Model
{
    public const RECEIPT_TIMEZONE = 'Asia/Beirut';

    /**
     * Every payment gets its receipt number when it is recorded, whoever records it and however.
     * The collector is the admin logged in at that moment; the payer is the property's client.
     */
    protected static function booted(): void
    {
        static::deleted(fn (Payment $payment) => PaymentRecorded::forgetFor($payment));

        static::creating(function (Payment $payment): void {
            if ($payment->receipt_number === null) {
                $payment->receipt_year = (int) now(self::RECEIPT_TIMEZONE)->year;
                $payment->receipt_number = self::nextReceiptNumber($payment->receipt_year);
            }

            $user = Auth::user();
            if ($payment->collected_by_id === null && $user instanceof User && $user->isAdmin()) {
                $payment->collected_by_id = $user->id;
            }

            $payment->received_from ??= $payment->property?->owner?->name;
        });
    }

    /**
     * Take the next number of $year. The counter row is locked while it moves, so two payments recorded at
     * the same moment never get the same number; numbers of deleted payments are never given out again.
     */
    public static function nextReceiptNumber(int $year): int
    {
        return DB::transaction(function () use ($year): int {
            $now = now();
            DB::table('receipt_sequences')->insertOrIgnore(['year' => $year, 'last_number' => 0, 'created_at' => $now, 'updated_at' => $now]);

            $last = (int) DB::table('receipt_sequences')->where('year', $year)->lockForUpdate()->value('last_number');
            DB::table('receipt_sequences')->where('year', $year)->update(['last_number' => $last + 1, 'updated_at' => $now]);

            return $last + 1;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'payment_date' => 'date',
            'period_from' => 'date',
            'period_to' => 'date',
            'receipt_year' => 'integer',
            'receipt_number' => 'integer',
        ];
    }

    /** "2026/3". */
    public function receiptNumber(): string
    {
        return $this->receipt_year.'/'.$this->receipt_number;
    }

    /** For file names: "receipt-2026-3.pdf". */
    public function receiptFileName(): string
    {
        return 'receipt-'.$this->receipt_year.'-'.$this->receipt_number.'.pdf';
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function collectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by_id');
    }
}
