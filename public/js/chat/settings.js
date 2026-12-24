// Settings Modal: Models & Discovery, Quick Slot Toggles, Personas, Prompt Library,
// Usage & Cost Dashboard, Web Search Config, and Profile Management

import { state, escapeHtml } from './state.js';
import { apiJson, apiForm } from './api.js';
import { showToast, showConfirmDialog } from './dialogs.js';

function populateModelSelect($select, models, selectedValue) {
    $select.empty().append('<option value="">-- Select Model --</option>');
    const seen = new Set();
    (Array.isArray(models) ? models : []).forEach(name => {
        if (!name || seen.has(name)) return;
        seen.add(name);
        $select.append($('<option>').val(name).text(name));
    });
    if (selectedValue && !seen.has(selectedValue)) {
        $select.append($('<option>').val(selectedValue).text(selectedValue + ' (custom)'));
    }
    if (selectedValue) $select.val(selectedValue);
}

export function renderActiveModelsUI() {
    const data = state.activeChatModels;
    const $primary = $('#active-primary-models').empty();
    const $master = $('#active-master-model').empty();
    if (!data) return;

    let hasReady = false;
    const pillColors = ['#3b82f6', '#10b981', '#f59e0b', '#06b6d4', '#8b5cf6', '#ec4899'];

    for (let i = 1; i <= 6; i++) {
        const s = data[i];
        const configured = s && (s.is_configured || (s.model_name && (s.has_key || s.provider === 'custom')));
        if (!configured) continue;
        hasReady = true;
        const enabled = s.is_enabled !== false;
        const color = (window.mcProviderMeta && window.mcProviderMeta[s.provider]?.bg) || pillColors[i - 1];
        $primary.append(`
            <button type="button" class="btn btn-sm rounded-pill px-3 fw-semibold slot-toggle-pill ${enabled ? 'slot-pill-active' : 'slot-pill-muted'}"
                    data-slot="${i}" title="${enabled ? 'Click to mute slot' : 'Muted — click to enable'}" style="--slot-accent:${color};">
                <span class="slot-dot me-1" style="background:${color};"></span>
                <span class="slot-pill-name">${escapeHtml(s.model_name)}</span>
                <i class="${enabled ? 'fa-solid fa-circle-check text-success' : 'fa-solid fa-volume-xmark text-muted'} ms-1 small"></i>
            </button>
        `);
    }

    if (!hasReady) {
        $primary.append('<button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold active-model-btn" data-bs-toggle="modal" data-bs-target="#settingsModal"><i class="fa-solid fa-triangle-exclamation me-1 pe-none"></i> Configure Models to Start</button>');
    } else {
        $primary.append('<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 active-model-btn" data-bs-toggle="modal" data-bs-target="#settingsModal" title="Configure Models & Tuning"><i class="fa-solid fa-sliders pe-none"></i></button>');
    }

    const m = data[7];
    const masterConfigured = m && (m.is_configured || (m.model_name && (m.has_key || m.provider === 'custom')));
    if (masterConfigured) {
        const enabled = m.is_enabled !== false;
        $master.append(`
            <button type="button" class="btn btn-sm rounded-pill px-3 fw-semibold slot-toggle-pill ${enabled ? 'slot-pill-master-active' : 'slot-pill-muted'}"
                    data-slot="7" title="${enabled ? 'Master Evaluator ON — click to pause' : 'Master Evaluator OFF — click to enable'}" style="font-size:0.76rem;">
                <i class="${enabled ? 'fa-solid fa-star text-warning' : 'fa-regular fa-star text-muted'} me-1"></i>
                <span>Master: ${escapeHtml(m.model_name)}</span>
                <span class="badge ${enabled ? 'bg-warning text-dark' : 'bg-secondary'} ms-1" style="font-size:0.62rem;">${enabled ? 'ON' : 'OFF'}</span>
            </button>
        `);
    }
}

