import { Upload } from 'tus-js-client'

/**
 * Sends one file to a TUS endpoint, resuming an earlier attempt at the same file (found by tus-js-client's
 * fingerprint in localStorage) when there is one, so a dropped connection or a page reload picks up where it left
 * off. Resolves the Upload's ID through `onSuccess`.
 *
 * @param {File} file
 * @param {{
 *   endpoint: string,
 *   csrfToken?: string,
 *   chunkSize?: number,
 *   onProgress?: (percentage: number, bytesUploaded: number, bytesTotal: number) => void,
 *   onSuccess?: (id: string) => void,
 *   onError?: (message: string) => void,
 * }} options
 * @returns {{ abort: (cancel?: boolean) => Promise<void> }}
 */
export function uploadFile(file, options) {
    const upload = new Upload(file, {
        endpoint: options.endpoint,
        chunkSize: options.chunkSize || Infinity,
        retryDelays: [0, 1000, 3000, 5000, 10000],
        metadata: {
            filename: file.name,
            filetype: file.type,
        },
        headers: options.csrfToken ? { 'X-CSRF-TOKEN': options.csrfToken } : {},
        onProgress(bytesUploaded, bytesTotal) {
            const percentage = bytesTotal === 0 ? 100 : Math.round((bytesUploaded / bytesTotal) * 100)

            options.onProgress?.(percentage, bytesUploaded, bytesTotal)
        },
        onSuccess() {
            options.onSuccess?.(upload.url.split('/').pop())
        },
        onError(error) {
            options.onError?.(describeError(error))
        },
    })

    upload.findPreviousUploads().then((previousUploads) => {
        if (previousUploads.length > 0) {
            upload.resumeFromPreviousUpload(previousUploads[0])
        }

        upload.start()
    })

    return {
        abort: (cancel = false) => upload.abort(cancel),
    }
}

/**
 * The server's reason when it gave one (422 rejections send JSON, other refusals plain text), else a generic one.
 */
function describeError(error) {
    const response = error.originalResponse

    if (!response) {
        return 'The upload failed. Check your connection and try again.'
    }

    const body = response.getBody() || ''

    try {
        return JSON.parse(body).message || body
    } catch {
        return body || `The upload failed (${response.getStatus()}).`
    }
}

export function formatBytes(bytes) {
    const units = ['B', 'KB', 'MB', 'GB', 'TB']
    let size = bytes
    let unit = 0

    while (size >= 1024 && unit < units.length - 1) {
        size /= 1024
        unit++
    }

    return `${size.toFixed(unit === 0 ? 0 : 1)} ${units[unit]}`
}
