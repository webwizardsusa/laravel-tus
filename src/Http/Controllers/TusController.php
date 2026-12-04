<?php

namespace Webwizardsusa\Tus\Http\Controllers;

use finfo;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;
use Webwizardsusa\Tus\Enums\UploadStatus;
use Webwizardsusa\Tus\Events\UploadCompleted;
use Webwizardsusa\Tus\Models\Upload;
use Webwizardsusa\Tus\Tus;
use Webwizardsusa\Tus\UploadProfile;

/**
 * The TUS 1.0.0 server: core protocol plus the creation, termination, expiration and checksum (sha1) extensions.
 * Each Upload belongs to the user or session that created it; to anyone else it is 404. An Upload that has Expired
 * or been Rejected answers 410.
 *
 * @see https://tus.io/protocols/resumable-upload
 */
class TusController extends Controller
{
    public const VERSION = '1.0.0';

    public const EXTENSIONS = 'creation,termination,expiration,checksum';

    public const CHECKSUM_ALGORITHMS = ['sha1'];

    protected const READ_BYTES = 1024 * 1024;

    public function __construct(protected Tus $tus) {}

    public function options(string $profile): Response
    {
        $uploadProfile = $this->profileOrAbort($profile);

        return $this->respond(204, array_filter([
            'Tus-Version' => self::VERSION,
            'Tus-Extension' => self::EXTENSIONS,
            'Tus-Max-Size' => $uploadProfile->getMaxSize(),
            'Tus-Checksum-Algorithm' => implode(',', self::CHECKSUM_ALGORITHMS),
        ], fn (mixed $value): bool => $value !== null));
    }

    public function create(Request $request, string $profile): Response
    {
        $uploadProfile = $this->profileOrAbort($profile);

        if ($response = $this->rejectUnsupportedVersion($request)) {
            return $response;
        }

        $owner = $this->tus->ownerFor($request);

        if ($owner === null || ($this->tus->isGuest($owner) && ! $uploadProfile->allowsGuests())) {
            return $this->respond(403, body: 'Uploads to this profile need a signed-in user.');
        }

        if ($request->hasHeader('Upload-Defer-Length')) {
            return $this->respond(400, body: 'Deferred lengths are not supported.');
        }

        $length = $request->header('Upload-Length');

        if (! is_string($length) || ! ctype_digit($length)) {
            return $this->respond(400, body: 'Upload-Length must be a whole number of bytes.');
        }

        $length = (int) $length;

        if (! $uploadProfile->acceptsSize($length)) {
            return $this->respond(413, body: 'The file is larger than this profile accepts.');
        }

        $metadata = $this->parseMetadata((string) $request->header('Upload-Metadata', ''));

        if ($metadata === null) {
            return $this->respond(400, body: 'Upload-Metadata is malformed.');
        }

        $upload = Upload::query()->create([
            'profile' => $uploadProfile->name,
            'owner' => $owner,
            'length' => $length,
            'offset' => 0,
            'metadata' => $metadata,
            'status' => UploadStatus::Uploading,
            'expires_at' => now()->addMinutes($uploadProfile->getTtl()),
        ]);

        Upload::stagingDisk()->put($upload->stagingPath(), '');

        $headers = [
            'Location' => route('tus.patch', ['profile' => $uploadProfile->name, 'upload' => $upload->getKey()]),
        ];

        if ($length === 0 && ($response = $this->complete($upload, $uploadProfile, $headers))) {
            return $response;
        }

        return $this->respond(201, $headers + ['Upload-Expires' => $upload->expires_at->toRfc7231String()]);
    }

    public function head(Request $request, string $profile, string $upload): Response
    {
        if ($response = $this->rejectUnsupportedVersion($request)) {
            return $response;
        }

        $found = $this->findOwnedUpload($request, $profile, $upload);

        if ($found instanceof Response) {
            return $found;
        }

        return $this->respond(200, array_filter([
            'Upload-Offset' => $found->offset,
            'Upload-Length' => $found->length,
            'Upload-Metadata' => $this->formatMetadata($found->metadata ?? []),
            'Upload-Expires' => $found->expires_at->toRfc7231String(),
            'Cache-Control' => 'no-store',
        ], fn (mixed $value): bool => $value !== null && $value !== ''));
    }

