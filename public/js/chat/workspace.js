// Real-Time SSE Streaming, Grid/Tabs/Diff Workspace, Telemetry Badges,
// Edit & Re-send, Regenerate Single Slot, Continue with Winner, and Master Export

import { state, PROVIDER_ICONS, KANBAN_CLASSES, escapeHtml, getFullTimestamp, downloadBlob, scrollToBottom } from './state.js';
import { apiJson, streamSse } from './api.js';
import { showToast, showPromptDialog } from './dialogs.js';
import { renderSafeMarkdown, enhanceRichContent, extractInlineReasoning, buildReasoningAccordionHtml } from './markdown.js';
import { renderDiffHtml } from './diff.js';
import { clearAllAttachments, collectFileContextText, collectMediaAttachments, calculateTokens } from './attachments.js';

function getGridColClass(count, gridColsMode) {
    if (gridColsMode === '2') return 'col-12 col-md-6';
    if (gridColsMode === '3') return 'col-12 col-md-4';
    if (count === 1) return 'col-12';
    if (count === 2) return 'col-12 col-md-6';
    if (count === 3) return 'col-12 col-md-4';
    if (count === 4) return 'col-12 col-md-6 col-xl-3';
    return 'col-12 col-md-4 col-xl-2';
}

function buildTelemetryBadgesHtml(entry) {
    const parts = [];
    if (entry.latency_ms > 0) parts.push(`${(entry.latency_ms / 1000).toFixed(1)}s`);
    if (entry.tokens_per_sec > 0) parts.push(`${entry.tokens_per_sec} tok/s`);
    const totalTok = (entry.prompt_tokens || 0) + (entry.completion_tokens || 0);
    if (totalTok > 0) parts.push(`${totalTok.toLocaleString()} tok`);
    if (entry.cost_usd !== null && entry.cost_usd !== undefined) {
        const c = Number(entry.cost_usd);
        parts.push(c === 0 ? 'Free' : (c < 0.0001 ? '<$0.0001' : `$${c.toFixed(4)}`));
    }
    if (!parts.length) return '';
    return `<div class="telemetry-bar px-3 py-1 border-top border-themed d-flex flex-wrap align-items-center justify-content-between gap-2 small text-muted" style="font-size:0.71rem;">
        <span><i class="fa-solid fa-gauge-simple-high me-1 opacity-75"></i>${parts.join(' · ')}</span>
        ${entry.is_winner ? '<span class="badge bg-success bg-opacity-25 text-success"><i class="fa-solid fa-trophy me-1"></i>Winner Context</span>' : ''}
    </div>`;
}

function buildCardActionsHtml(groupId, entry) {
    const regenBtn = (!entry.isMaster && entry.slot >= 1 && entry.slot <= 6 && state.currentConversationId)
        ? `<button type="button" class="btn btn-link p-0 regen-slot-btn text-secondary opacity-75 hover-opacity-100" data-group-id="${groupId}" data-slot="${entry.slot}" title="Regenerate this slot"><i class="fa-solid fa-rotate-right" style="font-size:0.78rem;"></i></button>`
        : '';
    const winnerBtn = (entry.message_id && !entry.error)
        ? `<button type="button" class="btn btn-link p-0 promote-winner-btn ${entry.is_winner ? 'text-success' : 'text-secondary opacity-75 hover-opacity-100'}" data-group-id="${groupId}" data-msg-id="${entry.message_id}" title="Continue with Winner (promote as shared context)"><i class="fa-solid fa-trophy" style="font-size:0.78rem;"></i></button>`
        : '';
    const exportMasterBtn = entry.isMaster
        ? `<button type="button" class="btn btn-link p-0 export-master-md-btn text-danger opacity-75 hover-opacity-100" data-group-id="${groupId}" title="Export Master synthesis as Markdown"><i class="fa-solid fa-file-arrow-down" style="font-size:0.8rem;"></i></button>`
        : '';
    const copyClass = entry.isMaster ? 'text-danger' : 'text-secondary';
    return `<div class="d-flex align-items-center gap-2 flex-shrink-0">
        ${regenBtn}${winnerBtn}${exportMasterBtn}
        <button type="button" class="btn btn-link p-0 copy-kanban-btn ${copyClass} opacity-75 hover-opacity-100" title="Copy response"><i class="fa-regular fa-copy" style="font-size:0.8rem;"></i></button>
    </div>`;
}

