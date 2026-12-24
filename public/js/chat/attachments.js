// Multimodal attachments (Ctrl+V image paste, drag/drop images, PDFs & text),
// URL/GitHub context fetcher, Web Search toggle, and live token estimate

import { state, escapeHtml } from './state.js';
import { apiJson } from './api.js';
import { showToast, showPromptDialog } from './dialogs.js';

const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
const MAX_PDF_BYTES   = 10 * 1024 * 1024;

function formatSize(bytes) {
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
}

export function calculateTokens() {
    const text = ($('#chat-input').val() || '').trim();
    let totalChars = text.length;
    state.textAttachments.forEach(f => { totalChars += (f.content || '').length; });

    if (totalChars === 0 && state.mediaAttachments.length === 0) {
        $('#token-estimate-container').addClass('d-none');
        return;
    }
    $('#token-estimate-container').removeClass('d-none');
    const estimatedTokens = Math.ceil(totalChars / 4) + (state.mediaAttachments.length * 256);
    const estimatedCost = (estimatedTokens / 1000) * 0.0025;
    const costStr = (estimatedCost < 0.0001 && estimatedCost > 0) ? '< 0.0001' : estimatedCost.toFixed(4);
    $('#token-count-val').text(estimatedTokens.toLocaleString());
    $('#token-cost-val').text(`~$${costStr}`);
}

export function clearAllAttachments() {
    state.textAttachments = [];
    state.mediaAttachments = [];
    $('#file-preview-area').empty();
    calculateTokens();
}

export function collectFileContextText() {
    return state.textAttachments.map(f => `=== ${f.name} ===\n${f.content || ''}`).join('\n\n');
}

export function collectMediaAttachments() {
    return state.mediaAttachments.map(m => ({
        name: m.name,
        mime_type: m.mime_type,
        data_base64: m.data_base64,
    }));
}

function addChip({ iconHtml, title, subtitle, thumbUrl = null, onRemove }) {
    const safeThumb = (typeof thumbUrl === 'string' && thumbUrl.startsWith('data:image/')) ? thumbUrl : null;
    const thumb = safeThumb
        ? '<img class="chip-thumb rounded-2 me-2 object-fit-cover flex-shrink-0" style="width:38px;height:38px;">'
        : `<span class="badge bg-primary px-2 py-2 rounded-3 me-2 shadow-sm d-flex align-items-center justify-content-center flex-shrink-0" style="width:38px;height:38px;">${iconHtml}</span>`;

    const $chip = $(`
        <div class="card d-inline-flex flex-row align-items-center p-2 me-2 mb-2 shadow-sm border border-secondary border-opacity-25 bg-body-tertiary" style="border-radius: 12px; max-width: 270px;">
            ${thumb}
            <div class="d-flex flex-column me-3 overflow-hidden text-nowrap">
                <span class="text-truncate fw-semibold" style="font-size: 0.82rem;" title="${escapeHtml(title)}">${escapeHtml(title)}</span>
                <small class="text-muted text-truncate" style="font-size: 0.72rem;">${escapeHtml(subtitle)}</small>
            </div>
            <button type="button" class="btn-close ms-auto chip-remove" aria-label="Remove" style="font-size: 0.65rem;"></button>
        </div>
    `);
    if (safeThumb) {
        $chip.find('img.chip-thumb').attr('src', safeThumb);
    }
    $chip.find('.chip-remove').on('click', () => {
        onRemove();
        calculateTokens();
        $chip.remove();
    });
    $('#file-preview-area').append($chip);
}

