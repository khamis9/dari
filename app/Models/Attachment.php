<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * A document (PDF or photo) kept with a service, one of its items, a petty cash spending, a contract or a
 * lease. The file is on the private disk and only served to admins.
 *
 * @property int $id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property string $path
 * @property string $name The file's name on the admin's device.
 * @property string $mime
 * @property int $size Bytes.
 * @property int|null $uploaded_by_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['path', 'name', 'mime', 'size', 'uploaded_by_id'])]
class Attachment extends Model
{
    /** Private: never reachable under /storage. */
    public const DISK = 'local';

    public const FOLDER = 'attachments';

    /** Files on one record. */
    public const MAX_FILES = 10;

    /** Largest file, in kilobytes (the server takes uploads up to 6 MB). */
    public const MAX_KB = 5120;

    /** For the file inputs. */
    public const ACCEPT = 'application/pdf,image/jpeg,image/png,image/webp';

    /**
     * One uploaded file: a real PDF (by its content, not its name), or a photo that passes the same checks as any
     * other photo in the app.
     */
    public static function rule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $mb = self::MAX_KB / 1024;

            $check = Validator::make(['file' => $value], [
                'file' => ['bail', 'required', 'file', 'max:'.self::MAX_KB, 'mimes:pdf,jpg,jpeg,png,webp', 'mimetypes:'.self::ACCEPT],
            ], [
                'file.max' => __('This file is too large: :mb MB at most.', ['mb' => $mb]),
                'file.mimes' => __('Choose a PDF, or a JPEG, PNG or WebP photo.'),
                'file.mimetypes' => __('Choose a PDF, or a JPEG, PNG or WebP photo.'),
                'file.*' => __('This file could not be uploaded. Try again, or choose a smaller one.'),
            ]);

            if (! $check->fails() && str_starts_with((string) $value->getMimeType(), 'image/')) {
                $check = Validator::make(['photo' => $value], ['photo' => AnnouncementPhoto::rules()], Property::photoMessages());
            }

            if ($check->fails()) {
                $fail($check->errors()->first());
            }
        };
    }

    /** A file name that is safe to show and to send back: no path, no control characters, not too long. */
    public static function cleanName(string $name): string
    {
        $name = trim(preg_replace('/[\p{C}\/\\\\%]+/u', ' ', $name) ?? '');

        if (mb_strlen($name) > 150) {
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $name = Str::limit($name, 140, '').($extension === '' ? '' : '.'.mb_substr($extension, 0, 8));
        }

        return $name === '' ? 'document' : $name;
    }

    public function isPdf(): bool
    {
        return $this->mime === 'application/pdf';
    }

    /** "240 KB", "1.2 MB". */
    public function displaySize(): string
    {
        return $this->size >= 1048576
            ? number_format($this->size / 1048576, 1).' MB'
            : max(1, (int) round($this->size / 1024)).' KB';
    }

    /** Relative URL, checked against the logged-in user. */
    public function url(): string
    {
        return route('admin.attachments.show', $this, false);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }
}