function buildWorkspaceToolbarHtml(groupId, entryCount, activeMode, gridColsMode) {
    const showDiff = entryCount >= 2;
    const showColToggle = activeMode === 'grid' && entryCount >= 2;
    return `
        <div class="workspace-view-toolbar" data-group-id="${groupId}">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <div class="btn-group btn-group-sm" role="group">
                    <button type="button" class="btn btn-outline-secondary ws-mode-btn ${activeMode === 'grid' ? 'active' : ''}" data-group-id="${groupId}" data-mode="grid"><i class="fa-solid fa-table-columns me-1"></i>Grid</button>
                    <button type="button" class="btn btn-outline-secondary ws-mode-btn ${activeMode === 'tabs' ? 'active' : ''}" data-group-id="${groupId}" data-mode="tabs"><i class="fa-solid fa-folder-tree me-1"></i>Tabs</button>
                    ${showDiff ? `<button type="button" class="btn btn-outline-secondary ws-mode-btn ${activeMode === 'diff' ? 'active' : ''}" data-group-id="${groupId}" data-mode="diff"><i class="fa-solid fa-code-compare me-1"></i>Diff</button>` : ''}
                </div>
                ${showColToggle ? `
                <div class="btn-group btn-group-sm ws-cols-group" role="group">
                    <button type="button" class="btn btn-outline-secondary ws-cols-btn ${gridColsMode === 'auto' ? 'active' : ''}" data-group-id="${groupId}" data-cols="auto">Auto</button>
                    <button type="button" class="btn btn-outline-secondary ws-cols-btn ${gridColsMode === '2' ? 'active' : ''}" data-group-id="${groupId}" data-cols="2">2-Col</button>
                    <button type="button" class="btn btn-outline-secondary ws-cols-btn ${gridColsMode === '3' ? 'active' : ''}" data-group-id="${groupId}" data-cols="3">3-Col</button>
                </div>` : ''}
            </div>
            <span class="text-muted small d-none d-sm-inline">${entryCount} response${entryCount === 1 ? '' : 's'}</span>
        </div>
    `;
}

