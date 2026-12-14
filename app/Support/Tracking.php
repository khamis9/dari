<?php

namespace App\Support;

use App\Enums\TrackingArea;
use App\Models\Contract;
use App\Models\Lease;
use App\Models\PettyCashEntry;
use App\Models\Property;
use App\Models\ServiceItem;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The company's tracking lists: what is in each, and how much of it needs attention now. */
final class Tracking
{
    /**
     * How many things need attention in each area: overdue or due soon; for petty cash, spendings to approve.
     *
     * @return array<string, int>
     */
    public static function dueCounts(): array
    {
        $items = ServiceItem::query()->due()
            ->join('services', 'services.id', '=', 'service_items.service_id')
            ->whereIn('services.subtype', array_map(fn (TrackingArea $a) => $a->subtype()->value, TrackingArea::cases()))
            ->groupBy('services.subtype')
            ->toBase()
            ->selectRaw('services.subtype as subtype, count(*) as total')
            ->pluck('total', 'subtype');

        $counts = [];
        foreach (TrackingArea::cases() as $area) {
            $counts[$area->value] = (int) ($items[$area->subtype()->value] ?? 0);
        }

        $counts[TrackingArea::Dates->value] += Contract::query()->due()->count() + Lease::query()->renewalDue()->count();
        $counts['petty_cash'] = PettyCashEntry::query()->pending()->count();

        return $counts;
    }

    /**
     * The items of an area's service: the open ones by due date, or those done, the latest first.
     *
     * @return Collection<int, ServiceItem>
     */
    public static function items(TrackingArea $area, bool $done): Collection
    {
        return ServiceItem::query()
            ->whereHas('service', fn (Builder $service) => $service->where('subtype', $area->subtype()->value)
                ->when(! $done, fn (Builder $active) => $active->active()))
            ->with('service.property.building:id,name', 'service.property.owner:id,name', 'service.client:id,name', 'attachments')
            ->when($done,
                fn (Builder $q) => $q->whereNotNull('done_on')->orderByDesc('done_on')->orderByDesc('id'),
                fn (Builder $q) => $q->whereNull('done_on')->orderByRaw('case when due_on is null then 1 else 0 end')->orderBy('due_on')->orderBy('id'))
            ->get()
            ->toBase();
    }

    /**
     * Client contracts, leases and pest control visits, by their date. A property's name is drawn from the model
     * (x-place), so that Arabic keeps its parts in order; title and place are for searching and sorting.
     *
     * @return Collection<int, array{key: string, kind: string, kind_label: string, title: string, place: string, property: ?Property, date: ?CarbonInterface, overdue: bool, due: bool, documents: int, url: string}>
     */
    public static function dates(): Collection
    {
        $contracts = Contract::query()->whereNotNull('renews_on')->where('type', 'yearly')
            ->with('client:id,name')->withCount('attachments')->get()->toBase()
            ->map(fn (Contract $c): array => [
                'key' => 'contract-'.$c->id,
                'kind' => 'contract',
                'kind_label' => __('Client contract'),
                'title' => $c->client->name,
                'place' => '',
                'property' => null,
                'date' => $c->renews_on,
                'overdue' => $c->isOverdue(),
                'due' => $c->isDue(),
                'documents' => (int) $c->attachments_count,
                'url' => route('admin.clients.show', $c->client_id),
            ]);

        $leases = Lease::query()->notRenewed()
            ->with('tenant:id,name', 'property.building:id,name', 'nextLease:id,previous_lease_id')->withCount('attachments')->get()->toBase()
            ->map(fn (Lease $l): array => [
                'key' => 'lease-'.$l->id,
                'kind' => 'lease',
                'kind_label' => __('Lease'),
                'title' => $l->tenant->name,
                'place' => $l->property->fullLabel(),
                'property' => $l->property,
                'date' => $l->renews_on,
                'overdue' => $l->daysToRenewal() < 0,
                'due' => $l->renewalIsDue(),
                'documents' => (int) $l->attachments_count,
                'url' => route('admin.leases.show', $l),
            ]);

        $visits = self::items(TrackingArea::Dates, done: false)
            ->map(fn (ServiceItem $i): array => [
                'key' => 'visit-'.$i->id,
                'kind' => 'pest_control',
                'kind_label' => __('Pest control'),
                'title' => $i->service->placeLabel(),
                'place' => $i->service->frequency->label(),
                'property' => $i->service->property,
                'date' => $i->due_on,
                'overdue' => $i->isOverdue(),
                'due' => $i->isDue(),
                'documents' => $i->attachments->count(),
                'url' => route('admin.services.show', $i->service_id),
            ]);

        return $contracts->concat($leases)->concat($visits)
            ->sortBy(fn (array $row): string => $row['date']?->toDateString() ?? '9999')
            ->values();
    }
}
