<?php

namespace Webwizardsusa\Tus;

use InvalidArgumentException;

/**
 * Named limits an Upload is created under: the largest file accepted, the content types allowed, how long an idle
 * Upload lives, and whether guests may upload. The size is checked when the Upload is created, before any bytes
 * arrive; the content type is sniffed from the file once it is Complete, never taken from the client.
 */
class UploadProfile
{
    protected ?int $maxSize = null;

    /** @var list<string> */
    protected array $mimes = [];

    protected ?int $ttl = null;

    protected bool $allowsGuests = false;

    public function __construct(public readonly string $name)
    {
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $name)) {
            throw new InvalidArgumentException("Upload Profile names may only hold letters, digits, dashes and underscores: [{$name}].");
        }
    }

    /**
     * The largest file accepted, in bytes or with a K, M, G or T suffix (`'2G'`). Null means no limit.
     */
    public function maxSize(int|string|null $size): static
    {
        $this->maxSize = $size === null ? null : static::parseSize($size);

        return $this;
    }

    /**
     * The content types accepted, such as `['video/*', 'application/pdf']`. Empty accepts any type.
     *
     * @param  list<string>  $mimes
     */
    public function mimes(array $mimes): static
    {
        $this->mimes = array_values(array_map(strtolower(...), $mimes));

        return $this;
    }

    /**
     * Minutes an idle Upload lives, overriding `tus.ttl`.
     */
    public function ttl(?int $minutes): static
    {
        $this->ttl = $minutes;

        return $this;
    }

    public function allowGuests(bool $condition = true): static
    {
        $this->allowsGuests = $condition;

        return $this;
    }

    public function getMaxSize(): ?int
    {
        return $this->maxSize;
    }

    /**
     * @return list<string>
     */
    public function getMimes(): array
    {
        return $this->mimes;
    }

    public function getTtl(): int
    {
        return $this->ttl ?? (int) config('tus.ttl', 1440);
    }

    public function allowsGuests(): bool
    {
        return $this->allowsGuests;
    }

    public function acceptsSize(int $bytes): bool
    {
        return $this->maxSize === null || $bytes <= $this->maxSize;
    }

    public function acceptsMimeType(?string $mimeType): bool
    {
        if ($this->mimes === []) {
            return true;
        }

        if ($mimeType === null) {
            return false;
        }

        $mimeType = strtolower($mimeType);

        foreach ($this->mimes as $accepted) {
            if ($accepted === $mimeType) {
                return true;
            }

            if (str_ends_with($accepted, '/*') && str_starts_with($mimeType, substr($accepted, 0, -1))) {
                return true;
            }
        }

        return false;
    }

    public static function parseSize(int|string $size): int
    {
        if (is_int($size)) {
            return $size;
        }

        if (! preg_match('/^\s*(\d+)\s*([KMGT]?)B?\s*$/i', $size, $matches)) {
            throw new InvalidArgumentException("Unreadable size [{$size}]: use bytes, or a number with K, M, G or T.");
        }

        $power = ['' => 0, 'K' => 1, 'M' => 2, 'G' => 3, 'T' => 4][strtoupper($matches[2])];

        return (int) $matches[1] * (1024 ** $power);
    }
}