export function renderWorkspaceGroupBody(groupId) {
    const group = state.responseGroups[groupId];
    if (!group) return;
    const $host = $(`#${groupId} .workspace-group-body`);
    if (!$host.length) return;

    const allEntries = group.master ? [...group.workers, group.master] : [...group.workers];
    const mode = group.mode || state.preferredViewMode || 'grid';
    const cols = group.cols || state.preferredGridCols || 'auto';

    let html = buildWorkspaceToolbarHtml(groupId, allEntries.length, mode, cols);

    if (mode === 'tabs') {
        const activeTabIdx = Math.min(group.activeTab || 0, allEntries.length - 1);
        const tabsNav = allEntries.map((entry, idx) => {
            const icon = entry.isMaster ? 'fa-star text-warning' : (PROVIDER_ICONS[entry.provider] || 'fa-microchip');
            return `<li class="nav-item"><button type="button" class="nav-link ws-tab-btn ${idx === activeTabIdx ? 'active' : ''}" data-group-id="${groupId}" data-tab-idx="${idx}"><i class="fa-solid ${icon} me-1"></i>${escapeHtml(entry.label)}${entry.error ? ' <span class="badge bg-danger">Err</span>' : ''}</button></li>`;
        }).join('');

        const active = allEntries[activeTabIdx];
        const reasoningHtml = buildReasoningAccordionHtml(active.reasoning, active.reasoning_ms);
        const contentHtml = renderSafeMarkdown(active.error ? `⚠️ **Error:** ${active.error}` : (active.content || '*(No response)*'));
        html += `
            <ul class="nav nav-tabs workspace-tabs-nav mb-0">${tabsNav}</ul>
            <div class="kanban-card border-top-0" style="border-radius: 0 0 16px 16px;">
                <div class="kanban-header d-flex justify-content-between align-items-center">
                    <div class="text-truncate"><i class="fa-solid ${active.isMaster ? 'fa-star text-warning' : (PROVIDER_ICONS[active.provider] || 'fa-microchip')} me-1"></i>${escapeHtml(active.label)}</div>
                    ${buildCardActionsHtml(groupId, active)}
                </div>
                <div class="kanban-body markdown-body">${reasoningHtml}${contentHtml}</div>
                ${buildTelemetryBadgesHtml(active)}
            </div>`;
    } else if (mode === 'diff' && allEntries.length >= 2) {
        const leftIdx  = group.diffLeft  != null ? Math.min(group.diffLeft, allEntries.length - 1) : 0;
        const rightIdx = group.diffRight != null ? Math.min(group.diffRight, allEntries.length - 1) : 1;
        const optsL = allEntries.map((e, i) => `<option value="${i}" ${i === leftIdx ? 'selected' : ''}>${escapeHtml(e.label)}</option>`).join('');
        const optsR = allEntries.map((e, i) => `<option value="${i}" ${i === rightIdx ? 'selected' : ''}>${escapeHtml(e.label)}</option>`).join('');
        const diff  = renderDiffHtml(allEntries[leftIdx], allEntries[rightIdx]);
        html += `
            <div class="workspace-diff-panel mb-2">
                <div class="workspace-diff-controls">
                    <span class="small fw-semibold text-muted"><i class="fa-solid fa-code-compare me-1"></i>Compare:</span>
                    <select class="form-select form-select-sm ws-diff-select" data-group-id="${groupId}" data-side="left">${optsL}</select>
                    <i class="fa-solid fa-arrow-right text-muted small"></i>
                    <select class="form-select form-select-sm ws-diff-select" data-group-id="${groupId}" data-side="right">${optsR}</select>
                    <div class="ms-auto d-flex align-items-center gap-2">${diff.statsHtml}</div>
                </div>
                ${diff.bodyHtml}
            </div>`;
    } else {
        const colClass = getGridColClass(group.workers.length || 1, cols);
        const workerCards = group.workers.map((entry, idx) => {
            const icon = PROVIDER_ICONS[entry.provider] || 'fa-microchip';
            const bgClass = KANBAN_CLASSES[idx % KANBAN_CLASSES.length] || 'kanban-bg-primary';
            const reasoningHtml = buildReasoningAccordionHtml(entry.reasoning, entry.reasoning_ms);
            const contentHtml = renderSafeMarkdown(entry.error ? `⚠️ **Error:** ${entry.error}` : (entry.content || '*(No response)*'));
            return `
                <div class="${colClass}">
                    <div class="kanban-card ${bgClass} ${entry.is_winner ? 'border-success' : ''}" id="${groupId}_slot_${entry.slot || idx}">
                        <div class="kanban-header border-opacity-25 d-flex justify-content-between align-items-center gap-2">
                            <div class="text-truncate"><i class="fa-solid ${icon} me-1"></i> ${escapeHtml(entry.label)} ${entry.error ? '<span class="badge bg-danger ms-1">Error</span>' : ''}</div>
                            ${buildCardActionsHtml(groupId, entry)}
                        </div>
                        <div class="kanban-body markdown-body">${reasoningHtml}${contentHtml}</div>
                        ${buildTelemetryBadgesHtml(entry)}
                    </div>
                </div>`;
        }).join('');

        let masterHtml = '';
        if (group.master) {
            const mR = buildReasoningAccordionHtml(group.master.reasoning, group.master.reasoning_ms);
            const mC = renderSafeMarkdown(group.master.content || '');
            masterHtml = `
                <div class="master-evaluation-card mb-2 shadow-sm ${group.master.is_winner ? 'border-success' : ''}">
                    <div class="kanban-header text-danger bg-danger bg-opacity-10 d-flex justify-content-between align-items-center gap-2">
                        <div><i class="fa-solid fa-star me-1"></i> ${escapeHtml(group.master.label)}</div>
                        ${buildCardActionsHtml(groupId, group.master)}
                    </div>
                    <div class="kanban-body markdown-body">${mR}${mC}</div>
                    ${buildTelemetryBadgesHtml(group.master)}
                </div>`;
        }
        html += `<div class="row g-2 kanban-container mb-3">${workerCards}</div>${masterHtml}`;
    }

    $host.html(html);
    enhanceRichContent($host);
}

