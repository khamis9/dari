<?php

namespace App\Models;

use App\Notifications\Admin\PaymentRecorded;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * A cash rent payment against one installment, with its receipt voucher. Its number comes from the same
 * voucher book as every other payment (Payment::nextReceiptNumber): one sequence per year for the company.
 * Rent is not part of the property owner's balance; the owner sees it as rent collected.
 *
 * @property int $id
 * @property int $lease_id
 * @property int $rent_installment_id
 * @property int $receipt_year
 * @property int $receipt_number
 * @property int $amount_cents
 * @property Carbon $payment_date
 * @property string $method Cash only.
 * @property int|null $collected_by_id
 * @property string|null $received_from The tenant's name when it was recorded.
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['lease_id', 'rent_installment_id', 'amount_cents', 'payment_date', 'method', 'notes'])]
class RentPayment extends Model
{
    protected static function booted(): void
    {
        static::deleted(fn (RentPayment $payment) => PaymentRecorded::forgetFor($payment));

        static::creating(function (RentPayment $payment): void {
            if ($payment->receipt_number === null) {
                $payment->receipt_year = (int) now(Payment::RECEIPT_TIMEZONE)->year;
                $payment->receipt_number = Payment::nextReceiptNumber($payment->receipt_year);
            }

            $user = Auth::user();
            if ($payment->collected_by_id === null && $user instanceof User && $user->isAdmin()) {
                $payment->collected_by_id = $user->id;
            }

            $payment->received_from ??= $payment->lease?->tenant?->name;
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
     * @return BelongsTo<Lease, $this>
     */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /**
     * @return BelongsTo<RentInstallment, $this>
     */
    public function installment(): BelongsTo
    {
        return $this->belongsTo(RentInstallment::class, 'rent_installment_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function collectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by_id');
    }
}