export async function loadModelSettings() {
    try {
        const data = await apiJson('/api/v1/settings');
        Object.entries(data).forEach(([slotKey, s]) => {
            const slot = parseInt(slotKey, 10);
            $(`#model_provider_${slot}`).val(s.provider || '').trigger('change');
            const curated = (s.provider && window.mcModelOptions && window.mcModelOptions[s.provider]) ? window.mcModelOptions[s.provider] : [];
            const merged = (Array.isArray(s.cached_models) && s.cached_models.length) ? [...s.cached_models, ...curated] : curated;
            populateModelSelect($(`#model_name_${slot}`), merged, s.model_name || '');
            $(`#model_custom_id_${slot}`).val('');
            $(`#model_baseurl_${slot}`).val(s.base_url || (s.provider === 'custom' ? 'http://localhost:11434/v1' : ''));
            $(`#model_history_limit_${slot}`).val(s.history_limit != null ? s.history_limit : '');
            $(`#model_temperature_${slot}`).val(s.temperature != null ? s.temperature : '');
            $(`#model_max_tokens_${slot}`).val(s.max_tokens != null ? s.max_tokens : '');
            $(`#model_reasoning_effort_${slot}`).val(s.reasoning_effort || '');
            $(`#model_input_cost_${slot}`).val(s.input_cost_per_1m != null ? s.input_cost_per_1m : '');
            $(`#model_output_cost_${slot}`).val(s.output_cost_per_1m != null ? s.output_cost_per_1m : '');

            const $status = $(`#model_status_${slot}`);
            if (s.has_key) $status.html('<i class="fa-solid fa-key me-1 text-success"></i>Key saved <span class="text-muted">' + escapeHtml(s.api_key || '') + '</span>');
            else if (s.provider === 'custom' && s.model_name) $status.html('<i class="fa-solid fa-server me-1 text-info"></i>Local / Custom endpoint ready');
            else $status.text('');
        });
        state.activeChatModels = data;
        renderActiveModelsUI();
    } catch { /* ignore initial load error */ }
}

export async function loadPersonas() {
    try {
        const data = await apiJson('/api/v1/personas');
        state.allPersonas = Array.isArray(data) ? data : [];
        const $list = $('#personas-list-container').empty();
        const $dropdown = $('#persona-list-dropdown');
        $dropdown.find('li:gt(1)').remove();

        if (!state.allPersonas.length) {
            $list.append('<div class="text-center py-3 text-muted small">No custom personas yet.</div>');
        } else {
            state.allPersonas.forEach(p => {
                const isDef = p.is_default == 1;
                if (isDef && state.activePersonaId === 0 && !state.currentConversationId) {
                    state.activePersonaId = p.id;
                    $('#current-persona-name').text(p.name);
                }
                $list.append(`
                    <div class="persona-item d-flex align-items-center justify-content-between p-2 mb-2 border border-secondary border-opacity-10 rounded bg-black bg-opacity-10 shadow-sm">
                        <div class="flex-grow-1 min-width-0 pe-2">
                            <div class="fw-semibold small text-truncate">${escapeHtml(p.name)} ${isDef ? '<span class="badge bg-primary">Default</span>' : ''}</div>
                            <div class="text-muted small text-truncate" style="font-size:0.7rem;">${escapeHtml(p.instructions)}</div>
                        </div>
                        <div class="d-flex gap-1">
                            <button class="btn btn-sm btn-outline-primary edit-persona-btn p-1 px-2" data-id="${p.id}" data-name="${escapeHtml(p.name)}" data-instructions="${escapeHtml(p.instructions)}" data-default="${p.is_default}"><i class="fa-solid fa-pen"></i></button>
                            <button class="btn btn-sm btn-outline-danger delete-persona-btn p-1 px-2" data-id="${p.id}"><i class="fa-solid fa-trash-can"></i></button>
                        </div>
                    </div>
                `);
                $dropdown.append(`<li><a class="dropdown-item persona-select-item d-flex justify-content-between align-items-center py-2" href="#" data-id="${p.id}" data-name="${escapeHtml(p.name)}">${escapeHtml(p.name)}${p.id == state.activePersonaId ? '<i class="fa-solid fa-check text-success ms-2"></i>' : ''}</a></li>`);
            });
        }
        $dropdown.prepend(`<li><a class="dropdown-item persona-select-item" href="#" data-id="0" data-name="Default Assistant">Default Assistant ${state.activePersonaId == 0 ? '<i class="fa-solid fa-check text-success ms-2"></i>' : ''}</a></li>`);
    } catch { /* ignore */ }
}

