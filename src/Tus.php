<?php

namespace Webwizardsusa\Tus;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Webwizardsusa\Tus\Claiming\PendingClaim;
use Webwizardsusa\Tus\Exceptions\UnclaimableUpload;
use Webwizardsusa\Tus\Exceptions\UnknownUploadProfile;
use Webwizardsusa\Tus\Models\Upload;

/**
 * The registry of Upload Profiles, and the way in to Claiming an Upload.
 */
class Tus
{
    /** @var array<string, UploadProfile> */
    protected array $profiles = [];

    public function __construct(protected AuthFactory $auth) {}

    /**
     * The Upload Profile with this name, registered on first use so it can be configured fluently:
     * `Tus::profile('videos')->maxSize('2G')->mimes(['video/*'])`.
     */
    public function profile(string $name): UploadProfile
    {
        return $this->profiles[$name] ??= new UploadProfile($name);
    }

    public function hasProfile(string $name): bool
    {
        return isset($this->profiles[$name]);
    }

    /**
     * @throws UnknownUploadProfile
     */
    public function findProfile(string $name): UploadProfile
    {
        return $this->profiles[$name] ?? throw UnknownUploadProfile::named($name);
    }

    /**
     * @return array<string, UploadProfile>
     */
    public function profiles(): array
    {
        return $this->profiles;
    }

    /**
     * Who a request's Uploads belong to: the signed-in user, otherwise the session. Null when there is neither.
     */
    public function ownerFor(Request $request): ?string
    {
        $user = $this->auth->guard(config('tus.guard'))->user();

        if ($user !== null) {
            return 'user:'.$user->getAuthIdentifier();
        }

        if ($request->hasSession()) {
            return 'session:'.$request->session()->getId();
        }

        return null;
    }

    public function isGuest(string $owner): bool
    {
        return str_starts_with($owner, 'session:');
    }

    /**
     * Begin Claiming a Complete Upload: `Tus::claim($id)->store('videos', 'public')`.
     *
     * @throws UnclaimableUpload
     */
    public function claim(string|Upload $upload): PendingClaim
    {
        if (is_string($upload)) {
            $upload = Upload::query()->find($upload) ?? throw UnclaimableUpload::missing($upload);
        }

        return new PendingClaim($upload);
    }
}
