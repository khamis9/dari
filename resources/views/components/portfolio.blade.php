{{--
    The buildings an owners' union responsible looks after (App\Support\Portfolio): who they are, how many buildings and
    units, and a card per building. Their own home and, the same with $admin, the admin's page about them. A building's
    amount due shows only where its accounts are open to them. $admin: cards open the admin's building page and say
    whether its accounts are open.
--}}
@props(['portfolio', 'admin' => false])
@php
    use App\Models\User;
    use App\Support\Money;

    $person = $portfolio->person;
@endphp

<div {{ $attributes->class('flex flex-col gap-4') }} data-test="portfolio">
    <section class="flex flex-col gap-4 rounded-[22px] bg-surface p-5 shadow-hairline sm:flex-row sm:items-center sm:justify-between" aria-label="{{ __('Details') }}">
        <div class="flex min-w-0 items-center gap-3">
            <span class="flex size-[52px] shrink-0 items-center justify-center rounded-full bg-gold-tint text-[19px] font-bold text-gold-text" aria-hidden="true">{{ $person->initial() }}</span>
            <div class="min-w-0">
                <p class="text-[16px] font-bold wrap-anywhere"><bdi>{{ $person->name }}</bdi></p>
                <p class="mt-0.5 text-[13px] leading-snug text-muted">{{ __('Building responsible, owners\' union') }}</p>
                <p class="mt-0.5 text-[13px] text-muted"><bdi dir="ltr">{{ User::displayPhone($person->phone) }}</bdi></p>
            </div>
        </div>
        <dl class="grid grid-cols-2 gap-2.5 sm:w-[260px] sm:shrink-0">
            @foreach ([[__('Buildings (count)'), $portfolio->buildings->count(), 'portfolio-buildings'], [__('Units (count)'), $portfolio->unitsCount(), 'portfolio-units']] as [$label, $count, $test])
                <div class="rounded-2xl bg-segment/60 p-3">
                    <dt class="text-[12px] font-medium text-muted">{{ $label }}</dt>
                    <dd class="mt-1 font-latin text-[20px] font-extrabold" data-test="{{ $test }}">{{ $count }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    @if ($portfolio->buildings->isEmpty())
        <x-empty-state icon="buildings">{{ __('No buildings at the moment.') }}</x-empty-state>
    @else
        <div @class(['grid grid-cols-2 gap-3 lg:gap-4', 'lg:grid-cols-3 xl:grid-cols-4' => ! $admin, 'xl:grid-cols-3' => $admin])>
            @foreach ($portfolio->buildings as $building)
                @php($due = $portfolio->dueFor($building))
                <a href="{{ $admin ? route('admin.buildings.show', $building) : route('contact.buildings.show', $building) }}" wire:navigate wire:key="portfolio-{{ $building->id }}" data-test="portfolio-building"
                   class="pressable flex min-w-0 flex-col overflow-hidden rounded-[18px] bg-surface shadow-card">
                    <x-property-photo :property="$building" class="aspect-square w-full lg:aspect-auto lg:h-[150px]" />
                    <div class="flex flex-1 flex-col px-3 pt-3 pb-3.5 lg:px-4">
                        <p class="line-clamp-2 text-[15px] leading-[1.25] font-bold wrap-anywhere rtl:leading-[1.4]" dir="auto">{{ $building->name }}</p>
                        <p class="mt-0.5 mb-2 text-[12.5px] text-muted">{{ collect([$building->region?->label(), trans_choice(':count unit|:count units', $building->units_count)])->filter()->implode(' · ') }}</p>
                        @if ($due !== null)
                            <p @class(['mt-auto flex items-center gap-1 text-[13.5px] font-bold', 'text-owes' => $due > 0, 'text-ok' => $due === 0]) data-test="portfolio-due">
                                <x-icon :name="$due > 0 ? 'clock' : 'check'" :size="13" :stroke="2.4" />
                                @if ($due > 0){{ __('Due') }} <bdi dir="ltr" class="font-latin">{{ Money::format($due) }}</bdi>@else{{ __('All settled') }}@endif
                            </p>
                        @endif
                        @if ($admin)
                            <p @class(['mt-1 text-[12.5px] text-muted', 'mt-auto' => $due === null]) data-test="portfolio-access">{{ $building->union_sees_accounts ? __('Accounts: visible') : __('Accounts: hidden') }}</p>
                        @endif
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
