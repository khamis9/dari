<?php

namespace App\Support;

use App\Models\Charge;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * An account statement over a period, for one property or for all of a client's properties: the balance at
 * the start (everything charged minus everything paid before the period), every charge and payment in the
 * period in date order with the running balance, and the balance at the end.
 */
final class Statement
{
    /**
     * @param  Collection<int, Property>  $properties
     * @param  Collection<int, array{date: CarbonImmutable, title: string, title_ar: string, receipt: ?string, property: Property, charge: int, payment: int, balance: int}>  $rows
     */
    private function __construct(
        public readonly ?User $client,
        public readonly ?Property $property,
        public readonly Collection $properties,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly int $openingCents,
        public readonly Collection $rows,
    ) {}

    public static function forProperty(Property $property, CarbonImmutable $from, CarbonImmutable $to): self
    {
        $property->loadMissing('building', 'owner');

        return self::build($property->owner, $property, collect([$property]), $from, $to);
    }

    public static function forClient(User $client, CarbonImmutable $from, CarbonImmutable $to): self
    {
        $properties = $client->properties()->with('building')->orderBy('building_id')->orderBy('name')->get();

        return self::build($client, null, $properties, $from, $to);
    }

    /**
     * The default period: from 1 January of this year to today (Beirut), or to the latest charge or payment when
     * one is dated later. The balance counts those too, so the statement closes at the balance on the page.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function defaultPeriod(Property|User $subject): array
    {
        // A date without a time zone, like the dates of the charges and payments it is compared with.
        $today = CarbonImmutable::parse(CarbonImmutable::now('Asia/Beirut')->toDateString());

        $ids = $subject instanceof Property ? [$subject->id] : $subject->properties()->pluck('id')->all();
        $latest = max(
            (string) Expense::query()->whereHas('charges', fn (Builder $charges) => $charges->whereIn('property_id', $ids))->max('expense_date'),
            (string) Payment::query()->whereIn('property_id', $ids)->max('payment_date'),
        );

        return [$today->startOfYear(), $latest === '' ? $today : $today->max(CarbonImmutable::parse($latest)->startOfDay())];
    }

    /**
     * @param  Collection<int, Property>  $properties
     */
    private static function build(?User $client, ?Property $property, Collection $properties, CarbonImmutable $from, CarbonImmutable $to): self
    {
        $from = $from->startOfDay();
        $to = $to->startOfDay();
        $byId = $properties->keyBy('id');
        $ids = $byId->keys()->all();

        $charges = Charge::query()->whereIn('property_id', $ids)
            ->with('expense:id,title,expense_date,contract_id')
            ->get()
            ->map(fn (Charge $c): array => [
                'date' => CarbonImmutable::instance($c->expense->expense_date)->startOfDay(),
                'created' => $c->created_at,
                'title' => Locales::with('en', fn () => $c->expense->displayTitle()),
                'title_ar' => Locales::with('ar', fn () => $c->expense->displayTitle()),
                'receipt' => null,
                'property' => $byId[$c->property_id],
                'charge' => $c->amount_cents,
                'payment' => 0,
            ]);

        $payments = Payment::query()->whereIn('property_id', $ids)->get()
            ->map(fn (Payment $p): array => [
                'date' => CarbonImmutable::instance($p->payment_date)->startOfDay(),
                'created' => $p->created_at,
                'title' => $p->description ?? 'Cash payment',
                'title_ar' => $p->description ?? 'دفعة نقدية',
                'receipt' => $p->receiptNumber(),
                'property' => $byId[$p->property_id],
                'charge' => 0,
                'payment' => $p->amount_cents,
            ]);

        $all = $charges->concat($payments);

        // Collection::sum() is typed int|float; every amount here is integer cents.
        $opening = (int) $all->filter(fn (array $r): bool => $r['date']->lt($from))
            ->sum(fn (array $r): int => $r['charge'] - $r['payment']);

        $inPeriod = $all->filter(fn (array $r): bool => $r['date']->betweenIncluded($from, $to))
            ->sortBy([['date', 'asc'], ['created', 'asc']]);

        // Each line with the balance just after it.
        $balance = $opening;
        $rows = [];
        foreach ($inPeriod as $r) {
            $balance += $r['charge'] - $r['payment'];
            unset($r['created']);
            $rows[] = $r + ['balance' => $balance];
        }

        return new self($client, $property, $properties, $from, $to, $opening, collect($rows));
    }

    public function chargesCents(): int
    {
        return (int) $this->rows->sum('charge');
    }

    public function paymentsCents(): int
    {
        return (int) $this->rows->sum('payment');
    }

    public function closingCents(): int
    {
        return $this->openingCents + $this->chargesCents() - $this->paymentsCents();
    }

    /** More than one property: the statement shows which one each line is for. */
    public function showsProperty(): bool
    {
        return $this->property === null && $this->properties->count() > 1;
    }

    /** "statement-2026-01-01-2026-12-11.pdf". */
    public function fileName(): string
    {
        return 'statement-'.$this->from->toDateString().'-'.$this->to->toDateString().'.pdf';
    }
}
