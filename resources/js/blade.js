import { formatBytes, uploadFile } from './uploader.js'

/**
 * Wires up each `<x-tus::upload>` on the page. A chosen file is uploaded straight away; once it is Complete, a hidden
 * input named after the field carries its Upload ID to the form. While any file is still uploading, the form won't
 * submit. Call `window.TusUploads.init()` after adding components to the page later.
 */
function init(root = document) {
    root.querySelectorAll('[data-tus-upload]:not([data-tus-ready])').forEach(setUp)
}

function setUp(element) {
    element.dataset.tusReady = ''

    const config = {
        endpoint: element.dataset.endpoint,
        csrfToken: element.dataset.csrfToken,
        chunkSize: Number(element.dataset.chunkSize) || undefined,
        name: element.dataset.name,
        multiple: element.hasAttribute('data-multiple'),
        labelRemove: element.dataset.labelRemove || 'Remove',
        labelUploaded: element.dataset.labelUploaded || 'Uploaded',
    }
    const input = element.querySelector('[data-tus-input]')
    const list = element.querySelector('[data-tus-files]')
    const entries = new Set()

    input.addEventListener('change', () => {
        if (!config.multiple) {
            entries.forEach((entry) => entry.remove())
        }

        Array.from(input.files).forEach((file) => entries.add(addEntry(file)))
        input.value = ''
    })

    element.closest('form')?.addEventListener('submit', (event) => {
        if ([...entries].some((entry) => entry.isBusy())) {
            event.preventDefault()
            element.dispatchEvent(new CustomEvent('tus:busy', { bubbles: true }))
            element.querySelector('[data-tus-busy-message]')?.removeAttribute('hidden')
        }
    })

    function addEntry(file) {
        const item = document.createElement('li')
        item.className = 'tus-upload__file'
        item.innerHTML = `
            <span class="tus-upload__name"></span>
            <progress class="tus-upload__progress" max="100" value="0"></progress>
            <span class="tus-upload__status" aria-live="polite"></span>
            <button type="button" class="tus-upload__remove"></button>`
        item.querySelector('.tus-upload__name').textContent = `${file.name} (${formatBytes(file.size)})`
        item.querySelector('.tus-upload__remove').textContent = config.labelRemove

        const progress = item.querySelector('progress')
        const status = item.querySelector('.tus-upload__status')
        let busy = true

        const upload = uploadFile(file, {
            endpoint: config.endpoint,
            csrfToken: config.csrfToken,
            chunkSize: config.chunkSize,
            onProgress(percentage) {
                progress.value = percentage
                status.textContent = `${percentage}%`
            },
            onSuccess(id) {
                busy = false
                progress.value = 100
                status.textContent = config.labelUploaded

                const hidden = document.createElement('input')
                hidden.type = 'hidden'
                hidden.name = config.multiple ? `${config.name}[]` : config.name
                hidden.value = id
                item.append(hidden)
            },
            onError(message) {
                busy = false
                item.classList.add('tus-upload__file--failed')
                status.textContent = message
            },
        })

        const entry = {
            isBusy: () => busy,
            remove() {
                upload.abort(true)
                item.remove()
                entries.delete(entry)
            },
        }

        item.querySelector('button').addEventListener('click', () => entry.remove())
        list.append(item)

        return entry
    }
}

window.TusUploads = { init }

init()
