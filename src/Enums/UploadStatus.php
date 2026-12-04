<?php

namespace Webwizardsusa\Tus\Enums;

/**
 * Where an Upload is in its life. A Claimed Upload has no status: Claiming deletes it.
 */
enum UploadStatus: string
{
    /** Bytes are still arriving. */
    case Uploading = 'uploading';

    /** Every byte arrived and the content passed its Upload Profile's check. It can be Claimed. */
    case Complete = 'complete';

    /** Every byte arrived but the content failed its Upload Profile's check. The file is gone; never claimable. */
    case Rejected = 'rejected';
}
