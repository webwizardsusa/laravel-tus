@php
    use Filament\Support\Facades\FilamentAsset;

    $statePath = $getStatePath();
    $isDisabled = $isDisabled();
    $isMultiple = $isMultiple();
    $isReorderable = $isReorderable();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @if ($isFilePond())
    {{-- FilePond, inside Filament's FileUpload wrapper so the panel's own FilePond styles apply. --}}
    <div
        x-load
        x-load-src="{{ FilamentAsset::getAlpineComponentSrc('tus-upload-filepond', 'webwizardsusa/laravel-tus') }}"
        x-data="tusFilePondFormComponent({
            state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$statePath}')") }},
            files: @js($getFilesForDisplay()),
            endpoint: @js($getEndpoint()),
            csrfToken: @js(csrf_token()),
            chunkSize: @js((int) config('tus.chunk_size')),
            isMultiple: @js($isMultiple),
            isReorderable: @js($isReorderable),
            isDisabled: @js($isDisabled),
            maxSize: @js($getMaxSize()),
            acceptedFileTypes: @js($getAcceptedFileTypes()),
            prefix: @js(\Webwizardsusa\Tus\Filament\Forms\Components\TusUpload::PENDING_PREFIX),
            labelIdle: @js(__('tus::upload.drop')),
            uploadingMessage: @js(__('filament::components/button.messages.uploading_file')),
        })"
        wire:ignore
        wire:key="{{ $getLivewireKey() }}.filepond.{{ substr(md5(serialize([$isDisabled, $isMultiple, $isReorderable])), 0, 64) }}"
        {{ $getExtraAttributeBag()->class(['fi-fo-file-upload fi-fo-tus-upload-filepond']) }}
    >
        <div class="fi-fo-file-upload-input-ctn">
            <input
                x-ref="input"
                type="file"
                id="{{ $getId() }}"
                @if ($isMultiple) multiple @endif
                @if ($isDisabled) disabled @endif
            />
        </div>

        <div x-show="error" x-text="error" x-cloak role="alert" class="fi-fo-file-upload-error-message"></div>
    </div>
    @else
    <div
        x-load
        x-load-src="{{ FilamentAsset::getAlpineComponentSrc('tus-upload', 'webwizardsusa/laravel-tus') }}"
        x-data="tusUploadFormComponent({
            state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$statePath}')") }},
            files: @js($getFilesForDisplay()),
            endpoint: @js($getEndpoint()),
            csrfToken: @js(csrf_token()),
            chunkSize: @js((int) config('tus.chunk_size')),
            isMultiple: @js($isMultiple),
            prefix: @js(\Webwizardsusa\Tus\Filament\Forms\Components\TusUpload::PENDING_PREFIX),
        })"
        wire:ignore
        wire:key="{{ $getLivewireKey() }}.{{ substr(md5(serialize([$isDisabled, $isMultiple, $isReorderable])), 0, 64) }}"
        {{ $getExtraAttributeBag()->class(['fi-fo-tus-upload']) }}
    >
        <ul class="fi-fo-tus-upload-files" x-show="files.length">
            <template x-for="(file, index) in files" x-bind:key="file.key">
                <li class="fi-fo-tus-upload-file">
                    <div class="fi-fo-tus-upload-file-details">
                        <template x-if="file.url">
                            <a x-bind:href="file.url" target="_blank" class="fi-fo-tus-upload-file-name fi-link" x-text="file.name"></a>
                        </template>
                        <template x-if="! file.url">
                            <span class="fi-fo-tus-upload-file-name" x-text="file.name"></span>
                        </template>

                        <template x-if="file.uploading">
                            <progress class="fi-fo-tus-upload-progress" max="100" x-bind:value="file.progress"></progress>
                        </template>

                        <span
                            x-show="file.error || file.uploading"
                            class="fi-fo-tus-upload-status"
                            x-bind:class="{ 'fi-fo-tus-upload-status-error': file.error }"
                            x-text="file.error ?? (file.progress + '%')"
                            aria-live="polite"
                        ></span>
                    </div>

                    @if ($isReorderable && ! $isDisabled)
                        <x-filament::icon-button
                            icon="heroicon-m-arrow-up"
                            color="gray"
                            size="sm"
                            :label="__('tus::upload.move_up')"
                            x-on:click="move(index, -1)"
                            x-bind:disabled="index === 0"
                        />
                        <x-filament::icon-button
                            icon="heroicon-m-arrow-down"
                            color="gray"
                            size="sm"
                            :label="__('tus::upload.move_down')"
                            x-on:click="move(index, 1)"
                            x-bind:disabled="index === files.length - 1"
                        />
                    @endif

                    @unless ($isDisabled)
                        <x-filament::icon-button
                            icon="heroicon-m-x-mark"
                            color="danger"
                            size="sm"
                            :label="__('tus::upload.remove')"
                            x-on:click="remove(file)"
                        />
                    @endunless
                </li>
            </template>
        </ul>

        @unless ($isDisabled)
            <label
                x-show="isMultiple || ! files.length"
                class="fi-fo-tus-upload-dropzone"
            >
                <input
                    type="file"
                    class="fi-fo-tus-upload-input"
                    id="{{ $getId() }}"
                    x-on:change="choose($event.target)"
                    @if ($isMultiple) multiple @endif
                    @if ($accept = $getAcceptAttribute()) accept="{{ $accept }}" @endif
                />
                {{ __('tus::upload.choose') }}
            </label>
        @endunless
    </div>
    @endif
</x-dynamic-component>
