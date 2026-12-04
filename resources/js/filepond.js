import * as FilePond from 'filepond'
import FilePondPluginFileValidateSize from 'filepond-plugin-file-validate-size'
import FilePondPluginFileValidateType from 'filepond-plugin-file-validate-type'
import FilePondPluginImageExifOrientation from 'filepond-plugin-image-exif-orientation'
import FilePondPluginImagePreview from 'filepond-plugin-image-preview'
import { uploadFile } from './uploader.js'

FilePond.registerPlugin(
    FilePondPluginFileValidateSize,
    FilePondPluginFileValidateType,
    FilePondPluginImageExifOrientation,
    FilePondPluginImagePreview,
)

/**
 * The Alpine component of the TusUpload field with `->filepond()`: FilePond inside Filament's FileUpload wrapper, so
 * the panel's FilePond styles apply, with FilePond's `process` step sending each file through TUS instead of
 * Livewire. `state` is the field's entangled state, `key => stored path`, which gains `key => 'tus:{Upload ID}'` as
 * files finish; files still uploading stay out of it. Like Filament's own field, it tells the surrounding form it is
 * busy while files upload, so the form can't be saved part way.
 */
export default function tusFilePondFormComponent({
    state,
    files,
    endpoint,
    csrfToken,
    chunkSize,
    isMultiple,
    isReorderable,
    isDisabled,
    maxSize,
    acceptedFileTypes,
    prefix,
    labelIdle,
    uploadingMessage,
}) {
    return {
        state,

        error: null,

        pond: null,

        form: null,

        isProcessing: false,

        /** Upload handles by state key, so removing a file can cancel its Upload on the server. */
        uploads: {},

        /** URLs of stored files that FilePond loads to show a preview, by state key. */
        urls: {},

        init() {
            this.form = this.$el.closest('form')

            this.pond = FilePond.create(this.$refs.input, {
                credits: false,
                labelIdle,
                disabled: isDisabled,
                allowMultiple: isMultiple,
                maxFiles: isMultiple ? null : 1,
                allowReorder: isReorderable,
                itemInsertLocation: 'after',
                allowFileSizeValidation: maxSize !== null,
                maxFileSize: maxSize,
                allowFileTypeValidation: acceptedFileTypes.length > 0,
                acceptedFileTypes,
                labelFileProcessingError: (error) => error?.body || 'The upload failed.',
                files: files.map((file) => this.initialFile(file)),
                server: {
                    load: (source, load, error) => this.load(source, load, error),
                    process: (fieldName, file, metadata, load, error, progress, abort) =>
                        this.process(file, load, error, progress, abort),
                    revert: (key, load) => this.forget(key, load, true),
                    remove: (key, load) => this.forget(key, load, false),
                },
            })

            this.pond.on('reorderfiles', () => this.writeState())
            this.pond.on('removefile', () => this.writeState())
            this.pond.on('addfilestart', () => this.processingStarted())
            this.pond.on('processfile', () => this.processingMaybeFinished())
            this.pond.on('processfileabort', () => this.processingMaybeFinished())
            this.pond.on('processfilerevert', () => this.processingMaybeFinished())
            this.pond.on('removefile', () => this.processingMaybeFinished())
            this.pond.on('addfile', () => this.processingMaybeFinished())
        },

        destroy() {
            this.pond?.destroy()
            this.pond = null
        },

        /**
         * A file already in the state. An image with a link is loaded so FilePond can preview it; anything else is shown
         * from its name, size and type alone.
         */
        initialFile(file) {
            if (file.url && file.type?.startsWith('image/')) {
                this.urls[file.key] = file.url

                return { source: file.key, options: { type: 'local' } }
            }

            return {
                source: file.key,
                options: {
                    type: 'local',
                    file: { name: file.name, size: file.size ?? 0, type: file.type ?? '' },
                },
            }
        },

        async load(key, load, error) {
            try {
                const response = await fetch(this.urls[key], { cache: 'no-store' })
                const blob = await response.blob()

                load(blob)
            } catch {
                error('The file could not be loaded.')
            }
        },

        process(file, load, error, progress, abort) {
            const key = crypto.randomUUID()

            this.uploads[key] = uploadFile(file, {
                endpoint,
                csrfToken,
                chunkSize,
                onProgress: (percentage, bytesUploaded, bytesTotal) => progress(true, bytesUploaded, bytesTotal),
                onSuccess: (id) => {
                    this.state = { ...(this.state ?? {}), [key]: `${prefix}${id}` }
                    load(key)
                    this.$nextTick(() => this.writeState())
                },
                onError: (message) => error(message),
            })

            return {
                abort: () => {
                    this.uploads[key]?.abort(true)
                    delete this.uploads[key]
                    abort()
                },
            }
        },

        /**
         * A file taken out of the field. One uploaded since the form opened is cancelled on the server too; a stored
         * one stays on its disk, as with FileUpload.
         */
        forget(key, load, cancelUpload) {
            if (cancelUpload) {
                this.uploads[key]?.abort(true)
            }

            delete this.uploads[key]
            load()
            this.writeState()
        },

        /**
         * Rebuilds the state in FilePond's order, keeping only files that are stored or Complete.
         */
        writeState() {
            if (!this.pond) {
                return
            }

            const current = this.state ?? {}
            const next = {}

            this.pond.getFiles().forEach((file) => {
                if (file.serverId && current[file.serverId] !== undefined) {
                    next[file.serverId] = current[file.serverId]
                }
            })

            this.state = next
        },

        processingStarted() {
            this.error = null

            if (this.isProcessing) {
                return
            }

            this.isProcessing = true
            this.dispatchFormEvent('form-processing-started', { message: uploadingMessage })
        },

        processingMaybeFinished() {
            const busy = this.pond
                .getFiles()
                .some((file) =>
                    [FilePond.FileStatus.PROCESSING, FilePond.FileStatus.PROCESSING_QUEUED, FilePond.FileStatus.LOADING].includes(
                        file.status,
                    ),
                )

            if (busy || !this.isProcessing) {
                return
            }

            this.isProcessing = false
            this.dispatchFormEvent('form-processing-finished')
        },

        dispatchFormEvent(name, detail = {}) {
            this.form?.dispatchEvent(new CustomEvent(name, { composed: true, cancelable: true, detail }))
        },
    }
}
