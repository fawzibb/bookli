import { getDocument, GlobalWorkerOptions } from 'pdfjs-dist/legacy/build/pdf.mjs';
import workerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?worker&url';

GlobalWorkerOptions.workerSrc = workerUrl;

const viewer = document.querySelector('#pdf-preview');
const pages = document.querySelector('#pdf-pages');
const status = document.querySelector('#pdf-status');

async function showPreview() {
    const assetRoot = import.meta.env.DEV
        ? new URL('/node_modules/pdfjs-dist/', import.meta.url).href
        : new URL(/* @vite-ignore */ '../pdfjs/', import.meta.url).href;

    const pdf = await getDocument({
        url: viewer.dataset.pdfUrl,
        cMapUrl: assetRoot + 'cmaps/',
        cMapPacked: true,
        standardFontDataUrl: assetRoot + 'standard_fonts/',
        iccUrl: assetRoot + 'iccs/',
        wasmUrl: assetRoot + 'wasm/',
    }).promise;

    for (let pageNumber = 1; pageNumber <= pdf.numPages; pageNumber++) {
        const page = await pdf.getPage(pageNumber);
        const baseViewport = page.getViewport({ scale: 1 });
        const renderWidth = pages.clientWidth * Math.min(window.devicePixelRatio || 1, 2);
        const scale = Math.min(renderWidth / baseViewport.width, 2000 / Math.max(baseViewport.width, baseViewport.height));
        const viewport = page.getViewport({ scale });

        const canvas = document.createElement('canvas');
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', 'PDF page ' + pageNumber);

        await page.render({ canvas, viewport }).promise;
        page.cleanup();
        pages.append(canvas);
        status.hidden = true;
    }
}

function showError(error) {
    console.error('PDF preview failed:', error);
    status.textContent = 'Unable to display this PDF.';
    status.hidden = false;
}

showPreview().catch(showError);
