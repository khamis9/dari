{{--
    The services of one property or client, on its page: each with its next date, then "Add service".
    $services: with openItem (and, on a client's page, the property they are for). $create: the new service's address.
--}}
<section class="flex flex-col gap-2 rounded-[22px] bg-surface p-5 shadow-hairline" aria-labelledby="services-panel" data-test="services-panel">
    <div class="flex items-center justify-between gap-3">
        <h2 id="services-panel" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Services') }}</h2>
        <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="$create" data-test="add-service">{{ __('Add service') }}</x-button>
    </div>

    @if ($services->isEmpty())
        <p class="text-[13.5px] text-muted">{{ __('No services yet.') }}</p>
    @else
        <ul class="divide-y divide-line">
            @foreach ($services as $service)
                <li wire:key="panel-service-{{ $service->id }}">
                    <a href="{{ route('admin.services.show', $service) }}" wire:navigate class="pressable flex min-h-14 items-center gap-3 py-2.5" data-test="panel-service">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gold-tint text-gold-text" aria-hidden="true"><x-icon :name="$service->type->icon()" :size="18" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="line-clamp-2 text-[14.5px] font-semibold wrap-anywhere"><bdi>{{ $service->displayTitle() }}</bdi></span>
                            <span class="mt-0.5 line-clamp-2 text-[12.5px] text-muted wrap-anywhere">
                                @if (! empty($places) && $service->property_id !== null)<x-service-place :service="$service" /> · @endif{{ $service->frequency->label() }}
                            </span>
                        </span>
                        <span class="shrink-0 text-end text-[13px]">
                            @if ($service->status->isActive() && $service->openItem?->due_on)
                                <x-due-date :date="$service->openItem->due_on" :overdue="$service->openItem->isOverdue()" :due="$service->openItem->isDue()" />
                            @else
                                <x-service-chip :status="$service->status" />
                            @endif
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
