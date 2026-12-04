<?php

namespace Webwizardsusa\Tus\Filament\Forms\Components;

use Closure;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\StateCasts\FileUploadStateCast;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Throwable;
use Webwizardsusa\Tus\Facades\Tus;
use Webwizardsusa\Tus\Models\Upload;
use Webwizardsusa\Tus\Rules\CompleteUpload;

/**
 * A file field that uploads through TUS, for files too large or connections too shaky for FileUpload. Its saved
 * state has FileUpload's shape (a path, or a list of paths when multiple), so it can take over an existing column.
 * While the form is open, a new file is held as `tus:{Upload ID}`; saving the form validates each one with the
 * CompleteUpload rule and Claims it onto the field's disk and directory. Removing a stored file from the field
 * doesn't delete it from the disk.
 */
class TusUpload extends Field
{
    public const PENDING_PREFIX = 'tus:';

    protected string $view = 'tus::filament.tus-upload';

    protected string|Closure|null $profile = null;

    protected string|Closure|null $diskName = null;

    protected string|Closure $directory = '';

    protected string|Closure|null $visibility = null;

    protected bool|Closure $isMultiple = false;

    protected bool|Closure $isReorderable = false;

    protected bool|Closure $isFilePond = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->default(fn (TusUpload $component): ?array => $component->isMultiple() ? [] : null);

        $this->beforeStateDehydrated(static function (TusUpload $component): void {
            $component->claimUploads();
        }, shouldUpdateValidatedStateAfter: true);

