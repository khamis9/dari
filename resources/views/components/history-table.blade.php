{{--
    Desktop history of a property (admin and client property pages): charges and payments in one table,
    newest first, with the balance after each one. Search, a Charges / Payments filter, and sorting.
    $rows: the page's history rows (date, title, notes?, meta? (receipt number, collector), cents: + charge / − payment,
    href?, download? (href is a file: a plain link), after).
--}}
@props(['rows'])

<section x-data="{ kind: 'all', q: '', pdfLang: '{{ app()->getLocale() }}' }" aria-labelledby="history-heading"
         {{ $attributes->class('overflow-hidden rounded-[20px] bg-surface leading-[normal] shadow-hairline') }}>
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3.5">
        <h2 id="history-heading" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('History') }}</h2>
        @if ($rows->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2.5">
                @if ($rows->contains(fn (array $row): bool => isset($row['hrefs'])))<x-pdf-lang />@endif
                <x-search-input x-model="q" :placeholder="__('Search history')" class="w-[220px]" />
                <div role="group" aria-label="{{ __('Show') }}" class="flex gap-1 rounded-[10px] bg-segment p-[3px]">
                    @foreach (['all' => __('All'), 'charge' => __('Charges'), 'payment' => __('Payments')] as $key => $label)
                        <button type="button" x-on:click="kind = '{{ $key }}'" aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}" x-bind:aria-pressed="kind === '{{ $key }}'"
                                class="h-8 rounded-lg px-3 text-[13px] font-semibold whitespace-nowrap text-muted transition-colors hover:text-fg aria-pressed:bg-ink aria-pressed:font-bold aria-pressed:text-gold">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    @if ($rows->isEmpty())
        <x-empty-state icon="clock" class="rounded-none shadow-none">{{ __('Nothing here yet.') }}</x-empty-state>
    @else
        {{-- Tighter than other tables: from 1280px it shares the page with a 380px column, and five columns must fit. --}}
        <x-data-table query="q" kind="kind" :card="false" :label="__('History')" class="[&_td]:px-2.5 [&_th]:px-2.5 [&_tr>:first-child]:ps-5 [&_tr>:last-child]:pe-5">
            <x-slot:head>
                <x-th key="date">{{ __('Date') }}</x-th>
                <x-th key="title">{{ __('Description') }}</x-th>
                <x-th key="type">{{ __('Type') }}</x-th>
                <x-th key="amount" end>{{ __('Amount') }}</x-th>
                <x-th end>{{ __('Balance after') }}</x-th>
            </x-slot:head>
            @foreach ($rows as $index => $row)
                @php($payment = $row['cents'] < 0)
                <x-tr wire:key="{{ $row['key'] }}-row" :href="$row['href']" :navigate="empty($row['download'])" data-kind="{{ $payment ? 'payment' : 'charge' }}"
                      :x-bind:data-href="isset($row['hrefs']) ? 'pdfLang === \'ar\' ? \''.$row['hrefs']['ar'].'\' : \''.$row['hrefs']['en'].'\'' : null"
                      :search="implode(' ', [$row['title'], $row['notes'] ?? null, $row['meta'] ?? null, $row['date']->translatedFormat('j M Y'), \App\Support\Money::format(abs($row['cents']))])"
                      :sort="['date' => count($rows) - $index, 'title' => $row['title'], 'type' => $payment ? __('Payment') : __('Charge'), 'amount' => $row['cents']]">
                    <td class="whitespace-nowrap text-muted">{{ $row['date']->translatedFormat('j M Y') }}</td>
                    <td>
                        @if ($row['href'])
                            <a @if (isset($row['hrefs'])) @include('partials.pdf-link', ['urls' => $row['hrefs']]) @else href="{{ $row['href'] }}" @endif @if (empty($row['download'])) wire:navigate @else download @endif class="rounded-md font-semibold hover:underline"><bdi>{{ $row['title'] }}</bdi></a>
                        @else
                            <span class="font-semibold"><bdi>{{ $row['title'] }}</bdi></span>
                        @endif
                        @if (! empty($row['meta']))
                            <p class="mt-0.5 text-[12.5px] text-muted"><bdi>{{ $row['meta'] }}</bdi></p>
                        @endif
                        @if (! empty($row['notes']))
                            <p class="mt-0.5 line-clamp-1 text-[12.5px] text-muted wrap-anywhere" dir="auto">{{ $row['notes'] }}</p>
                        @endif
                    </td>
                    <td>
                        <span @class([
                            'inline-flex rounded-full px-[9px] py-[3px] text-[12px] font-semibold whitespace-nowrap',
                            'bg-ok-tint text-ok' => $payment,
                            'bg-gold-tint text-gold-text' => ! $payment,
                        ])>{{ $payment ? __('Payment') : __('Charge') }}</span>
                    </td>
                    <td @class(['text-end font-latin font-bold whitespace-nowrap', 'text-ok' => $payment])>
                        <bdi dir="ltr">{{ $payment ? '−'.\App\Support\Money::format(-$row['cents']) : '+'.\App\Support\Money::format($row['cents']) }}</bdi>
                    </td>
                    <td @class(['text-end font-latin whitespace-nowrap', 'text-fg-2' => $row['after'] >= 0, 'text-ok' => $row['after'] < 0])>
                        <bdi dir="ltr">{{ $row['after'] < 0 ? '−'.\App\Support\Money::format(-$row['after']) : \App\Support\Money::format($row['after']) }}</bdi>
                    </td>
                </x-tr>
            @endforeach
        </x-data-table>
    @endif
</section>
