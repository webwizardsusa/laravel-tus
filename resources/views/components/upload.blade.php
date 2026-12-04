{{--
    A file input that uploads through TUS as soon as files are chosen. Once a file is Complete, a hidden input named
    `{{ $name }}` (or `{{ $name }}[]` when multiple) holds its Upload ID: validate it with the CompleteUpload rule and
    Claim it with Tus::claim(). Needs the script published with `php artisan vendor:publish --tag=tus-assets`.
--}}
@props([
    'profile',
    'name',
    'multiple' => false,
    'accept' => null,
])

<div
    {{ $attributes->except('id')->class('tus-upload') }}
    data-tus-upload
    data-endpoint="{{ route('tus.create', ['profile' => $profile]) }}"
    data-csrf-token="{{ csrf_token() }}"
    data-chunk-size="{{ config('tus.chunk_size') }}"
    data-name="{{ $name }}"
    data-label-remove="{{ __('tus::upload.remove') }}"
    data-label-uploaded="{{ __('tus::upload.uploaded') }}"
    @if ($multiple) data-multiple @endif
>
    <input
        type="file"
        data-tus-input
        @if ($attributes->has('id')) id="{{ $attributes->get('id') }}" @endif
        @if ($multiple) multiple @endif
        @if ($accept) accept="{{ $accept }}" @endif
    />

    <ul class="tus-upload__files" data-tus-files></ul>

    <p class="tus-upload__busy" data-tus-busy-message hidden>{{ __('tus::upload.busy') }}</p>
</div>

@once
    <script type="module" src="{{ asset('vendor/tus/tus.js') }}"></script>
@endonce