        $this->rule(static fn (TusUpload $component): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($component): void {
            $component->validatePendingUploads($attribute, $value, $fail);
        });
    }

    /**
     * The Upload Profile files are sent under. Required.
     */
    public function profile(string|Closure $name): static
    {
        $this->profile = $name;

        return $this;
    }

    public function disk(string|Closure|null $name): static
    {
        $this->diskName = $name;

        return $this;
    }

    public function directory(string|Closure|null $directory): static
    {
        $this->directory = $directory ?? '';

        return $this;
    }

    public function visibility(string|Closure|null $visibility): static
    {
        $this->visibility = $visibility;

        return $this;
    }

    public function multiple(bool|Closure $condition = true): static
    {
        $this->isMultiple = $condition;

        return $this;
    }

    public function reorderable(bool|Closure $condition = true): static
    {
        $this->isReorderable = $condition;

        return $this;
    }

    /**
     * Use FilePond, styled like Filament's FileUpload, instead of the plain file list. Files still go through TUS.
     */
    public function filepond(bool|Closure $condition = true): static
    {
        $this->isFilePond = $condition;

        return $this;
    }

    public function isFilePond(): bool
    {
        return (bool) $this->evaluate($this->isFilePond);
    }

    /**
     * The profile's size limit in bytes, for FilePond to check before sending. The server checks it too.
     */
    public function getMaxSize(): ?int
    {
        return Tus::findProfile($this->getProfile())->getMaxSize();
    }

    /**
     * @return list<string>
     */
    public function getAcceptedFileTypes(): array
    {
        return Tus::findProfile($this->getProfile())->getMimes();
    }

    public function getProfile(): string
    {
        return $this->evaluate($this->profile)
            ?? throw new LogicException("The TusUpload field [{$this->getName()}] needs an Upload Profile: call ->profile().");
    }

    public function getDiskName(): string
    {
        return $this->evaluate($this->diskName) ?? config('filament.default_filesystem_disk', config('filesystems.default'));
    }

    public function getDisk(): Filesystem
    {
        return Storage::disk($this->getDiskName());
    }

    public function getDirectory(): string
    {
        return (string) $this->evaluate($this->directory);
    }

    public function getVisibility(): ?string
    {
        return $this->evaluate($this->visibility);
    }

    public function isMultiple(): bool
    {
        return (bool) $this->evaluate($this->isMultiple);
    }

    public function isReorderable(): bool
    {
        return $this->isMultiple() && (bool) $this->evaluate($this->isReorderable);
    }

    public function getEndpoint(): string
    {
        return route('tus.create', ['profile' => $this->getProfile()]);
    }

    /**
     * The `accept` attribute for the file input, from the profile's content types. Only a hint: the server sniffs.
     */
    public function getAcceptAttribute(): ?string
    {
        $mimes = $this->getAcceptedFileTypes();

        return $mimes === [] ? null : implode(',', $mimes);
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaultStateCasts(): array
    {
        return [
            ...parent::getDefaultStateCasts(),
            app(FileUploadStateCast::class, ['isMultiple' => $this->isMultiple()]),
        ];
    }

    /**
     * Claims every pending Upload onto the field's disk and directory, replacing `tus:{ID}` with the stored path.
     * Runs as the form is saved, after validation.
     */
    public function claimUploads(): void
    {
        $state = [];

        foreach (Arr::wrap($this->getRawState()) as $key => $file) {
            if (! is_string($file) || blank($file)) {
                continue;
            }

            $id = static::pendingUploadId($file);

            $state[$key] = $id === null ? $file : Tus::claim($id)->store($this->getDirectory(), array_filter([
                'disk' => $this->getDiskName(),
                'visibility' => $this->getVisibility(),
            ]));
        }

        $this->rawState($state);
        $this->callAfterStateUpdated();
    }

    public function validatePendingUploads(string $attribute, mixed $value, Closure $fail): void
    {
        $rule = new CompleteUpload($this->getProfile());

        foreach (Arr::wrap($value) as $file) {
            $id = is_string($file) ? static::pendingUploadId($file) : null;

            if ($id === null) {
                continue;
            }

            $rule->validate($attribute, $id, $fail);
        }
    }

    /**
     * What the field lists when it renders: each file's state key and name and, for files already stored on the
     * record, a link, size and type. Paths that aren't the record's own get none of those, so a tampered state can't
     * reveal anything about other files.
     *
     * @return list<array{key: string, name: string, url: string|null, size: int|null, type: string|null, pending: bool}>
     */
    public function getFilesForDisplay(): array
    {
        $files = [];
        $originalPaths = $this->getOriginalFilePaths();
        $pendingIds = array_filter(array_map(
            static fn (mixed $file): ?string => is_string($file) ? static::pendingUploadId($file) : null,
            Arr::wrap($this->getRawState()),
        ));
        $uploads = Upload::query()->whereKey($pendingIds)->get()->keyBy(fn (Upload $upload): string => $upload->getKey());

        foreach (Arr::wrap($this->getRawState()) as $key => $file) {
            if (! is_string($file) || blank($file)) {
                continue;
            }

            $id = static::pendingUploadId($file);
            $upload = $id === null ? null : $uploads->get($id);
            $isOriginal = $id === null && in_array($file, $originalPaths, true);

            $files[] = [
                'key' => (string) $key,
                'name' => $id === null ? basename($file) : ($upload?->clientFilename() ?? $id),
                'url' => $isOriginal ? $this->getFileUrl($file) : null,
                'size' => $isOriginal ? $this->getFileMetadata(fn (): int => $this->getDisk()->size($file)) : $upload?->length,
                'type' => $isOriginal ? $this->getFileMetadata(fn (): ?string => $this->getDisk()->mimeType($file) ?: null) : $upload?->mime_type,
                'pending' => $id !== null,
            ];
        }

        return $files;
    }

    /**
     * The paths the record held when the form opened.
     *
     * @return list<string>
     */
    public function getOriginalFilePaths(): array
    {
        $record = $this->getRecord();

        if (! $record instanceof Model) {
            return [];
        }

        $statePath = $this->getStatePath();

        if (filled($modelStatePath = $this->getModelRootContainer()->getStatePath())) {
            $statePath = (string) str($statePath)->after("{$modelStatePath}.");
        }

        $attribute = explode('.', $statePath)[0];
        $original = [$attribute => $record->getOriginal($attribute, $record->getAttribute($attribute))];

        return array_values(array_filter(
            Arr::wrap(Arr::get($original, $statePath)),
            static fn (mixed $path): bool => is_string($path) && filled($path),
        ));
    }

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $read
     * @return TValue|null
     */
    protected function getFileMetadata(Closure $read): mixed
    {
        try {
            return $read();
        } catch (Throwable) {
            return null;
        }
    }

    protected function getFileUrl(string $path): ?string
    {
        try {
            return $this->getVisibility() === 'public'
                ? $this->getDisk()->url($path)
                : $this->getDisk()->temporaryUrl($path, now()->addMinutes(config('filament.temporary_file_url_expiry_minutes', 30)));
        } catch (Throwable) {
            try {
                return $this->getDisk()->url($path);
            } catch (Throwable) {
                return null;
            }
        }
    }

    public static function pendingUploadId(string $file): ?string
    {
        return str_starts_with($file, self::PENDING_PREFIX) ? substr($file, strlen(self::PENDING_PREFIX)) : null;
    }
}