export function handleFiles(fileList) {
    Array.from(fileList || []).forEach(file => {
        const mime = (file.type || '').toLowerCase();
        const isImage = mime.startsWith('image/');
        const isPdf = mime === 'application/pdf' || /\.pdf$/i.test(file.name);
        const isText = mime.startsWith('text/') || /\.(js|ts|tsx|jsx|py|php|css|html|md|json|csv|sql|yaml|yml|xml|sh|go|rs|java|kt)$/i.test(file.name);

        if (isImage) {
            if (file.size > MAX_IMAGE_BYTES) { showToast(`${file.name} exceeds 5 MB image limit.`, 'warning'); return; }
            const reader = new FileReader();
            reader.onload = e => {
                const dataUrl = String(e.target.result || '');
                const b64 = dataUrl.includes(',') ? dataUrl.split(',')[1] : '';
                const item = { name: file.name || 'pasted-image.png', mime_type: mime || 'image/png', data_base64: b64, previewUrl: dataUrl };
                state.mediaAttachments.push(item);
                addChip({
                    iconHtml: '<i class="fa-solid fa-image"></i>',
                    title: item.name,
                    subtitle: `Image · ${formatSize(file.size)}`,
                    thumbUrl: dataUrl,
                    onRemove: () => { state.mediaAttachments = state.mediaAttachments.filter(x => x !== item); },
                });
                calculateTokens();
            };
            reader.readAsDataURL(file);
            return;
        }

        if (isPdf) {
            if (file.size > MAX_PDF_BYTES) { showToast(`${file.name} exceeds 10 MB PDF limit.`, 'warning'); return; }
            const reader = new FileReader();
            reader.onload = e => {
                const dataUrl = String(e.target.result || '');
                const b64 = dataUrl.includes(',') ? dataUrl.split(',')[1] : '';
                const item = { name: file.name, mime_type: 'application/pdf', data_base64: b64, previewUrl: null };
                state.mediaAttachments.push(item);
                addChip({
                    iconHtml: '<i class="fa-solid fa-file-pdf"></i>',
                    title: item.name,
                    subtitle: `PDF · ${formatSize(file.size)}`,
                    onRemove: () => { state.mediaAttachments = state.mediaAttachments.filter(x => x !== item); },
                });
                calculateTokens();
            };
            reader.readAsDataURL(file);
            return;
        }

        if (isText) {
            const reader = new FileReader();
            reader.onload = e => {
                const item = { name: file.name, content: String(e.target.result || ''), type: 'file' };
                state.textAttachments.push(item);
                addChip({
                    iconHtml: escapeHtml((file.name.split('.').pop() || 'TXT').toUpperCase().slice(0, 4)),
                    title: file.name,
                    subtitle: formatSize(file.size),
                    onRemove: () => { state.textAttachments = state.textAttachments.filter(x => x !== item); },
                });
                calculateTokens();
            };
            reader.readAsText(file);
            return;
        }

        showToast(`Unsupported binary file: ${file.name}`, 'warning');
    });
}

function syncWebSearchButton() {
    const $btn = $('#web-search-toggle-btn');
    $btn.toggleClass('text-info active-tool-btn', state.webSearchEnabled);
    $btn.attr('title', state.webSearchEnabled
        ? 'Web Search Grounding: ON (click to disable)'
        : 'Web Search Grounding: OFF (click to enable)');
}

export function initAttachments() {
    syncWebSearchButton();

    $('#upload-btn').on('click', () => $('#file-upload-input').trigger('click'));
    $('#file-upload-input').on('change', function (e) {
        handleFiles(e.target.files);
        $(this).val('');
    });

    // Drag & Drop on input wrapper
    const $wrap = $('#input-wrapper');
    $wrap.on('dragover', e => { e.preventDefault(); $wrap.addClass('dragover'); });
    $wrap.on('dragleave drop', e => { e.preventDefault(); $wrap.removeClass('dragover'); });
    $wrap.on('drop', e => handleFiles(e.originalEvent.dataTransfer.files));

    // Ctrl+V Screenshot / Image Paste directly into composer
    $('#chat-input').on('paste', e => {
        const items = e.originalEvent?.clipboardData?.items;
        if (!items) return;
        const pastedFiles = [];
        for (const item of items) {
            if (item.kind === 'file' && (item.type.startsWith('image/') || item.type === 'application/pdf')) {
                const f = item.getAsFile();
                if (f) pastedFiles.push(f);
            }
        }
        if (pastedFiles.length > 0) {
            e.preventDefault();
            handleFiles(pastedFiles);
            showToast(`Attached ${pastedFiles.length} pasted media file${pastedFiles.length > 1 ? 's' : ''}.`, 'info');
        }
    });

    // URL / GitHub Context Fetcher
    $('#attach-url-btn').on('click', async () => {
        const url = await showPromptDialog({
            title: 'Attach URL or GitHub Context',
            label: 'Public webpage, GitHub file, or GitHub PR URL',
            placeholder: 'https://github.com/owner/repo/pull/42',
            confirmText: 'Fetch & Attach',
        });
        if (!url) return;
        const $btn = $('#attach-url-btn');
        const orig = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa-solid fa-circle-notch fa-spin"></i>');
        try {
            const res = await apiJson('/api/v1/context/fetch', { method: 'POST', body: { url } });
            const item = { name: `URL: ${res.title || url}`, content: `Source: ${res.url}\n\n${res.content}`, type: 'url' };
            state.textAttachments.push(item);
            addChip({
                iconHtml: '<i class="fa-solid fa-link"></i>',
                title: res.title || url,
                subtitle: `${Math.ceil((res.content || '').length / 4).toLocaleString()} tok${res.truncated ? ' (trimmed)' : ''}`,
                onRemove: () => { state.textAttachments = state.textAttachments.filter(x => x !== item); },
            });
            calculateTokens();
            showToast('URL context attached.', 'success');
        } catch (err) {
            showToast(err.message || 'Failed to fetch URL.', 'danger');
        } finally {
            $btn.prop('disabled', false).html(orig);
        }
    });

    // Web Search Grounding toggle
    $('#web-search-toggle-btn').on('click', () => {
        state.webSearchEnabled = !state.webSearchEnabled;
        localStorage.setItem('mc-web-search', state.webSearchEnabled ? '1' : '0');
        syncWebSearchButton();
        showToast(`Web Search Grounding ${state.webSearchEnabled ? 'ON' : 'OFF'}`, 'info');
    });
}
