import { uploadFile } from './uploader.js'

/**
 * The Alpine component of the Filament TusUpload field. `state` is the field's entangled state: an object of
 * `key => stored path` that this adds `key => 'tus:{Upload ID}'` entries to as files finish. Files still uploading
 * live only in `files`, so the form never saves an Upload that isn't Complete.
 */
export default function tusUploadFormComponent({ state, files, endpoint, csrfToken, chunkSize, isMultiple, prefix }) {
    return {
        state,

        files,

        isMultiple,

        init() {
            this.$el.addEventListener('dragover', (event) => {
                event.preventDefault()
                this.$el.querySelector('.fi-fo-tus-upload-dropzone')?.classList.add('fi-dragging')
            })
            this.$el.addEventListener('dragleave', () => {
                this.$el.querySelector('.fi-fo-tus-upload-dropzone')?.classList.remove('fi-dragging')
            })
            this.$el.addEventListener('drop', (event) => {
                event.preventDefault()
                this.$el.querySelector('.fi-fo-tus-upload-dropzone')?.classList.remove('fi-dragging')
                this.add(Array.from(event.dataTransfer?.files ?? []))
            })
        },

        choose(input) {
            this.add(Array.from(input.files))
            input.value = ''
        },

        add(chosen) {
            if (!isMultiple) {
                chosen = chosen.slice(0, 1)
                this.files.forEach((file) => this.remove(file))
            }

            chosen.forEach((file) => this.upload(file))
        },

        upload(file) {
            const entry = {
                key: crypto.randomUUID(),
                name: file.name,
                url: null,
                pending: true,
                uploading: true,
                progress: 0,
                error: null,
                handle: null,
            }

            this.files.push(entry)
            // Alpine wraps the pushed object in a reactive proxy: update that one, not `entry`.
            const tracked = this.files[this.files.length - 1]

            tracked.handle = uploadFile(file, {
                endpoint,
                csrfToken,
                chunkSize,
                onProgress: (percentage) => {
                    tracked.progress = percentage
                },
                onSuccess: (id) => {
                    tracked.uploading = false
                    tracked.progress = 100
                    this.writeState({ [tracked.key]: `${prefix}${id}` })
                },
                onError: (message) => {
                    tracked.uploading = false
                    tracked.error = message
                },
            })
        },

        remove(file) {
            if (file.pending) {
                file.handle?.abort(true)
            }

            this.files = this.files.filter((candidate) => candidate.key !== file.key)
            this.writeState()
        },

        move(index, offset) {
            const target = index + offset

            if (target < 0 || target >= this.files.length) {
                return
            }

            const reordered = [...this.files]
            ;[reordered[index], reordered[target]] = [reordered[target], reordered[index]]
            this.files = reordered
            this.writeState()
        },

        /**
         * Rebuilds the state in the order of `files`, keeping only files that are stored or Complete.
         */
        writeState(added = {}) {
            const current = { ...(this.state ?? {}), ...added }
            const next = {}

            this.files.forEach((file) => {
                if (current[file.key] !== undefined) {
                    next[file.key] = current[file.key]
                }
            })

            this.state = next
        },
    }
}