    public function patch(Request $request, string $profile, string $upload): Response
    {
        if ($response = $this->rejectUnsupportedVersion($request)) {
            return $response;
        }

        if ($request->header('Content-Type') !== 'application/offset+octet-stream') {
            return $this->respond(415, body: 'Content-Type must be application/offset+octet-stream.');
        }

        $offset = $request->header('Upload-Offset');

        if (! is_string($offset) || ! ctype_digit($offset)) {
            return $this->respond(400, body: 'Upload-Offset must be a whole number of bytes.');
        }

        $checksum = $this->parseChecksum($request->header('Upload-Checksum'));

        if ($checksum === false) {
            return $this->respond(400, body: 'Upload-Checksum uses an unsupported algorithm or is malformed.');
        }

        $found = $this->findOwnedUpload($request, $profile, $upload);

        if ($found instanceof Response) {
            return $found;
        }

        $uploadProfile = $this->profileOrAbort($profile);

        ignore_user_abort(true);

        $handle = fopen($found->absoluteStagingPath(), 'c+');

        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            return $this->respond(423, body: 'Another request is writing to this Upload.');
        }

        try {
            $found->refresh();

            if ((int) $offset !== $found->offset || $found->status !== UploadStatus::Uploading) {
                return $this->respond(409, ['Upload-Offset' => $found->offset], 'Upload-Offset does not match the Upload.');
            }

            $written = $this->append($handle, $request->getContent(true), $found, $checksum);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        if ($written instanceof Response) {
            return $written;
        }

        $found->forceFill([
            'offset' => $found->offset + $written,
            'expires_at' => now()->addMinutes($uploadProfile->getTtl()),
        ])->save();

        $headers = ['Upload-Offset' => $found->offset];

        if ($found->offset === $found->length && ($response = $this->complete($found, $uploadProfile, $headers))) {
            return $response;
        }

        return $this->respond(204, $headers + ['Upload-Expires' => $found->expires_at->toRfc7231String()]);
    }

    public function delete(Request $request, string $profile, string $upload): Response
    {
        if ($response = $this->rejectUnsupportedVersion($request)) {
            return $response;
        }

        $found = $this->findOwnedUpload($request, $profile, $upload, allowGone: true);

        if ($found instanceof Response) {
            return $found;
        }

        $found->deleteStagingFile();
        $found->delete();

        return $this->respond(204);
    }

    /**
     * Appends the request body at the Upload's offset and returns the bytes written. A body that would run past the
     * declared length, or that fails its checksum, is discarded whole.
     *
     * @param  resource  $handle
     * @param  resource  $input
     * @param  array{algorithm: string, hash: string}|null  $checksum
     */
    protected function append($handle, $input, Upload $upload, ?array $checksum): int|Response
    {
        $remaining = $upload->length - $upload->offset;
        $context = $checksum ? hash_init($checksum['algorithm']) : null;
        $written = 0;

        ftruncate($handle, $upload->offset);
        fseek($handle, $upload->offset);

        while (! feof($input)) {
            $bytes = fread($input, self::READ_BYTES);

            if ($bytes === false || $bytes === '') {
                break;
            }

            $written += strlen($bytes);

            if ($written > $remaining) {
                ftruncate($handle, $upload->offset);

                return $this->respond(400, body: 'The body runs past Upload-Length.');
            }

            if ($context) {
                hash_update($context, $bytes);
            }

            fwrite($handle, $bytes);
        }

        if ($context && ! hash_equals($checksum['hash'], hash_final($context, true))) {
            ftruncate($handle, $upload->offset);

            return $this->respond(460, body: 'Checksum mismatch.');
        }

        fflush($handle);

        return $written;
    }

