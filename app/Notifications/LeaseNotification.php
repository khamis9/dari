<?php

namespace App\Notifications;

use App\Models\Lease;
use App\Notifications\Admin\LeaseRenewalDue;
use App\Notifications\Admin\PaymentRecorded;
use App\Notifications\Admin\RentWentOverdue;
use App\Support\Locales;
use Illuminate\Support\Carbon;

/**
 * A notification to a tenant about one of their leases: it opens the lease, names the property and shows
 * its building under the text. Deleting the lease deletes these notifications (forgetFor).
 */
abstract class LeaseNotification extends AppNotification
{
    /**
     * @param  array{name: string, kind: string}  $property  what propertyLabel() needs
     */
    public function __construct(public int $leaseId, public array $property, public ?string $buildingName) {}

    /**
     * The lease's id, property and building, for a subclass's constructor.
     *
     * @return array{0: int, 1: array{name: string, kind: string}, 2: ?string}
     */
    protected static function about(Lease $lease): array
    {
        $lease->loadMissing('property.building');

        return [$lease->id, self::propertyParams($lease->property), $lease->property->building?->name];
    }

    /** The saved notifications about a lease that is deleted: they would open a page that no longer exists. */
    public static function forgetFor(Lease $lease): void
    {
        // The admins' ones about it too.
        foreach ([RentDueSoon::class, RentOverdue::class, LeaseRenewal::class, RentWentOverdue::class, LeaseRenewalDue::class, PaymentRecorded::class] as $class) {
            $class::forgetAbout('lease_id', $lease->id);
        }
    }

    protected function building(): ?string
    {
        return $this->buildingName;
    }

    protected function subject(): array
    {
        return ['lease_id' => $this->leaseId];
    }

    public function url(): string
    {
        return route('tenant.leases.show', $this->leaseId, false);
    }

    /** "5 January 2027", in the current language (Lebanese month names in Arabic). */
    protected static function date(string $date): string
    {
        return Carbon::parse($date)->settings(['locale' => Locales::dateLocale(app()->getLocale())])->translatedFormat('j F Y');
    }
}
