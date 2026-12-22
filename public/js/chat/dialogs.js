// Modern Bootstrap modal dialogs & toast notifications (zero native prompt/confirm/alert)

import { escapeHtml } from './state.js';

let dialogInstance = null;

function getDialogModal() {
    const el = document.getElementById('appDialogModal');
    if (!el) return null;
    if (!dialogInstance) dialogInstance = new bootstrap.Modal(el);
    return { el, instance: dialogInstance };
}

export function showToast(message, type = 'success') {
    const toastId = 'toast-' + Date.now() + '-' + Math.floor(Math.random() * 1000);
    const toastHtml = `
        <div id="${toastId}" class="toast align-items-center text-white bg-${type} border-0 animate__animated animate__fadeInRight" role="alert" aria-live="assertive" aria-atomic="true" style="position: fixed; top: 20px; right: 20px; z-index: 9999;">
            <div class="d-flex">
                <div class="toast-body">${escapeHtml(message)}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    `;
    $('body').append(toastHtml);
    const $toast = $(`#${toastId}`);
    const bsToast = new bootstrap.Toast($toast[0], { delay: 3200 });
    bsToast.show();
    $toast.on('hidden.bs.toast', () => $toast.remove());
}

export function showConfirmDialog({ title = 'Confirm', message = 'Are you sure?', confirmText = 'Confirm', variant = 'primary' } = {}) {
    return new Promise(resolve => {
        const modal = getDialogModal();
        if (!modal) { resolve(true); return; }
        let settled = false;
        const $el = $(modal.el);
        $('#appDialogTitle').text(title);
        $('#appDialogMessage').text(message).removeClass('d-none');
        $('#appDialogInputWrap').addClass('d-none');
        const $btn = $('#appDialogConfirmBtn');
        $btn.attr('class', `btn btn-sm btn-${variant} rounded-pill px-4`).text(confirmText);

        const cleanup = () => {
            $btn.off('click.appdialog');
            $el.off('hidden.bs.modal.appdialog');
        };

        $btn.one('click.appdialog', () => {
            settled = true; cleanup(); modal.instance.hide(); resolve(true);
        });
        $el.one('hidden.bs.modal.appdialog', () => {
            if (!settled) { cleanup(); resolve(false); }
        });
        modal.instance.show();
    });
}

export function showPromptDialog({ title = 'Input', message = '', label = '', placeholder = '', defaultValue = '', confirmText = 'Save' } = {}) {
    return new Promise(resolve => {
        const modal = getDialogModal();
        if (!modal) { resolve(null); return; }
        let settled = false;
        const $el = $(modal.el);
        $('#appDialogTitle').text(title);
        $('#appDialogMessage').text(message).toggleClass('d-none', !message);
        $('#appDialogInputWrap').removeClass('d-none');
        $('#appDialogInputLabel').text(label).toggleClass('d-none', !label);
        const $input = $('#appDialogInput');
        $input.val(defaultValue).attr('placeholder', placeholder);
        const $btn = $('#appDialogConfirmBtn');
        $btn.attr('class', 'btn btn-sm btn-primary rounded-pill px-4').text(confirmText);

        const submit = () => {
            const val = ($input.val() || '').trim();
            settled = true; cleanup(); modal.instance.hide(); resolve(val !== '' ? val : null);
        };
        const cleanup = () => {
            $btn.off('click.appdialog');
            $input.off('keydown.appdialog');
            $el.off('shown.bs.modal.appdialog hidden.bs.modal.appdialog');
        };

        $btn.on('click.appdialog', submit);
        $input.on('keydown.appdialog', e => {
            if (e.key === 'Enter') { e.preventDefault(); submit(); }
        });
        $el.one('shown.bs.modal.appdialog', () => $input.trigger('focus').select());
        $el.one('hidden.bs.modal.appdialog', () => {
            if (!settled) { cleanup(); resolve(null); }
        });
        modal.instance.show();
    });
}