export async function loadPromptTemplates() {
    try {
        const data = await apiJson('/api/v1/prompts');
        state.customPrompts = Array.isArray(data) ? data : [];
        const $list = $('#prompts-list-container').empty();
        if (!state.customPrompts.length) {
            $list.append('<div class="text-center py-3 text-muted small">No custom templates yet. Built-in templates (/review, /refactor, /tests, /fix, /explain, /optimize, /docs) are always available.</div>');
            return;
        }
        state.customPrompts.forEach(t => {
            $list.append(`
                <div class="d-flex align-items-center justify-content-between p-2 mb-2 border border-themed rounded-3 bg-black bg-opacity-10">
                    <div class="flex-grow-1 min-width-0 pe-2">
                        <div class="fw-semibold small text-truncate"><code class="text-primary">/${escapeHtml(t.slug)}</code> · ${escapeHtml(t.title)}</div>
                        <div class="text-muted small text-truncate" style="font-size:0.72rem;">${escapeHtml(t.content)}</div>
                    </div>
                    <div class="d-flex gap-1">
                        <button class="btn btn-sm btn-outline-primary edit-prompt-btn p-1 px-2" data-id="${t.id}" data-slug="${escapeHtml(t.slug)}" data-title="${escapeHtml(t.title)}" data-content="${escapeHtml(t.content)}"><i class="fa-solid fa-pen"></i></button>
                        <button class="btn btn-sm btn-outline-danger delete-prompt-btn p-1 px-2" data-id="${t.id}"><i class="fa-solid fa-trash-can"></i></button>
                    </div>
                </div>
            `);
        });
    } catch { /* ignore if migration not yet run */ }
}

export async function loadUsageDashboard(days = 30) {
    const $body = $('#usage-dashboard-body').html('<div class="text-center py-4 text-muted"><i class="fa-solid fa-circle-notch fa-spin me-2"></i>Loading usage telemetry...</div>');
    try {
        const res = await apiJson(`/api/v1/usage?days=${days}`);
        const pc = res.pricing_catalog || {};
        $('#pricing-sync-meta').text(pc.count > 0
            ? `Live pricing synced (${pc.count} models · ${pc.synced_at || 'cached'}).`
            : 'Click "Sync Live Pricing" to load live model rates.');
        const t = res.totals || {};
        const totalTok = (Number(t.prompt_tokens) || 0) + (Number(t.completion_tokens) || 0);
        const totalCost = Number(t.total_cost_usd) || 0;
        const avgSec = ((Number(t.avg_latency_ms) || 0) / 1000).toFixed(2);
        const rows = (res.by_model || []).map(r => {
            const tok = (Number(r.prompt_tokens) || 0) + (Number(r.completion_tokens) || 0);
            const cost = Number(r.cost_usd) || 0;
            return `<tr>
                <td class="fw-semibold">${escapeHtml(r.model_name || 'Unknown')}</td>
                <td><span class="badge bg-secondary bg-opacity-25 text-themed">${escapeHtml(r.provider || '—')}</span></td>
                <td class="text-end">${Number(r.replies || 0).toLocaleString()}</td>
                <td class="text-end">${tok.toLocaleString()}</td>
                <td class="text-end">${((Number(r.avg_latency_ms) || 0) / 1000).toFixed(1)}s</td>
                <td class="text-end fw-semibold">$${cost.toFixed(4)}</td>
            </tr>`;
        }).join('');

        $body.html(`
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3"><div class="p-3 rounded-3 border border-themed bg-themed"><div class="small text-muted">Total Replies</div><div class="fs-5 fw-bold">${Number(t.replies || 0).toLocaleString()}</div></div></div>
                <div class="col-6 col-md-3"><div class="p-3 rounded-3 border border-themed bg-themed"><div class="small text-muted">Total Tokens</div><div class="fs-5 fw-bold">${totalTok.toLocaleString()}</div></div></div>
                <div class="col-6 col-md-3"><div class="p-3 rounded-3 border border-themed bg-themed"><div class="small text-muted">Avg Latency</div><div class="fs-5 fw-bold">${avgSec}s</div></div></div>
                <div class="col-6 col-md-3"><div class="p-3 rounded-3 border border-themed bg-themed"><div class="small text-muted">Est. Spend</div><div class="fs-5 fw-bold text-success">$${totalCost.toFixed(4)}</div></div></div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle text-themed">
                    <thead><tr class="text-muted small"><th>Model</th><th>Provider</th><th class="text-end">Replies</th><th class="text-end">Tokens</th><th class="text-end">Avg Speed</th><th class="text-end">Est. Cost</th></tr></thead>
                    <tbody>${rows || '<tr><td colspan="6" class="text-center text-muted py-3">No telemetry recorded yet.</td></tr>'}</tbody>
                </table>
            </div>
        `);
    } catch (err) {
        $body.html(`<div class="alert alert-warning small">${escapeHtml(err.message || 'Could not load usage telemetry.')}</div>`);
    }
}

