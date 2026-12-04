<?php

namespace Webwizardsusa\Tus\Exceptions;

use RuntimeException;
use Webwizardsusa\Tus\Models\Upload;

/**
 * Thrown when Claiming an Upload that doesn't exist, isn't Complete, or has Expired. Validate the ID with the
 * `CompleteUpload` rule first.
 */
class UnclaimableUpload extends RuntimeException
{
    public static function missing(string $id): static
    {
        return new static("Upload [{$id}] doesn't exist: it was Claimed, cancelled or pruned.");
    }

    public static function notComplete(Upload $upload): static
    {
        return new static("Upload [{$upload->getKey()}] is {$upload->status->value}, so it can't be Claimed.");
    }

    public static function expired(Upload $upload): static
    {
        return new static("Upload [{$upload->getKey()}] has Expired.");
    }

    public static function notStored(Upload $upload, string $disk): static
    {
        return new static("Upload [{$upload->getKey()}] couldn't be written to the [{$disk}] disk.");
    }
}
