<?php

namespace Webwizardsusa\Tus\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Webwizardsusa\Tus\Models\Upload;

/**
 * Deletes Expired Uploads, whether still uploading, Complete but never Claimed, or Rejected, with their staging
 * files. With `--orphans`, also deletes staging files that no Upload owns (left when a row was deleted outside the
 * package), once they are older than `tus.ttl`. Schedule it: `Schedule::command('tus:prune --orphans')->hourly()`.
 */
class PruneCommand extends Command
{
    protected $signature = 'tus:prune
        {--orphans : Also delete staging files that no Upload owns, once older than tus.ttl}
        {--pretend : List what would be deleted, and delete nothing}';

    protected $description = 'Delete Expired Uploads and their staging files';

    public function handle(): int
    {
        $this->pruneExpiredUploads();

        if ($this->option('orphans')) {
            $this->pruneOrphanedFiles();
        }

        return self::SUCCESS;
    }

    protected function pruneExpiredUploads(): void
    {
        $query = Upload::query()->expired();

        if ($this->option('pretend')) {
            $uploads = $query->orderBy('expires_at')->get();

            $this->table(
                ['Upload', 'Profile', 'Status', 'Offset', 'Length', 'Expired'],
                $uploads->map(fn (Upload $upload): array => [
                    $upload->getKey(),
                    $upload->profile,
                    $upload->status->value,
                    $upload->offset,
                    $upload->length,
                    $upload->expires_at->toDateTimeString(),
                ])->all(),
            );
            $this->components->info("Would prune {$uploads->count()} ".str('upload')->plural($uploads->count()).'.');

            return;
        }

        $count = 0;

        $query->chunkById(500, function ($uploads) use (&$count): void {
            foreach ($uploads as $upload) {
                $upload->deleteStagingFile();
                $upload->delete();
                $count++;
            }
        });

        $this->components->info("Pruned {$count} ".str('upload')->plural($count).'.');
    }

    protected function pruneOrphanedFiles(): void
    {
        $disk = Upload::stagingDisk();
        $orphans = $this->orphanedFiles();

        if ($this->option('pretend')) {
            $this->table(
                ['Staging file', 'Last modified'],
                $orphans->map(fn (string $path): array => [$path, date('Y-m-d H:i:s', $disk->lastModified($path))])->all(),
            );
            $this->components->info("Would delete {$orphans->count()} orphaned ".str('file')->plural($orphans->count()).'.');

            return;
        }

        $orphans->chunk(500)->each(fn (Collection $paths) => $disk->delete($paths->all()));

        $this->components->info("Deleted {$orphans->count()} orphaned ".str('file')->plural($orphans->count()).'.');
    }

    /**
     * Staging files older than `tus.ttl` whose name is no Upload's ID. The age limit keeps a file whose row is still
     * being written out of reach.
     *
     * @return Collection<int, string>
     */
    protected function orphanedFiles(): Collection
    {
        $disk = Upload::stagingDisk();
        $cutoff = now()->subMinutes((int) config('tus.ttl', 1440))->getTimestamp();

        return collect($disk->files(trim(config('tus.staging.directory', 'tus'), '/')))
            ->filter(fn (string $path): bool => $disk->lastModified($path) <= $cutoff)
            ->chunk(500)
            ->flatMap(function (Collection $paths): Collection {
                $owned = Upload::query()->whereKey($paths->map(basename(...))->all())->pluck('id')->all();

                return $paths->reject(fn (string $path): bool => in_array(basename($path), $owned, true));
            })
            ->values();
    }
}