export function appendMessage(role, text, customTitle = null, msgId = null, meta = {}) {
    let avatar = 'AI';
    if (role === 'user') {
        avatar = window.serverData?.userAvatar
            ? `<img src="${window.serverData.userAvatar}" class="w-100 h-100 rounded-circle object-fit-cover">`
            : (window.serverData?.userInitials || 'U');
    }

    let messageContent = '';
    let reasoningHtml = '';
    if (role === 'ai') {
        const inline = extractInlineReasoning(text || '');
        const finalReasoning = meta.reasoning || inline.reasoning || null;
        const finalText = meta.reasoning ? (text || '') : inline.content;
        reasoningHtml = buildReasoningAccordionHtml(finalReasoning, meta.reasoning_ms ? parseInt(meta.reasoning_ms, 10) : null);
        messageContent = renderSafeMarkdown(finalText);
    } else {
        messageContent = escapeHtml(text);
    }

    const titleHtml = customTitle ? `<div class="mb-2 fw-semibold text-primary"><i class="fa-solid fa-microchip me-1"></i> ${escapeHtml(customTitle)}</div>` : '';
    const msgIdx = role === 'user' ? ++state.userMessageIndex : null;
    const actionsHtml = role === 'user'
        ? `<button class="btn btn-link p-0 ms-2 edit-resend-btn text-muted" title="Edit & Re-send"><i class="fa-solid fa-pen-to-square" style="font-size:0.8rem;"></i></button>
           <button class="btn btn-link p-0 ms-2 branch-msg-btn text-muted" title="Branch from here" data-msg-idx="${msgIdx}" ${msgId ? `data-msg-id="${msgId}"` : ''}><i class="fa-solid fa-code-branch" style="font-size:0.8rem;"></i></button>
           <button class="btn btn-link p-0 ms-2 retry-msg-btn text-muted" title="Resend this query"><i class="fa-solid fa-arrows-rotate" style="font-size:0.8rem;"></i></button>`
        : `<button class="btn btn-link p-0 ms-2 copy-ai-btn text-muted" title="Copy response"><i class="fa-regular fa-copy" style="font-size:0.8rem;"></i></button>`;

    const $msgEl = $(`
        <div class="message ${role} animate__animated animate__fadeInUp" ${msgId ? `data-msg-id="${msgId}"` : `data-msg-idx="${msgIdx}"`}>
            <div class="avatar">${avatar}</div>
            <div class="message-body">
                <div class="message-content">${titleHtml}${reasoningHtml}${messageContent}</div>
                <div class="message-timestamp d-flex align-items-center gap-2">${getFullTimestamp()}${actionsHtml}</div>
            </div>
        </div>
    `);
    $('#chat-container').append($msgEl);
    if (role === 'ai') enhanceRichContent($msgEl);
    scrollToBottom(true);
}

export function appendHistoricalMultiModelGroup(aiMessages) {
    const groupId = 'hist-multi-' + Date.now() + '-' + Math.floor(Math.random() * 10000);
    const workers = [];
    let master = null;

    aiMessages.forEach(msg => {
        const rawName = msg.model_name || 'AI Model';
        const isMaster = rawName.endsWith('[Master]') || Number(msg.slot) === 7;
        const inline = extractInlineReasoning(msg.content || '');
        const entry = {
            message_id:        msg.id ? parseInt(msg.id, 10) : null,
            slot:              msg.slot ? parseInt(msg.slot, 10) : null,
            label:             rawName,
            provider:          msg.provider || '',
            content:           msg.reasoning ? (msg.content || '') : inline.content,
            reasoning:         msg.reasoning || inline.reasoning || null,
            reasoning_ms:      msg.reasoning_ms ? parseInt(msg.reasoning_ms, 10) : null,
            prompt_tokens:     msg.prompt_tokens ? parseInt(msg.prompt_tokens, 10) : null,
            completion_tokens: msg.completion_tokens ? parseInt(msg.completion_tokens, 10) : null,
            latency_ms:        msg.latency_ms ? parseInt(msg.latency_ms, 10) : null,
            cost_usd:          msg.cost_usd !== null && msg.cost_usd !== undefined ? Number(msg.cost_usd) : null,
            is_winner:         Number(msg.is_winner) === 1,
            isMaster,
            error:             null,
        };
        if (isMaster) master = entry;
        else workers.push(entry);
    });

    state.responseGroups[groupId] = {
        workers,
        master,
        mode: state.preferredViewMode,
        cols: state.preferredGridCols,
        activeTab: 0,
        diffLeft: 0,
        diffRight: workers.length > 1 ? 1 : (master ? workers.length : 0),
    };

    const ts = aiMessages[0]?.created_at || getFullTimestamp();
    $('#chat-container').append(`
        <div id="${groupId}" class="message ai multi-model-response animate__animated animate__fadeInUp w-100 pe-md-5">
            <div class="avatar"><i class="fa-solid fa-layer-group"></i></div>
            <div class="message-body w-100">
                <div class="workspace-group-body w-100"></div>
                <div class="message-timestamp">${escapeHtml(ts)}</div>
            </div>
        </div>
    `);
    renderWorkspaceGroupBody(groupId);
}

