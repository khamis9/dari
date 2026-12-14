<?php

namespace App\Models\Concerns;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** A record that holds documents (PDFs and photos). Deleting it deletes them, the files once that is committed. */
trait HasAttachments
{
    protected static function bootHasAttachments(): void
    {
        static::deleting(function (self $record): void {
            $paths = $record->attachments()->pluck('path')->all();
            $record->attachments()->delete();

            DB::afterCommit(fn () => Storage::disk(Attachment::DISK)->delete($paths));
        });
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('id');
    }

    /** @param  iterable<UploadedFile>  $files  already validated (Attachment::rule()) */
    public function attachFiles(iterable $files): void
    {
        foreach ($files as $file) {
            $mime = (string) $file->getMimeType();
            $size = (int) $file->getSize();
            $name = Attachment::cleanName($file->getClientOriginalName());

            $this->attachments()->create([
                // store() names the file with a random hash and the extension of its real (sniffed) type.
                'path' => $file->store(Attachment::FOLDER, Attachment::DISK),
                'name' => $name,
                'mime' => $mime,
                'size' => $size,
                'uploaded_by_id' => Auth::id(),
            ]);
        }
    }
}
