<?php

namespace Webwizardsusa\Tus\Models;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\MimeTypes;
use Webwizardsusa\Tus\Enums\UploadStatus;

/**
 * One TUS resource, from creation until it is Claimed or Expires. Its bytes live in a staging file named after it.
 *
 * @property string $id
 * @property string $profile
 * @property string $owner
 * @property int $length
 * @property int $offset
 * @property array<string, string>|null $metadata
 * @property UploadStatus $status
 * @property string|null $mime_type
 * @property string|null $rejection_reason
 * @property Carbon $expires_at
 */
class Upload extends Model
{
    use HasUlids;

    protected $guarded = [];

    public function getTable(): string
    {
        return config('tus.table', 'tus_uploads');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'length' => 'integer',
            'offset' => 'integer',
            'metadata' => 'array',
            'status' => UploadStatus::class,
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<Upload>  $query
     */
    public function scopeExpired(Builder $query): void
    {
        $query->where('expires_at', '<=', now());
    }

    public function isComplete(): bool
    {
        return $this->status === UploadStatus::Complete;
    }

    public function isRejected(): bool
    {
        return $this->status === UploadStatus::Rejected;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * The name the file had on the client, from the `filename` metadata, stripped of any directory.
     */
    public function clientFilename(): ?string
    {
        $name = $this->metadata['filename'] ?? null;

        return filled($name) ? basename(str_replace('\\', '/', $name)) : null;
    }

    /**
     * The extension for the stored file: the client's, when it is plain, otherwise one guessed from the sniffed type.
     */
    public function extension(): ?string
    {
        $extension = strtolower(pathinfo((string) $this->clientFilename(), PATHINFO_EXTENSION));

        if (preg_match('/^[a-z0-9]{1,10}$/', $extension)) {
            return $extension;
        }

        return $this->mime_type ? MimeTypes::getDefault()->getExtensions($this->mime_type)[0] ?? null : null;
    }

    /**
     * A random name with the file's extension, like `UploadedFile::hashName()`.
     */
    public function hashName(): string
    {
        $extension = $this->extension();

        return Str::random(40).($extension ? ".{$extension}" : '');
    }

    public static function stagingDisk(): Filesystem
    {
        return Storage::disk(config('tus.staging.disk', 'local'));
    }

    public function stagingPath(): string
    {
        return trim(config('tus.staging.directory', 'tus'), '/').'/'.$this->getKey();
    }

    public function absoluteStagingPath(): string
    {
        return static::stagingDisk()->path($this->stagingPath());
    }

    public function deleteStagingFile(): void
    {
        static::stagingDisk()->delete($this->stagingPath());
    }
}
