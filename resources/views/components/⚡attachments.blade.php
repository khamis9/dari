<?php

use App\Livewire\Concerns\PicksDocuments;
use App\Models\Attachment;
use App\Models\Contract;
use App\Models\Lease;
use App\Models\Service;
use App\Models\ServiceItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
| The documents (PDFs and photos) of a service, one of its items, a contract or a lease, for the admins: open
| them, add some (saved as soon as they are picked) and delete them. Petty cash receipts go with their spending.
*/
new class extends Component {
    use PicksDocuments {
        updatedPickedDocuments as private collectDocuments;
    }

    #[Locked]
    public Model $record;

    #[Locked]
    public string $heading = '';

    /** Drawn inside another card: no card or large heading of its own. */
    #[Locked]
    public bool $inside = false;

    public function mount(): void
    {
        $this->authorize('create', Attachment::class);

        abort_unless($this->record instanceof Service || $this->record instanceof ServiceItem || $this->record instanceof Contract || $this->record instanceof Lease, 404);
    }

    #[Computed]
    public function saved()
    {
        return $this->record->attachments()->get();
    }

    protected function savedDocumentCount(): int
    {
        return $this->saved->count();
    }

    public function updatedPickedDocuments(): void
    {
        $this->authorize('create', Attachment::class);

        $this->collectDocuments();

        if ($this->documents !== []) {
            DB::transaction(fn () => $this->record->attachFiles($this->documents));
            $this->documents = [];
            unset($this->saved);
        }
    }

    public function removeAttachment(int $id): void
    {
        $attachment = $this->record->attachments()->findOrFail($id);
        $this->authorize('delete', $attachment);

        DB::transaction(function () use ($attachment): void {
            $attachment->delete();
            DB::afterCommit(fn () => Storage::disk(Attachment::DISK)->delete($attachment->path));
        });

        $this->resetErrorBag();
        unset($this->saved);
    }
}; ?>

<section @class(['flex flex-col gap-2', 'rounded-[22px] bg-surface p-5 shadow-hairline' => ! $inside]) aria-label="{{ $heading ?: __('Documents') }}" data-test="documents">
    @if ($inside)
        <h3 class="text-[14px] font-semibold">{{ $heading ?: __('Documents') }}</h3>
    @else
        <h2 class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ $heading ?: __('Documents') }}</h2>
    @endif

    @if ($this->saved->isNotEmpty())
        <x-attachment-list :attachments="$this->saved" removable />
    @else
        <p class="text-[13.5px] text-muted">{{ __('No documents yet.') }}</p>
    @endif

    <x-document-field :documents="[]" :full="$this->saved->count() >= Attachment::MAX_FILES" class="mt-1" />
</section>
