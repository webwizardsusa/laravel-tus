import { defineConfig } from 'vite'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const packageRoot = path.dirname(fileURLToPath(import.meta.url))

/**
 * Each mode builds one self-contained ES module into resources/dist/, with tus-js-client bundled in: they are loaded
 * from different places (`vendor:publish --tag=tus-assets` for the Blade one, `filament:assets` for the field), so
 * neither may import a shared chunk.
 *  - `--mode blade`: tus.js, which wires up every `<x-tus::upload>` on the page.
 *  - `--mode field`: tus-upload-field.js, the Alpine component of the Filament TusUpload field.
 *  - `--mode filepond`: tus-upload-filepond.js, its component with `->filepond()`. Kept apart so fields without
 *    FilePond don't download it. Its styles come from Filament's own, as FileUpload's do.
 */
const entries = {
    blade: { file: 'resources/js/blade.js', name: 'tus' },
    field: { file: 'resources/js/field.js', name: 'tus-upload-field' },
    filepond: { file: 'resources/js/filepond.js', name: 'tus-upload-filepond' },
}

export default defineConfig(({ mode }) => {
    const entry = entries[mode]

    if (!entry) {
        throw new Error(`Build with --mode ${Object.keys(entries).join(' or --mode ')}.`)
    }

    return {
        root: packageRoot,
        publicDir: false,
        build: {
            outDir: 'resources/dist',
            emptyOutDir: false,
            minify: true,
            rolldownOptions: {
                output: { minify: true },
            },
            lib: {
                entry: path.resolve(packageRoot, entry.file),
                formats: ['es'],
                fileName: () => `${entry.name}.js`,
            },
        },
    }
})
