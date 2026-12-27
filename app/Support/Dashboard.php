<?php

namespace App\Support;

use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceStatus;
use App\Enums\OptionList;
use App\Enums\PettyCashStatus;
use App\Enums\Region;
use App\Enums\Role;
use App\Models\Charge;
use App\Models\Contract;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Option;
use App\Models\Payment;
use App\Models\PettyCashEntry;
use App\Models\Property;
use App\Models\RentInstallment;
use App\Models\RentPayment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The admin Dashboard's figures, all of them for one region and/or one client. Money is integer cents; months and
 * years are Beirut's.
 *
 * What the filters take in:
 * - region: the properties in it (a unit is where its building is), and everything recorded on them;
 * - client: the properties they own, and everything recorded on them. A building has no owner, so work on its
 *   common areas is left out;
 * - a client's contract, and services for them without a property, have no region: they count in every region
 *   where that client owns a property;
 * - petty cash is tied to neither: the filters do not change it.
 */
final class Dashboard
{
    public readonly CarbonImmutable $today;

    public function __construct(
        public readonly Option|Region|null $region = null,
        public readonly ?User $client = null,
    ) {
        $this->today = CarbonImmutable::instance(Contract::today());
    }

    public function isFiltered(): bool
    {
        return $this->region !== null || $this->client !== null;
    }

    /**
     * Client accounts: what properties owe and hold in credit, and what was charged to and paid by them.
     *
     * @return array{outstanding: int, credit: int, owing: int, total: int, collected_month: int, collected_year: int, charged_month: int, charged_year: int, clients: int, buildings: int, units: int, standalone: int, top: Collection<int, Property>}
     */
    public function accounts(): array
    {
        $properties = $this->places()->chargeable()
            ->with('building:id,name', 'owner:id,name')
            ->withSum('charges', 'amount_cents')
            ->withSum('payments', 'amount_cents')
            ->get();

        $owing = $properties->filter(fn (Property $p): bool => $p->balanceCents() > 0);
        $units = $properties->filter(fn (Property $p): bool => $p->isUnit());

        [$month, $year] = [$this->monthRange(), $this->yearRange()];

        return [
            // A credit does not reduce what others owe.
            'outstanding' => (int) $owing->sum(fn (Property $p): int => $p->balanceCents()),
            'credit' => (int) -$properties->sum(fn (Property $p): int => min(0, $p->balanceCents())),
            'owing' => $owing->count(),
            'total' => $properties->count(),
            'collected_month' => $this->collected($month),
            'collected_year' => $this->collected($year),
            'charged_month' => $this->charged($month),
            'charged_year' => $this->charged($year),
            // Everyone with a client account; with a filter, those who own a property in it.
            'clients' => $this->isFiltered()
                ? $properties->pluck('owner_id')->filter()->unique()->count()
                : User::query()->where('role', Role::Client->value)->count(),
            // For a client: the buildings they have a unit in.
            'buildings' => $this->client !== null
                ? $units->pluck('building_id')->unique()->count()
                : $this->places()->buildings()->count(),
            'units' => $units->count(),
            'standalone' => $properties->count() - $units->count(),
            'top' => $owing->sortByDesc(fn (Property $p): int => $p->balanceCents())->take(5)->values(),
        ];
    }

    /**
     * Rent: this month's installments, what is past due, what was collected, and the leases with rent to collect
     * (past due, or due before the month ends), the longest waiting first.
     *
     * @return array{active: int, upcoming: int, due_month: int, due_month_paid: int, due_month_left: int, overdue: int, overdue_count: int, collected_month: int, collected_year: int, to_collect: Collection<int, Lease>}
     */
    public function rentals(): array
    {
        [$from, $before] = $this->monthRange();
        $today = $this->today->toDateString();

        $thisMonth = $this->installments()
            ->where('due_on', '>=', $from)->where('due_on', '<', $before)
            ->withSum('payments', 'amount_cents')
            ->get();
        $due = (int) $thisMonth->sum('amount_cents');
        $left = (int) $thisMonth->sum(fn (RentInstallment $i): int => $i->remainingCents());

        $overdue = $this->installments()->overdue()->withSum('payments', 'amount_cents')->get();

        $toCollect = Lease::query()
            ->whereIn('property_id', $this->placeIds())
            ->whereHas('installments', fn (Builder $q) => $q->unpaid()->where('due_on', '<', $before))
            ->with(['tenant:id,name,phone,locale', 'property.building:id,name', 'installments' => fn ($q) => $q->withSum('payments', 'amount_cents')])
            ->get()
            ->sortBy(fn (Lease $lease): string => (string) $lease->nextDueInstallment()?->due_on->toDateString())
            ->values();

        return [
            'active' => Lease::query()->whereIn('property_id', $this->placeIds())->running()->count(),
            'upcoming' => Lease::query()->whereIn('property_id', $this->placeIds())->upcoming()->count(),
            'due_month' => $due,
            'due_month_paid' => $due - $left,
            'due_month_left' => $left,
            'overdue' => (int) $overdue->sum(fn (RentInstallment $i): int => $i->remainingCents()),
            'overdue_count' => $overdue->count(),
            'collected_month' => $this->rentCollected($this->monthRange()),
            'collected_year' => $this->rentCollected($this->yearRange()),
            'to_collect' => $toCollect,
        ];
    }

