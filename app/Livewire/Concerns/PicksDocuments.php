<?php

namespace App\Livewire\Concerns;

use App\Models\Attachment;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Livewire\WithFileUploads;

/**
 * The documents (PDFs and photos) of a form (x-document-field), up to Attachment::MAX_FILES with those already
 * saved. Each file is checked as it is picked, then waits in $documents until the form is saved.
 */
trait PicksDocuments
{
    use WithFileUploads;

    /** What the file input just picked; checked, then moved to $documents. */
    public array $pickedDocuments = [];

    /** New files waiting for Save. */
    public array $documents = [];

    /** Documents that are already saved and staying. */
    protected function savedDocumentCount(): int
    {
        return 0;
    }

    public function updatedPickedDocuments(): void
    {
        $this->resetErrorBag('pickedDocuments');

        foreach (Arr::wrap($this->pickedDocuments) as $file) {
            if ($this->savedDocumentCount() + count($this->documents) >= Attachment::MAX_FILES) {
                $this->addError('pickedDocuments', $this->tooManyDocuments());
                break;
            }

            $check = Validator::make(['file' => $file], ['file' => ['required', Attachment::rule()]]);

            if ($check->fails()) {
                $this->addError('pickedDocuments', $check->errors()->first('file'));

                continue;
            }

            $this->documents[] = $file;
        }

        $this->pickedDocuments = [];
    }

    public function discardDocument(int $index): void
    {
        if (isset($this->documents[$index])) {
            array_splice($this->documents, $index, 1);
            $this->resetErrorBag('pickedDocuments');
        }
    }

    /**
     * Rules of the waiting files, for the form's own validate(): checked again, as they came from the browser.
     *
     * @return array<string, mixed>
     */
    protected function documentRules(): array
    {
        return [
            'documents' => ['array', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->savedDocumentCount() + count($this->documents) > Attachment::MAX_FILES) {
                    $fail($this->tooManyDocuments());
                }
            }],
            'documents.*' => ['required', Attachment::rule()],
        ];
    }

    private function tooManyDocuments(): string
    {
        return __('At most :max documents here.', ['max' => Attachment::MAX_FILES]);
    }
}