export async function sendMessage({ onConversationsUpdated } = {}) {
    if (state.activeAbortController) return;
    const $input = $('#chat-input');
    const message = ($input.val() || '').trim();
    if (message === '' && state.textAttachments.length === 0 && state.mediaAttachments.length === 0) return;

    const activeModelKeys = [];
    let hasConfiguredAny = false;
    for (let i = 1; i <= 6; i++) {
        const s = state.activeChatModels[i];
        const configured = s && (s.is_configured || (s.model_name && (s.has_key || s.provider === 'custom')));
        if (configured) {
            hasConfiguredAny = true;
            if (s.is_enabled !== false) activeModelKeys.push(i);
        }
    }

    if (!hasConfiguredAny) {
        showToast('No configured AI models detected. Please configure at least one model in Settings.', 'warning');
        $('#settingsModal').modal('show');
        return;
    }
    if (activeModelKeys.length === 0) {
        showToast('All worker slots are muted. Click a model pill below the input bar to unmute at least one.', 'warning');
        return;
    }

    const masterSlot = state.activeChatModels[7];
    const masterEnabled = masterSlot ? (masterSlot.is_enabled !== false) : true;
    const fileContext = collectFileContextText();
    const attachments = collectMediaAttachments();

    appendMessage('user', message || `[Sent ${attachments.length} attachment(s)]`);
    $input.val('').css('height', 'auto');
    clearAllAttachments();
    calculateTokens();
    $('#greeting-box').fadeOut(200, function () { $(this).remove(); });

    $('#send-btn').addClass('d-none');
    $('#stop-btn').removeClass('d-none');

    const groupId = 'multi-' + Date.now();
    const colClass = getGridColClass(activeModelKeys.length, state.preferredGridCols);
    const liveSlots = {};
    activeModelKeys.forEach((slot, idx) => {
        const m = state.activeChatModels[slot];
        liveSlots[slot] = {
            slot,
            label: m.model_name || `Model ${slot}`,
            provider: m.provider || '',
            content: '',
            reasoning: '',
            reasoning_ms: null,
            prompt_tokens: null,
            completion_tokens: null,
            latency_ms: null,
            tokens_per_sec: null,
            cost_usd: null,
            message_id: null,
            is_winner: false,
            isMaster: false,
            error: null,
            idx,
        };
    });

    const cardsHtml = activeModelKeys.map((slot, idx) => {
        const s = liveSlots[slot];
        const icon = PROVIDER_ICONS[s.provider] || 'fa-microchip';
        const bgClass = KANBAN_CLASSES[idx % KANBAN_CLASSES.length];
        return `
            <div class="${colClass}">
                <div class="kanban-card ${bgClass}" id="${groupId}_live_${slot}">
                    <div class="kanban-header d-flex justify-content-between align-items-center">
                        <div class="text-truncate"><i class="fa-solid ${icon} me-1"></i> ${escapeHtml(s.label)}</div>
                        <span class="badge bg-primary bg-opacity-25 text-primary live-status-badge" style="font-size:0.68rem;"><i class="fa-solid fa-circle-notch fa-spin me-1"></i>Streaming</span>
                    </div>
                    <div class="kanban-body markdown-body">
                        <div class="live-reasoning-box"></div>
                        <div class="live-content-box"><span class="typing-cursor"></span></div>
                    </div>
                    <div class="live-telemetry-box"></div>
                </div>
            </div>`;
    }).join('');

    $('#chat-container').append(`
        <div id="${groupId}" class="message ai multi-model-response animate__animated animate__fadeInUp w-100 pe-md-5">
            <div class="avatar"><i class="fa-solid fa-layer-group"></i></div>
            <div class="message-body w-100">
                <div class="workspace-group-body w-100">
                    <div class="row g-2 kanban-container mb-3">${cardsHtml}</div>
                    <div class="master-evaluation-card mb-2 shadow-sm d-none" id="${groupId}_live_master">
                        <div class="kanban-header text-danger bg-danger bg-opacity-10 d-flex justify-content-between align-items-center">
                            <div><i class="fa-solid fa-star me-1"></i> <span class="master-title">Master Synthesis</span></div>
                            <span class="badge bg-danger bg-opacity-25 text-danger live-status-badge" style="font-size:0.68rem;"><i class="fa-solid fa-circle-notch fa-spin me-1"></i>Synthesizing</span>
                        </div>
                        <div class="kanban-body markdown-body">
                            <div class="live-reasoning-box"></div>
                            <div class="live-content-box"><span class="typing-cursor"></span></div>
                        </div>
                        <div class="live-telemetry-box"></div>
                    </div>
                </div>
                <div class="message-timestamp">${getFullTimestamp()}</div>
            </div>
        </div>
    `);
    scrollToBottom(true);

    let liveMaster = null;
    const renderTimers = {};
    const scheduleCardRender = (slotKey, $card, entry) => {
        if (renderTimers[slotKey]) return;
        renderTimers[slotKey] = setTimeout(() => {
            renderTimers[slotKey] = null;
            if (entry.reasoning) {
                $card.find('.live-reasoning-box').html(buildReasoningAccordionHtml(entry.reasoning, entry.reasoning_ms, false));
            }
            $card.find('.live-content-box').html(renderSafeMarkdown(entry.content) + '<span class="typing-cursor"></span>');
            scrollToBottom();
        }, 65);
    };

    const controller = new AbortController();
    state.activeAbortController = controller;

    try {
        await streamSse('/api/v1/chat/stream', {
            prompt: message,
            file_context: fileContext,
            attachments,
            conversation_id: state.currentConversationId,
            persona_id: state.activePersonaId,
            active_slots: activeModelKeys,
            master_enabled: masterEnabled,
            web_search: state.webSearchEnabled,
        }, {
            signal: controller.signal,
            onEvent: (event, data) => {
                if (event === 'meta') {
                    const wasNew = !state.currentConversationId;
                    state.currentConversationId = data.conversation_id;
                    if (data.user_message_id) {
                        const $u = $(`.message.user[data-msg-idx="${state.userMessageIndex}"]`);
                        $u.attr('data-msg-id', data.user_message_id);
                        $u.find('.branch-msg-btn').attr('data-msg-id', data.user_message_id);
                    }
                    if (wasNew && data.uuid) {
                        window.history.pushState({}, '', `/c/${data.uuid}`);
                        if (onConversationsUpdated) onConversationsUpdated();
                    }
                } else if (event === 'delta') {
                    const entry = liveSlots[data.slot];
                    if (!entry) return;
                    entry.content += data.text || '';
                    scheduleCardRender(data.slot, $(`#${groupId}_live_${data.slot}`), entry);
                } else if (event === 'reasoning_delta') {
                    const entry = liveSlots[data.slot];
                    if (!entry) return;
                    entry.reasoning += data.text || '';
                    scheduleCardRender(data.slot, $(`#${groupId}_live_${data.slot}`), entry);
                } else if (event === 'slot_done') {
                    if (renderTimers[data.slot]) {
                        clearTimeout(renderTimers[data.slot]);
                        renderTimers[data.slot] = null;
                    }
                    const entry = liveSlots[data.slot];
                    if (!entry) return;
                    Object.assign(entry, {
                        content: data.content || entry.content,
                        reasoning: data.reasoning || entry.reasoning || null,
                        reasoning_ms: data.reasoning_ms || null,
                        prompt_tokens: data.prompt_tokens ?? null,
                        completion_tokens: data.completion_tokens ?? null,
                        latency_ms: data.latency_ms ?? null,
                        tokens_per_sec: data.tokens_per_sec ?? null,
                        cost_usd: data.cost_usd ?? null,
                        error: data.error || null,
                    });
                    const $card = $(`#${groupId}_live_${data.slot}`);
                    $card.find('.live-status-badge').removeClass('bg-primary text-primary').addClass(entry.error ? 'bg-danger text-white' : 'bg-success bg-opacity-25 text-success')
                        .html(entry.error ? 'Error' : `${((entry.latency_ms || 0) / 1000).toFixed(1)}s`);
                    if (entry.reasoning) $card.find('.live-reasoning-box').html(buildReasoningAccordionHtml(entry.reasoning, entry.reasoning_ms));
                    $card.find('.live-content-box').html(renderSafeMarkdown(entry.error ? `⚠️ **Error:** ${entry.error}` : (entry.content || '*(No response)*')));
                    $card.find('.live-telemetry-box').html(buildTelemetryBadgesHtml(entry));
                    enhanceRichContent($card);
                } else if (event === 'slot_saved') {
                    if (liveSlots[data.slot]) liveSlots[data.slot].message_id = data.message_id;
                } else if (event === 'master_start') {
                    liveMaster = {
                        slot: 7, label: `${data.model_name || 'Master'} [Master]`, provider: data.provider || '',
                        content: '', reasoning: '', reasoning_ms: null, prompt_tokens: null, completion_tokens: null,
                        latency_ms: null, tokens_per_sec: null, cost_usd: null, message_id: null, is_winner: false, isMaster: true, error: null,
                    };
                    const $m = $(`#${groupId}_live_master`);
                    $m.removeClass('d-none').find('.master-title').text(liveMaster.label);
                    scrollToBottom();
                } else if (event === 'master_delta' && liveMaster) {
                    liveMaster.content += data.text || '';
                    scheduleCardRender('master', $(`#${groupId}_live_master`), liveMaster);
                } else if (event === 'master_reasoning_delta' && liveMaster) {
                    liveMaster.reasoning += data.text || '';
                    scheduleCardRender('master', $(`#${groupId}_live_master`), liveMaster);
                } else if (event === 'master_done' && liveMaster) {
                    if (renderTimers['master']) {
                        clearTimeout(renderTimers['master']);
                        renderTimers['master'] = null;
                    }
                    Object.assign(liveMaster, {
                        content: data.content || liveMaster.content,
                        reasoning: data.reasoning || liveMaster.reasoning || null,
                        reasoning_ms: data.reasoning_ms || null,
                        prompt_tokens: data.prompt_tokens ?? null,
                        completion_tokens: data.completion_tokens ?? null,
                        latency_ms: data.latency_ms ?? null,
                        tokens_per_sec: data.tokens_per_sec ?? null,
                        cost_usd: data.cost_usd ?? null,
                        error: data.error || null,
                    });
                } else if (event === 'master_saved' && liveMaster) {
                    liveMaster.message_id = data.message_id;
                }
            },
        });

        // Finalize into full Grid / Tabs / Diff workspace group with power actions
        const workers = activeModelKeys.map(k => liveSlots[k]);
        state.responseGroups[groupId] = {
            workers,
            master: liveMaster && !liveMaster.error ? liveMaster : null,
            mode: state.preferredViewMode,
            cols: state.preferredGridCols,
            activeTab: 0,
            diffLeft: 0,
            diffRight: workers.length > 1 ? 1 : (liveMaster ? workers.length : 0),
        };
        renderWorkspaceGroupBody(groupId);
        scrollToBottom(true);
    } catch (err) {
        if (err.name === 'AbortError') {
            showToast('Streaming stopped.', 'warning');
            const workers = activeModelKeys.map(k => liveSlots[k]);
            state.responseGroups[groupId] = { workers, master: liveMaster, mode: state.preferredViewMode, cols: state.preferredGridCols, activeTab: 0, diffLeft: 0, diffRight: workers.length > 1 ? 1 : 0 };
            renderWorkspaceGroupBody(groupId);
        } else {
            $(`#${groupId} .workspace-group-body`).html(`<div class="alert alert-danger d-flex align-items-center gap-2"><i class="fa-solid fa-triangle-exclamation"></i><div>${escapeHtml(err.message || 'Streaming failed.')}</div></div>`);
        }
    } finally {
        Object.values(renderTimers).forEach(t => { if (t) clearTimeout(t); });
        state.activeAbortController = null;
        $('#send-btn').removeClass('d-none');
        $('#stop-btn').addClass('d-none');
    }
}

