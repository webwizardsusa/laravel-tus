<?php

namespace Webwizardsusa\Tus\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Webwizardsusa\Tus\Models\Upload;
use Webwizardsusa\Tus\Tus;

/**
 * Passes for the ID of a Complete, unexpired Upload owned by the current user or session, optionally under a given
 * Upload Profile. Validate with it before Claiming an ID a request sent.
 */
class CompleteUpload implements ValidationRule
{
    public function __construct(protected ?string $profile = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $upload = is_string($value) ? Upload::query()->find($value) : null;

        $owned = $upload !== null
            && $upload->owner === app(Tus::class)->ownerFor(request())
            && ($this->profile === null || $upload->profile === $this->profile);

        if (! $owned) {
            $fail('tus::validation.missing')->translate();

            return;
        }

        if ($upload->isExpired()) {
            $fail('tus::validation.expired')->translate();

            return;
        }

        if ($upload->isRejected()) {
            $fail('tus::validation.rejected')->translate();

            return;
        }

        if (! $upload->isComplete()) {
            $fail('tus::validation.incomplete')->translate();
        }
    }
}
