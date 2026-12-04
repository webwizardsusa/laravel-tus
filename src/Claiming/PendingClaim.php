<?php

namespace Webwizardsusa\Tus\Claiming;

use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use Webwizardsusa\Tus\Exceptions\UnclaimableUpload;
use Webwizardsusa\Tus\Models\Upload;

/**
 * Moves a Complete Upload's file to its final disk and path, then deletes the Upload: once Claimed, the file is the
 * application's. Mirrors `UploadedFile::store()` and `storeAs()`.
 */
class PendingClaim
{
    public function __construct(public readonly Upload $upload) {}

    /**
     * Store under a random name with the file's extension, and return the path.
     *
     * @param  array<string, mixed>|string|null  $options  A disk name, or `['disk' => ..., 'visibility' => ...]`.
     */
    public function store(string $directory = '', array|string|null $options = null): string
    {
        return $this->storeAs($directory, $this->upload->hashName(), $options);
    }

    /**
     * Store under the given name, and return the path.
     *
     * @param  array<string, mixed>|string|null  $options  A disk name, or `['disk' => ..., 'visibility' => ...]`.
     *
     * @throws UnclaimableUpload
     */
    public function storeAs(string $directory, string $name, array|string|null $options = null): string
    {
        $this->ensureClaimable();

        $options = is_string($options) ? ['disk' => $options] : ($options ?? []);
        $disk = $options['disk'] ?? config('filesystems.default');
        unset($options['disk']);

        $path = Storage::disk($disk)->putFileAs($directory, new File($this->upload->absoluteStagingPath()), $name, $options);

        if ($path === false) {
            throw UnclaimableUpload::notStored($this->upload, $disk);
        }

        $this->upload->deleteStagingFile();
        $this->upload->delete();

        return $path;
    }

    /**
     * @throws UnclaimableUpload
     */
    protected function ensureClaimable(): void
    {
        if (! $this->upload->isComplete()) {
            throw UnclaimableUpload::notComplete($this->upload);
        }

        if ($this->upload->isExpired()) {
            throw UnclaimableUpload::expired($this->upload);
        }
    }
}
