<?php

namespace Webwizardsusa\Tus\Events;

use Webwizardsusa\Tus\Models\Upload;

/**
 * Every byte of an Upload arrived and its content passed the Upload Profile's check. It waits to be Claimed.
 */
class UploadCompleted
{
    public function __construct(public readonly Upload $upload) {}
}