    /**
     * Sniffs the finished file. Content the profile accepts makes the Upload Complete and returns null; anything else
     * Rejects it, deletes the file, and answers 422 with the reason.
     *
     * @param  array<string, mixed>  $headers
     */
    protected function complete(Upload $upload, UploadProfile $profile, array $headers): ?Response
    {
        $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($upload->absoluteStagingPath()) ?: null;

        if (! $profile->acceptsMimeType($mimeType)) {
            $upload->deleteStagingFile();
            $upload->forceFill([
                'status' => UploadStatus::Rejected,
                'mime_type' => $mimeType,
                'rejection_reason' => "Files of type [{$mimeType}] are not accepted.",
            ])->save();

            return response()->json(['message' => $upload->rejection_reason], 422, $headers + ['Tus-Resumable' => self::VERSION]);
        }

        $upload->forceFill([
            'status' => UploadStatus::Complete,
            'mime_type' => $mimeType,
            'expires_at' => now()->addMinutes($profile->getTtl()),
        ])->save();

        event(new UploadCompleted($upload));

        return null;
    }

    protected function findOwnedUpload(Request $request, string $profile, string $id, bool $allowGone = false): Upload|Response
    {
        $this->profileOrAbort($profile);

        $upload = Upload::query()->where('profile', $profile)->find($id);

        // Someone else's Upload answers as if it didn't exist, so its ID can't be confirmed.
        if ($upload === null || $upload->owner !== $this->tus->ownerFor($request)) {
            return $this->respond(404, body: 'No such Upload.');
        }

        if (! $allowGone && ($upload->isExpired() || $upload->isRejected())) {
            return $this->respond(410, body: $upload->rejection_reason ?? 'This Upload has Expired.');
        }

        return $upload;
    }

    protected function profileOrAbort(string $name): UploadProfile
    {
        abort_unless($this->tus->hasProfile($name), 404);

        return $this->tus->findProfile($name);
    }

    protected function rejectUnsupportedVersion(Request $request): ?Response
    {
        if ($request->header('Tus-Resumable') === self::VERSION) {
            return null;
        }

        return $this->respond(412, ['Tus-Version' => self::VERSION], 'Unsupported TUS version.');
    }

    /**
     * Parses `key base64value,key2 base64value2`. Keys may have no value. Null when malformed.
     *
     * @return array<string, string>|null
     */
    protected function parseMetadata(string $header): ?array
    {
        $metadata = [];

        foreach (array_filter(array_map(trim(...), explode(',', $header)), fn (string $pair): bool => $pair !== '') as $pair) {
            $parts = explode(' ', $pair);

            if (count($parts) > 2 || $parts[0] === '') {
                return null;
            }

            $value = isset($parts[1]) ? base64_decode($parts[1], strict: true) : '';

            if ($value === false) {
                return null;
            }

            $metadata[$parts[0]] = $value;
        }

        return $metadata;
    }

    /**
     * @param  array<string, string>  $metadata
     */
    protected function formatMetadata(array $metadata): string
    {
        return implode(',', array_map(
            fn (string $key, string $value): string => $value === '' ? $key : $key.' '.base64_encode($value),
            array_keys($metadata),
            $metadata,
        ));
    }

    /**
     * @return array{algorithm: string, hash: string}|false|null Null without the header; false when it's unusable.
     */
    protected function parseChecksum(?string $header): array|false|null
    {
        if ($header === null || $header === '') {
            return null;
        }

        $parts = explode(' ', trim($header));

        if (count($parts) !== 2 || ! in_array(strtolower($parts[0]), self::CHECKSUM_ALGORITHMS, true)) {
            return false;
        }

        $hash = base64_decode($parts[1], strict: true);

        return $hash === false ? false : ['algorithm' => strtolower($parts[0]), 'hash' => $hash];
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    protected function respond(int $status, array $headers = [], string $body = ''): Response
    {
        return response($body, $status, ['Tus-Resumable' => self::VERSION] + $headers);
    }
}