export function initSettings() {
    // Provider dropdown change
    $(document).on('change', '.model-provider', function () {
        const slot = $(this).data('slot');
        const provider = $(this).val();
        const meta = window.mcProviderMeta && window.mcProviderMeta[provider];
        const $nameEl = $(`#model_name_${slot}`);
        populateModelSelect($nameEl, (provider && window.mcModelOptions?.[provider]) || [], $nameEl.val());

        const $baseWrap = $(`#model_baseurl_wrap_${slot}`);
        const $apiKey = $(`#model_apikey_${slot}`);
        if (meta?.supports_base_url) {
            $baseWrap.removeClass('d-none');
            if (!$(`#model_baseurl_${slot}`).val() && meta.default_base_url) $(`#model_baseurl_${slot}`).val(meta.default_base_url);
            $apiKey.attr('placeholder', 'API Key (optional for local servers)');
        } else {
            $baseWrap.addClass('d-none');
            $apiKey.attr('placeholder', 'API Key / Token');
        }

        const $icon = $(`#provider_icon_${slot}`);
        if (meta) $icon.css('background', meta.bg).html(`<span>${escapeHtml(meta.initials)}</span>`);
        else $icon.css('background', '#6c757d').html(slot == 7 ? '<i class="fa-solid fa-star"></i>' : slot);
    });

    $(document).on('click', '.baseurl-preset-btn', function () {
        $(`#model_baseurl_${$(this).data('slot')}`).val($(this).data('url'));
    });

    $(document).on('change', '.model-name', function () {
        if ($(this).val()) $(`#model_custom_id_${$(this).data('slot')}`).val('');
    });

    // Live Model Discovery
    $(document).on('click', '.discover-models-btn', async function () {
        const $btn = $(this);
        const slot = $btn.data('slot');
        const provider = $(`#model_provider_${slot}`).val();
        const $status = $(`#model_status_${slot}`);
        if (!provider) { $status.html('<span class="text-warning">Select a provider first.</span>'); return; }

        const orig = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa-solid fa-circle-notch fa-spin"></i>');
        try {
            const res = await apiJson('/api/v1/models/discover', {
                method: 'POST',
                body: { provider, api_key: $(`#model_apikey_${slot}`).val() || '', base_url: $(`#model_baseurl_${slot}`).val() || '', slot },
            });
            const $nameEl = $(`#model_name_${slot}`);
            const cur = $(`#model_custom_id_${slot}`).val().trim() || $nameEl.val();
            if ((res.models || []).length) populateModelSelect($nameEl, res.models, cur);
            $status.html(res.source === 'live'
                ? `<span class="text-success"><i class="fa-solid fa-cloud-arrow-down me-1"></i>Fetched ${res.models.length} live models</span>`
                : `<span class="text-warning"><i class="fa-solid fa-triangle-exclamation me-1"></i>${escapeHtml(res.warning || 'Curated list')}</span>`);
        } catch (err) {
            $status.html(`<span class="text-danger">${escapeHtml(err.message)}</span>`);
        } finally {
            $btn.prop('disabled', false).html(orig);
        }
    });

    // Save Models
    $('#settings-save-btn').on('click', async function () {
        const $btn = $(this);
        $btn.prop('disabled', true).html('<i class="fa-solid fa-circle-notch fa-spin me-1"></i> Saving…');
        const slots = [];
        for (let i = 1; i <= 7; i++) {
            const rawLim = $(`#model_history_limit_${i}`).val();
            const rawTmp = $(`#model_temperature_${i}`).val();
            const rawMax = $(`#model_max_tokens_${i}`).val();
            const rawInC = $(`#model_input_cost_${i}`).val();
            const rawOutC = $(`#model_output_cost_${i}`).val();
            const customId = ($(`#model_custom_id_${i}`).val() || '').trim();
            slots.push({
                slot: i,
                provider: $(`#model_provider_${i}`).val() || '',
                model_name: customId !== '' ? customId : ($(`#model_name_${i}`).val() || '').trim(),
                base_url: ($(`#model_baseurl_${i}`).val() || '').trim(),
                api_key: $(`#model_apikey_${i}`).val() || '',
                history_limit: rawLim !== '' ? parseInt(rawLim, 10) : null,
                temperature: rawTmp !== '' ? parseFloat(rawTmp) : null,
                max_tokens: rawMax !== '' ? parseInt(rawMax, 10) : null,
                reasoning_effort: $(`#model_reasoning_effort_${i}`).val() || null,
                input_cost_per_1m: rawInC !== '' ? parseFloat(rawInC) : null,
                output_cost_per_1m: rawOutC !== '' ? parseFloat(rawOutC) : null,
            });
        }
        try {
            await apiJson('/api/v1/settings', { method: 'POST', body: { slots } });
            for (let i = 1; i <= 7; i++) { $(`#model_apikey_${i}`).val(''); $(`#model_custom_id_${i}`).val(''); }
            await loadModelSettings();
            $('#model-save-status').show().html('<div class="alert alert-success py-2 mb-0"><i class="fa-solid fa-check-circle me-1"></i> Settings saved.</div>');
            setTimeout(() => $('#model-save-status').fadeOut(), 3000);
        } catch (err) {
            $('#model-save-status').show().html(`<div class="alert alert-danger py-2 mb-0">${escapeHtml(err.message)}</div>`);
        } finally {
            $btn.prop('disabled', false).html('<i class="fa-solid fa-check me-1"></i> Save Models');
        }
    });

    // Quick Slot Mute/Unmute Toggle in Composer
    $(document).on('click', '.slot-toggle-pill', async function () {
        const slot = parseInt($(this).data('slot'), 10);
        if (!state.activeChatModels[slot]) return;
        const prev = state.activeChatModels[slot].is_enabled !== false;
        state.activeChatModels[slot].is_enabled = !prev;
        renderActiveModelsUI();
        try {
            await apiJson(`/api/v1/settings/slot/${slot}/toggle`, { method: 'PATCH', body: { is_enabled: !prev } });
        } catch {
            state.activeChatModels[slot].is_enabled = prev;
            renderActiveModelsUI();
        }
    });

    // Usage Dashboard tab + Live Pricing Sync
    $('#tab-usage-btn').on('shown.bs.tab', () => loadUsageDashboard(parseInt($('#usage-days-select').val(), 10) || 30));
    $('#usage-days-select').on('change', function () { loadUsageDashboard(parseInt($(this).val(), 10) || 30); });
    $('#sync-pricing-btn').on('click', async function () {
        const $btn = $(this);
        const orig = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa-solid fa-circle-notch fa-spin me-1"></i>Syncing...');
        try {
            const res = await apiJson('/api/v1/pricing/sync', { method: 'POST' });
            showToast(res.message || 'Live pricing synced.', 'success');
            loadUsageDashboard(parseInt($('#usage-days-select').val(), 10) || 30);
        } catch (err) {
            showToast(err.message || 'Pricing sync failed.', 'danger');
        } finally {
            $btn.prop('disabled', false).html(orig);
        }
    });

    // Encrypted Web Search config (stored in MySQL slot 8, never localStorage)
    async function loadWebSearchSettings() {
        try {
            const res = await apiJson('/api/v1/settings/search');
            $('#web-search-provider').val(res.provider || '');
            $('#web-search-apikey').val('');
            $('#web-search-key-status').html(res.has_key
                ? `<i class="fa-solid fa-key text-success me-1"></i>Encrypted key saved (${escapeHtml(res.api_key || '****')})`
                : '');
        } catch { /* ignore */ }
    }
    loadWebSearchSettings();

    $('#save-web-search-btn').on('click', async () => {
        try {
            await apiJson('/api/v1/settings/search', {
                method: 'POST',
                body: {
                    provider: $('#web-search-provider').val() || '',
                    api_key: ($('#web-search-apikey').val() || '').trim(),
                },
            });
            showToast('Web Search configuration saved (encrypted).', 'success');
            loadWebSearchSettings();
        } catch (err) {
            showToast(err.message || 'Failed to save Web Search settings.', 'danger');
        }
    });

    // Personas CRUD
    $('#add-persona-btn').on('click', function () {
        $('#persona-editor-title').text('Create New Persona');
        $('#edit-persona-id').val('0'); $('#edit-persona-name').val(''); $('#edit-persona-instructions').val('');
        $('#edit-persona-default').prop('checked', false);
        $('#persona-editor-card').removeClass('d-none'); $(this).hide();
    });
    $('#cancel-persona-btn').on('click', () => { $('#persona-editor-card').addClass('d-none'); $('#add-persona-btn').show(); });
    $(document).on('click', '.edit-persona-btn', function () {
        const d = $(this).data();
        $('#persona-editor-title').text('Edit Persona');
        $('#edit-persona-id').val(d.id); $('#edit-persona-name').val(d.name); $('#edit-persona-instructions').val(d.instructions);
        $('#edit-persona-default').prop('checked', d.default == 1);
        $('#persona-editor-card').removeClass('d-none'); $('#add-persona-btn').hide();
    });
    $('#save-persona-btn').on('click', async function () {
        const payload = { id: $('#edit-persona-id').val(), name: $('#edit-persona-name').val(), instructions: $('#edit-persona-instructions').val(), is_default: $('#edit-persona-default').is(':checked') };
        if (!payload.name || !payload.instructions) { showToast('Please fill in all persona fields.', 'warning'); return; }
        try {
            await apiJson('/api/v1/personas', { method: 'POST', body: payload });
            showToast('Persona saved.', 'success');
            $('#persona-editor-card').addClass('d-none'); $('#add-persona-btn').show();
            loadPersonas();
        } catch (err) { showToast(err.message, 'danger'); }
    });
    $(document).on('click', '.delete-persona-btn', async function () {
        const id = $(this).data('id');
        if (!await showConfirmDialog({ title: 'Delete Persona', message: 'Delete this persona?', confirmText: 'Delete', variant: 'danger' })) return;
        try { await apiJson(`/api/v1/personas/${id}`, { method: 'DELETE' }); showToast('Persona deleted.', 'success'); loadPersonas(); } catch (err) { showToast(err.message, 'danger'); }
    });
    $(document).on('click', '.persona-select-item', function (e) {
        e.preventDefault();
        state.activePersonaId = $(this).data('id');
        $('#current-persona-name').text($(this).data('name'));
        $('.persona-select-item i.fa-check').remove();
        $(this).append('<i class="fa-solid fa-check text-success ms-2"></i>');
    });

    // Prompt Library CRUD
    $('#add-prompt-btn').on('click', function () {
        $('#prompt-editor-title').text('Create Slash Template');
        $('#edit-prompt-id').val('0'); $('#edit-prompt-slug').val(''); $('#edit-prompt-title').val(''); $('#edit-prompt-content').val('');
        $('#prompt-editor-card').removeClass('d-none'); $(this).hide();
    });
    $('#cancel-prompt-btn').on('click', () => { $('#prompt-editor-card').addClass('d-none'); $('#add-prompt-btn').show(); });
    $(document).on('click', '.edit-prompt-btn', function () {
        const d = $(this).data();
        $('#prompt-editor-title').text('Edit Slash Template');
        $('#edit-prompt-id').val(d.id); $('#edit-prompt-slug').val(d.slug); $('#edit-prompt-title').val(d.title); $('#edit-prompt-content').val(d.content);
        $('#prompt-editor-card').removeClass('d-none'); $('#add-prompt-btn').hide();
    });
    $('#save-prompt-btn').on('click', async function () {
        const payload = { id: parseInt($('#edit-prompt-id').val(), 10) || 0, slug: $('#edit-prompt-slug').val(), title: $('#edit-prompt-title').val(), content: $('#edit-prompt-content').val() };
        if (!payload.slug || !payload.title || !payload.content) { showToast('Slug, title, and content are required.', 'warning'); return; }
        try {
            await apiJson('/api/v1/prompts', { method: 'POST', body: payload });
            showToast('Slash template saved.', 'success');
            $('#prompt-editor-card').addClass('d-none'); $('#add-prompt-btn').show();
            loadPromptTemplates();
        } catch (err) { showToast(err.message, 'danger'); }
    });
    $(document).on('click', '.delete-prompt-btn', async function () {
        const id = $(this).data('id');
        if (!await showConfirmDialog({ title: 'Delete Template', message: 'Delete this slash prompt template?', confirmText: 'Delete', variant: 'danger' })) return;
        try { await apiJson(`/api/v1/prompts/${id}`, { method: 'DELETE' }); showToast('Template deleted.', 'success'); loadPromptTemplates(); } catch (err) { showToast(err.message, 'danger'); }
    });

    // Profile Management
    $('#trigger-avatar-upload').on('click', e => { e.preventDefault(); $('#avatar-input').click(); });
    $('#avatar-input').on('change', function () {
        const f = this.files[0];
        if (!f) return;
        const r = new FileReader();
        r.onload = e => {
            const img = $('<img>', { class: 'w-100 h-100 rounded-circle object-fit-cover' }).attr('src', String(e.target.result || ''));
            $('#settings-avatar-preview').empty().append(img);
        };
        r.readAsDataURL(f);
    });
    $('#save-profile-btn').on('click', async function () {
        const $btn = $(this);
        const orig = $btn.html();
        const username = $('#profile-username').val();
        if (!username) { showToast('Username is required.', 'danger'); return; }
        const fd = new FormData();
        fd.append('username', username);
        fd.append('bio', $('#profile-bio').val() || '');
        if ($('#avatar-input')[0].files[0]) fd.append('avatar', $('#avatar-input')[0].files[0]);
        $btn.prop('disabled', true).html('<i class="fa-solid fa-circle-notch fa-spin me-2"></i> Saving...');
        try {
            const res = await apiForm('/api/v1/user/profile', fd);
            showToast(res.message || 'Profile updated.', 'success');
            if (res.user?.avatar) {
                const img = $('<img>', { class: 'w-100 h-100 rounded-circle object-fit-cover' }).attr('src', String(res.user.avatar));
                $('#sidebar-avatar').empty().append(img);
                window.serverData.userAvatar = res.user.avatar;
            }
            $('#sidebar-username').text(res.user.username);
            window.serverData.userName = res.user.username;
            window.serverData.userInitials = res.user.username.substring(0, 2).toUpperCase();
            $('#greeting-box h1').text(`Hello, ${res.user.username}`);
        } catch (err) {
            showToast(err.message, 'danger');
        } finally {
            $btn.prop('disabled', false).html(orig);
        }
    });

    $('#settingsModal').on('shown.bs.modal', loadModelSettings);
    loadModelSettings();
    loadPersonas();
    loadPromptTemplates();
}