    /**
     * Renewals coming (and those past their date): leases within 60 days, yearly client contracts within 30.
     *
     * @return array{leases: Collection<int, Lease>, contracts: Collection<int, Contract>}
     */
    public function renewals(): array
    {
        return [
            'leases' => Lease::query()->renewalDue()
                ->whereIn('property_id', $this->placeIds())
                ->with('tenant:id,name,phone,locale', 'property.building:id,name', 'nextLease:id,previous_lease_id')
                ->orderBy('renews_on')->orderBy('id')
                ->get()->toBase(),
            'contracts' => Contract::query()->due()
                ->tap(fn (Builder $q) => $this->forClients($q, 'client_id'))
                ->with('client:id,name')
                ->orderBy('renews_on')->orderBy('id')
                ->get()->toBase(),
        ];
    }

    /**
     * Maintenance requests still to be done, completed ones waiting to be closed, and costs not charged yet.
     *
     * @return array{open: int, urgent: int, by_status: array<string, int>, completed: int, uncharged: int, uncharged_count: int, list: Collection<int, MaintenanceRequest>}
     */
    public function maintenance(): array
    {
        $requests = fn (): Builder => MaintenanceRequest::query()->whereIn('property_id', $this->placeIds());

        $counts = $requests()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $byStatus = [];
        foreach (MaintenanceStatus::open() as $status) {
            $byStatus[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        $uncharged = $requests()->whereNotNull('cost_cents')->where('cost_cents', '>', 0)->whereNull('expense_id');

        return [
            'open' => array_sum($byStatus),
            'urgent' => $requests()->open()->where('priority', MaintenancePriority::Urgent->value)->count(),
            'by_status' => $byStatus,
            'completed' => (int) ($counts[MaintenanceStatus::Completed->value] ?? 0),
            'uncharged' => (int) $uncharged->clone()->sum('cost_cents'),
            'uncharged_count' => $uncharged->count(),
            // The most urgent first, then the longest waiting.
            'list' => $requests()->open()
                ->with('property.building:id,name')
                ->orderByRaw('case priority when ? then 0 when ? then 1 else 2 end', [MaintenancePriority::Urgent->value, MaintenancePriority::Normal->value])
                ->orderBy('created_at')->orderBy('id')
                ->limit(5)
                ->get()->toBase(),
        ];
    }

    /**
     * Services of each type: how many are going on and due, and what was done this year and what it cost. Also
     * everything done with an amount that was never charged.
     *
     * @return array{types: array<string, array{type: Option, active: int, due: int, done: int, cents: int}>, active: int, due: int, done: int, cents: int, uncharged: int, uncharged_count: int}
     */
    public function services(): array
    {
        $services = fn (): Builder => Service::query()->where(fn (Builder $q) => $q
            ->whereIn('property_id', $this->placeIds())
            ->orWhere(fn (Builder $for) => $this->forClients($for->whereNull('property_id'), 'client_id')));
        $items = fn (): Builder => ServiceItem::query()->whereIn('service_id', $services()->select('id'));

        $all = $services()->get(['id', 'type', 'status']);
        $typeOf = $all->mapWithKeys(fn (Service $s): array => [$s->id => $s->type->value]);
        $due = $items()->due()->get(['service_id']);
        [$from, $before] = $this->yearRange();
        $done = $items()->where('done_on', '>=', $from)->where('done_on', '<', $before)->get(['service_id', 'amount_cents']);

        $types = [];
        foreach (Options::filterable(OptionList::ServiceType) as $type) {
            $ofType = fn (ServiceItem $item): bool => $type->equals($typeOf[$item->service_id]);
            $doneOfType = $done->filter($ofType);

            $types[$type->value] = [
                'type' => $type,
                'active' => $all->filter(fn (Service $s): bool => $s->type->equals($type) && $s->status->isActive())->count(),
                'due' => $due->filter($ofType)->count(),
                'done' => $doneOfType->count(),
                'cents' => (int) $doneOfType->sum('amount_cents'),
            ];
        }

        $uncharged = $items()->whereNotNull('done_on')->where('amount_cents', '>', 0)->whereNull('expense_id');

        return [
            'types' => $types,
            'active' => array_sum(array_column($types, 'active')),
            'due' => array_sum(array_column($types, 'due')),
            'done' => array_sum(array_column($types, 'done')),
            'cents' => array_sum(array_column($types, 'cents')),
            'uncharged' => (int) $uncharged->clone()->sum('amount_cents'),
            'uncharged_count' => $uncharged->count(),
        ];
    }

    /**
     * Petty cash, the whole company: the filters do not apply.
     *
     * @return array{in_hand: int, owed: int, pending: int, pending_count: int, given_month: int, spent_month: int, spent_year: int, holders: Collection<int, array{holder: User, balance: int, pending: int, pending_count: int}>}
     */
    public function pettyCash(): array
    {
        $holders = PettyCashEntry::holders();

        $sum = fn (string $kind, array $range): int => (int) PettyCashEntry::query()
            ->where('kind', $kind)
            ->where('status', PettyCashStatus::Approved->value)
            ->where('entry_date', '>=', $range[0])->where('entry_date', '<', $range[1])
            ->sum('amount_cents');

        return [
            // What admins hold, and what the company owes those who spent more than they were given.
            'in_hand' => (int) $holders->sum(fn (array $row): int => max(0, $row['balance'])),
            'owed' => (int) -$holders->sum(fn (array $row): int => min(0, $row['balance'])),
            'pending' => (int) $holders->sum('pending'),
            'pending_count' => (int) $holders->sum('pending_count'),
            'given_month' => $sum(PettyCashEntry::GIVEN, $this->monthRange()),
            'spent_month' => $sum(PettyCashEntry::SPENT, $this->monthRange()),
            'spent_year' => $sum(PettyCashEntry::SPENT, $this->yearRange()),
            'holders' => $holders,
        ];
    }

    /** Units, standalone properties and buildings the filters take in. */
    private function places(): Builder
    {
        return Property::query()
            ->when($this->client, fn (Builder $q) => $q->where('owner_id', $this->client->id))
            ->when($this->region, fn (Builder $q) => $this->inRegion($q));
    }

    private function placeIds(): Builder
    {
        return $this->places()->select('id');
    }

    /** A building or standalone property by its own region, a unit by its building's. */
    private function inRegion(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $top) => $top->whereNull('building_id')->where('region', $this->region->value))
            ->orWhereIn('building_id', Property::query()->buildings()->where('region', $this->region->value)->select('id')));
    }

    /** Records that belong to a client rather than a property. */
    private function forClients(Builder $query, string $column): void
    {
        if ($this->client !== null) {
            $query->where($column, $this->client->id);
        }

        if ($this->region !== null) {
            $query->whereIn($column, Property::query()->whereNotNull('owner_id')
                ->tap(fn (Builder $q) => $this->inRegion($q))
                ->select('owner_id'));
        }
    }

    private function installments(): Builder
    {
        return RentInstallment::query()->whereHas('lease', fn (Builder $lease) => $lease->whereIn('property_id', $this->placeIds()));
    }

    /**
     * Whole dates, half-open, so it works the same on SQLite and MySQL.
     *
     * @return array{0: string, 1: string}
     */
    private function monthRange(): array
    {
        $start = $this->today->startOfMonth();

        return [$start->toDateString(), $start->addMonth()->toDateString()];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function yearRange(): array
    {
        $start = $this->today->startOfYear();

        return [$start->toDateString(), $start->addYear()->toDateString()];
    }

    /** @param  array{0: string, 1: string}  $range */
    private function collected(array $range): int
    {
        return (int) Payment::query()->whereIn('property_id', $this->placeIds())
            ->where('payment_date', '>=', $range[0])->where('payment_date', '<', $range[1])
            ->sum('amount_cents');
    }

    /** @param  array{0: string, 1: string}  $range */
    private function charged(array $range): int
    {
        return (int) Charge::query()->whereIn('property_id', $this->placeIds())
            ->whereHas('expense', fn (Builder $q) => $q->where('expense_date', '>=', $range[0])->where('expense_date', '<', $range[1]))
            ->sum('amount_cents');
    }

    /** @param  array{0: string, 1: string}  $range */
    private function rentCollected(array $range): int
    {
        return (int) RentPayment::query()
            ->whereHas('lease', fn (Builder $lease) => $lease->whereIn('property_id', $this->placeIds()))
            ->where('payment_date', '>=', $range[0])->where('payment_date', '<', $range[1])
            ->sum('amount_cents');
    }
}
