<?php

use App\Models\Property;
use App\Models\User;
use App\Pdf\Documents;
use App\Support\Locales;
use App\Support\Statement;
use App\Support\WhatsApp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

/*
| Account statement card: pick a period, then download the PDF or send it on WhatsApp (a signed link
| that expires). For one property, or for all of a client's properties. The admin sends it to the
| client; a client shares their own with anyone they pick in WhatsApp.
*/
new class extends Component {
    public ?Property $property = null;

    public ?User $client = null;

    public string $from = '';

    public string $to = '';

    public function mount(?Property $property = null, ?User $client = null): void
    {
        $this->property = $property?->exists ? $property : null;
        $this->client = $client?->exists ? $client : null;
        abort_if(($this->property === null) === ($this->client === null), 404);

        $this->authorizeSubject();

        [$from, $to] = Statement::defaultPeriod($this->subject());
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['from', 'to'], true)) {
            $this->validate();
        }
    }

    /**
     * @return array<string, list<string>>
     */
    protected function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'to' => ['required', 'date_format:Y-m-d', 'before_or_equal:2100-12-31', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return ['from' => __('From'), 'to' => __('To')];
    }

    /**
     * The chosen period, or null while it is not a valid one.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    #[Computed]
    public function period(): ?array
    {
        $valid = validator(['from' => $this->from, 'to' => $this->to], $this->rules())->passes();

        return $valid ? [CarbonImmutable::createFromFormat('!Y-m-d', $this->from), CarbonImmutable::createFromFormat('!Y-m-d', $this->to)] : null;
    }

    #[Computed]
    public function downloadUrl(): ?string
    {
        return $this->period ? Documents::statementUrl($this->subject(), ...$this->period) : null;
    }

    /** The WhatsApp link in one language; without one, in the receiver's (or a client's own). */
    private function whatsappLink(?string $locale = null): ?string
    {
        $user = Auth::user();

        return $user->isAdmin()
            ? WhatsApp::statementUrl($this->subject(), ...$this->period, locale: $locale)
            : WhatsApp::statementShareUrl($user, $this->subject(), ...$this->period, locale: $locale);
    }

    #[Computed]
    public function whatsappUrl(): ?string
    {
        return $this->period === null ? null : $this->whatsappLink();
    }

    private function subject(): Property|User
    {
        return $this->property ?? $this->client;
    }

    private function authorizeSubject(): void
    {
        $this->property
            ? $this->authorize('view', $this->property)
            : $this->authorize('viewStatement', $this->client);

        abort_if($this->property?->isBuilding(), 404);
    }
}; ?>

<section class="flex flex-col gap-4 rounded-[22px] bg-surface p-5 shadow-hairline" aria-labelledby="statement-{{ $this->getId() }}" data-test="account-statement">
    <div>
        <h2 id="statement-{{ $this->getId() }}" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Statement of account') }}</h2>
        <p class="mt-1 text-[13.5px] text-muted">
            {{ $property ? __('Every charge and payment over a period, with the balance, as a PDF.') : __('All properties: every charge and payment over a period, with the balance, as a PDF.') }}
        </p>
    </div>

    <div class="grid grid-cols-2 gap-3">
        <flux:input wire:model.live="from" :label="__('From')" type="date" dir="ltr" class="min-w-0" data-test="statement-from" />
        <flux:input wire:model.live="to" :label="__('To')" type="date" dir="ltr" class="min-w-0" data-test="statement-to" />
    </div>

    @if ($this->downloadUrl)
        <div class="flex flex-col gap-2.5">
            <x-pdf-action icon="download" :urls="Locales::each(fn ($l) => Documents::statementUrl($this->subject(), ...$this->period, locale: $l))" download data-test="statement-download">{{ __('Download PDF') }}</x-pdf-action>
            <x-pdf-action icon="print" :urls="Locales::each(fn ($l) => Documents::statementUrl($this->subject(), ...$this->period, locale: $l, print: true))" target="_blank" rel="noopener" data-test="statement-print">{{ __('Print') }}</x-pdf-action>
            @if ($this->whatsappUrl)
                {{-- The admin sends it to the client, in the client's language unless another is chosen. --}}
                <x-pdf-action icon="whatsapp" :urls="Locales::each(fn ($l) => $this->whatsappLink($l))"
                              :default="auth()->user()->isAdmin() ? ($client ?? $property->owner)->preferredLocale() : app()->getLocale()"
                              target="_blank" rel="noopener" data-test="statement-whatsapp">
                    {{ auth()->user()->isAdmin() ? __('Send statement on WhatsApp') : __('Share on WhatsApp') }}
                </x-pdf-action>
            @endif
        </div>
    @endif
</section>
