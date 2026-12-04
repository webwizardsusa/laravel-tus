<?php

namespace Webwizardsusa\Tus\Facades;

use Illuminate\Support\Facades\Facade;
use Webwizardsusa\Tus\Claiming\PendingClaim;
use Webwizardsusa\Tus\Models\Upload;
use Webwizardsusa\Tus\Tus as TusManager;
use Webwizardsusa\Tus\UploadProfile;

/**
 * @method static UploadProfile profile(string $name)
 * @method static bool hasProfile(string $name)
 * @method static UploadProfile findProfile(string $name)
 * @method static array<string, UploadProfile> profiles()
 * @method static string|null ownerFor(\Illuminate\Http\Request $request)
 * @method static bool isGuest(string $owner)
 * @method static PendingClaim claim(string|Upload $upload)
 *
 * @see TusManager
 */
class Tus extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return TusManager::class;
    }
}
