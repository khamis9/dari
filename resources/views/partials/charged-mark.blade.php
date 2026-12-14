{{-- Whether a recorded service item was charged to the client: "Charged" with a tick, or "Not charged". Nothing without an amount. --}}
@if ($item->expense_id !== null)
    <span class="inline-flex items-center gap-1 font-semibold text-fg-2" data-test="charged-mark"><x-icon name="check" :size="13" :stroke="2.4" class="text-ok" />{{ __('Charged') }}</span>
@elseif ($item->amount_cents !== null)
    <span class="text-muted" data-test="not-charged-mark">{{ __('Not charged') }}</span>
@else
    <span class="text-muted">—</span>
@endif