export function initWorkspaceHandlers({ onConversationsUpdated } = {}) {
    $('#stop-btn').on('click', () => {
        if (state.activeAbortController) state.activeAbortController.abort();
    });

    // View mode toolbar (Grid / Tabs / Diff / Columns)
    $(document).on('click', '.ws-mode-btn', function () {
        const gid = $(this).data('group-id');
        const mode = $(this).data('mode');
        if (!state.responseGroups[gid]) return;
        state.responseGroups[gid].mode = mode;
        state.preferredViewMode = mode;
        localStorage.setItem('workspace-view-mode', mode);
        renderWorkspaceGroupBody(gid);
    });

    $(document).on('click', '.ws-cols-btn', function () {
        const gid = $(this).data('group-id');
        const cols = String($(this).data('cols'));
        if (!state.responseGroups[gid]) return;
        state.responseGroups[gid].cols = cols;
        state.preferredGridCols = cols;
        localStorage.setItem('workspace-grid-cols', cols);
        renderWorkspaceGroupBody(gid);
    });

    $(document).on('click', '.ws-tab-btn', function () {
        const gid = $(this).data('group-id');
        if (!state.responseGroups[gid]) return;
        state.responseGroups[gid].activeTab = parseInt($(this).data('tab-idx'), 10);
        renderWorkspaceGroupBody(gid);
    });

    $(document).on('change', '.ws-diff-select', function () {
        const gid = $(this).data('group-id');
        if (!state.responseGroups[gid]) return;
        const idx = parseInt($(this).val(), 10);
        if ($(this).data('side') === 'left') state.responseGroups[gid].diffLeft = idx;
        else state.responseGroups[gid].diffRight = idx;
        renderWorkspaceGroupBody(gid);
    });

    // Copy card / AI message
    $(document).on('click', '.copy-kanban-btn', function (e) {
        e.preventDefault();
        const $btn = $(this);
        const text = $btn.closest('.kanban-card, .master-evaluation-card').find('.kanban-body').text().trim();
        if (text) navigator.clipboard.writeText(text).then(() => showToast('Response copied.', 'success'));
    });

    $(document).on('click', '.copy-ai-btn', function (e) {
        e.preventDefault();
        const text = $(this).closest('.message').find('.message-content').text().trim();
        if (text) navigator.clipboard.writeText(text).then(() => showToast('Response copied.', 'success'));
    });

    // Edit & Re-send user prompt (truncates conversation from that turn onward so history stays clean)
    $(document).on('click', '.edit-resend-btn', async function (e) {
        e.preventDefault();
        const $msg = $(this).closest('.message.user');
        const msgId = parseInt($msg.attr('data-msg-id'), 10) || 0;
        const origText = $msg.find('.message-content').text().trim();
        const edited = await showPromptDialog({
            title: 'Edit & Re-send Prompt',
            label: 'This replaces the message and any replies after it',
            defaultValue: origText,
            confirmText: 'Replace & Re-send',
        });
        if (!edited) return;
        if (state.currentConversationId && msgId > 0) {
            try {
                await apiJson(`/api/v1/conversations/${state.currentConversationId}/truncate`, {
                    method: 'POST',
                    body: { from_message_id: msgId },
                });
                $msg.nextAll('.message').remove();
                $msg.remove();
            } catch (err) {
                showToast(err.message || 'Failed to truncate turn.', 'danger');
                return;
            }
        }
        $('#chat-input').val(edited).trigger('input');
        sendMessage({ onConversationsUpdated });
    });

    // Retry user prompt
    $(document).on('click', '.retry-msg-btn', function (e) {
        e.preventDefault();
        const text = $(this).closest('.message.user').find('.message-content').text().trim();
        if (text) {
            $('#chat-input').val(text).trigger('input');
            sendMessage({ onConversationsUpdated });
        }
    });

    // Regenerate a single slot without re-running all 6
    $(document).on('click', '.regen-slot-btn', async function (e) {
        e.preventDefault();
        const $btn = $(this);
        const gid = $btn.data('group-id');
        const slot = parseInt($btn.data('slot'), 10);
        if (!state.currentConversationId || !state.responseGroups[gid]) return;

        const group = state.responseGroups[gid];
        const existingWorker = group.workers.find(w => w.slot === slot);
        const replaceMessageId = existingWorker?.message_id || 0;

        $btn.prop('disabled', true).html('<i class="fa-solid fa-circle-notch fa-spin"></i>');
        try {
            const res = await apiJson('/api/v1/chat/regenerate-slot', {
                method: 'POST',
                body: {
                    conversation_id: state.currentConversationId,
                    slot,
                    replace_message_id: replaceMessageId,
                },
            });
            const target = group.workers.find(w => w.slot === slot);
            if (target) {
                Object.assign(target, {
                    message_id: res.id,
                    content: res.content,
                    reasoning: res.reasoning,
                    reasoning_ms: res.reasoning_ms,
                    prompt_tokens: res.prompt_tokens,
                    completion_tokens: res.completion_tokens,
                    latency_ms: res.latency_ms,
                    cost_usd: res.cost_usd,
                    error: res.error,
                });
            }
            renderWorkspaceGroupBody(gid);
            showToast(`Regenerated ${res.model_name}.`, 'success');
        } catch (err) {
            showToast(err.message || 'Failed to regenerate slot.', 'danger');
            $btn.prop('disabled', false).html('<i class="fa-solid fa-rotate-right" style="font-size:0.78rem;"></i>');
        }
    });

    // Continue with Winner (promote best response or Master synthesis as shared context)
    $(document).on('click', '.promote-winner-btn', async function (e) {
        e.preventDefault();
        const gid = $(this).data('group-id');
        const msgId = parseInt($(this).data('msg-id'), 10);
        if (!msgId || !state.responseGroups[gid]) return;
        try {
            await apiJson(`/api/v1/messages/${msgId}/winner`, { method: 'POST' });
            const group = state.responseGroups[gid];
            group.workers.forEach(w => { w.is_winner = (w.message_id === msgId); });
            if (group.master) group.master.is_winner = (group.master.message_id === msgId);
            renderWorkspaceGroupBody(gid);
            showToast('Promoted as shared context for the next turn!', 'success');
        } catch (err) {
            showToast(err.message || 'Failed to promote winner.', 'danger');
        }
    });

    // Export Master Synthesis directly as Markdown
    $(document).on('click', '.export-master-md-btn', function (e) {
        e.preventDefault();
        const gid = $(this).data('group-id');
        const master = state.responseGroups[gid]?.master;
        if (!master) return;
        const md = `# ${master.label}\n\n${master.content || ''}\n`;
        downloadBlob(new Blob([md], { type: 'text/markdown;charset=utf-8' }), `master_synthesis_${Date.now()}.md`);
        showToast('Exported Master synthesis as Markdown.', 'success');
    });
}
