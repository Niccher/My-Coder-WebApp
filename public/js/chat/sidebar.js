// Sidebar: Conversations, Folders, Chat Actions Modal, All History Explorer, Branching & Export (MD/JSON/YAML/XML/PDF)

import { state, escapeHtml, escapeXml, downloadBlob, scrollToBottom } from './state.js';
import { apiJson } from './api.js';
import { showToast, showConfirmDialog, showPromptDialog } from './dialogs.js';
import { renderSafeMarkdown } from './markdown.js';
import { appendMessage, appendHistoricalMultiModelGroup } from './workspace.js';

export async function loadFolders() {
    try {
        const data = await apiJson('/api/v1/folders');
        const $c = $('#folders-container').empty();
        if (!data || !data.length) { $c.append('<div class="px-3 py-2 text-muted small">No folders created.</div>'); return; }
        data.slice(0, 5).forEach(f => {
            $c.append(`
                <div class="folder-wrapper mb-1">
                    <div class="folder-header d-flex align-items-center p-2 rounded-3 hover-bg-subtle cursor-pointer mx-2" data-id="${f.id}">
                        <i class="fa-solid fa-folder me-2 text-warning opacity-75"></i>
                        <span class="flex-grow-1 fw-medium small text-truncate">${escapeHtml(f.name)}</span>
                        <button class="btn btn-link btn-sm p-0 text-danger delete-folder-btn opacity-50" data-id="${f.id}"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                    <div class="folder-items ps-3 d-none" id="folder-items-${f.id}"></div>
                </div>
            `);
        });
        if (data.length > 5) $c.append('<div class="px-3 py-1 text-center"><small class="text-muted" style="cursor:pointer;" data-bs-toggle="modal" data-bs-target="#allHistoryModal">Show all folders...</small></div>');
    } catch { /* ignore */ }
}

export async function loadConversations() {
    const $recent = $('#recent-chats-list');
    try {
        const data = await apiJson('/api/v1/conversations');
        $recent.find('.history-item, .no-chats').remove();
        $('.folder-items').empty();
        if (!data || !data.length) {
            $recent.append('<div class="px-3 py-2 text-muted no-chats" style="font-size:0.85rem;">No recent chats.</div>');
            return;
        }
        state.allConversations = data;
        let recentCount = 0;
        data.forEach(conv => {
            const active = conv.id == state.currentConversationId ? 'bg-secondary bg-opacity-25' : '';
            const chatUrl = `${window.location.origin}/c/${conv.uuid}`;
            const html = `
                <div class="history-item d-flex justify-content-between align-items-center ${active}" data-id="${conv.id}">
                    <span class="text-truncate flex-grow-1 sidebar-chat-title" style="cursor:pointer;" title="${escapeHtml(conv.title)}">${escapeHtml(conv.title || 'New Chat')}</span>
                    <button class="btn btn-link text-muted p-0 sidebar-dots open-chat-actions" data-conv-id="${conv.id}" data-conv-title="${escapeHtml(conv.title || 'New Chat')}" data-conv-url="${chatUrl}" data-folder-id="${conv.folder_id || ''}">
                        <i class="fa-solid fa-ellipsis-vertical" style="font-size:0.75rem;"></i>
                    </button>
                </div>`;
            if (conv.folder_id) {
                const $f = $(`#folder-items-${conv.folder_id}`);
                if ($f.length && $f.children().length < 5) $f.append(html);
            } else if (recentCount < 5) {
                $recent.append(html);
                recentCount++;
            }
        });
        if (recentCount >= 5) $recent.append('<div class="px-3 py-1 text-center"><small class="text-muted" style="cursor:pointer;" data-bs-toggle="modal" data-bs-target="#allHistoryModal">Show all history...</small></div>');
    } catch { /* ignore */ }
}

export async function loadConversation(id) {
    state.userMessageIndex = 0;
    const $c = $('#chat-container').empty().append('<div class="text-center mt-5 text-muted"><i class="fa-solid fa-circle-notch fa-spin fa-2x"></i> Loading...</div>');
    try {
        const data = await apiJson(`/api/v1/conversations/${id}`);
        state.currentConversationId = data.id;
        state.activePersonaId = data.persona_id || 0;
        $('#current-persona-name').text(data.persona_name || 'Default Assistant');
        $c.empty();

        const msgs = data.messages || [];
        if (!msgs.length) {
            $c.append('<div class="text-center mt-5 text-muted">No messages found.</div>');
        } else {
            let i = 0;
            while (i < msgs.length) {
                if (msgs[i].role === 'user') {
                    appendMessage('user', msgs[i].content, null, msgs[i].id);
                    i++;
                } else {
                    const batch = [];
                    while (i < msgs.length && msgs[i].role === 'ai') { batch.push(msgs[i]); i++; }
                    if (batch.length > 1) appendHistoricalMultiModelGroup(batch);
                    else if (batch.length === 1) appendMessage('ai', batch[0].content, batch[0].model_name, batch[0].id, batch[0]);
                }
            }
        }
        scrollToBottom(true);
        loadConversations();
        if ($(window).width() <= 768) $('#sidebar-backdrop').click();
    } catch {
        $c.empty().append('<div class="text-center mt-5 text-danger">Failed to load conversation.</div>');
    }
}

export function initSidebar() {
    loadConversations();
    loadFolders();

    // Mobile sidebar toggle
    $('#mobile-sidebar-toggle').on('click', () => { $('#sidebar').toggleClass('show'); $('#sidebar-backdrop').toggleClass('show'); });
    $('#sidebar-backdrop').on('click', () => { $('#sidebar').removeClass('show'); $('#sidebar-backdrop').removeClass('show'); });

    // Folders
    $(document).on('click', '.folder-header', function () {
        $(`#folder-items-${$(this).data('id')}`).toggleClass('d-none');
        $(this).find('i.fa-folder').toggleClass('fa-folder-open');
    });

    $('#add-folder-btn').on('click', async () => {
        const name = await showPromptDialog({ title: 'Create Folder', label: 'Folder name', placeholder: 'e.g. Architecture', confirmText: 'Create' });
        if (!name) return;
        try { await apiJson('/api/v1/folders', { method: 'POST', body: { name } }); showToast('Folder created.', 'success'); loadFolders(); }
        catch (err) { showToast(err.message, 'danger'); }
    });

    $(document).on('click', '.delete-folder-btn', async function (e) {
        e.stopPropagation();
        const id = $(this).data('id');
        if (!await showConfirmDialog({ title: 'Delete Folder', message: 'Delete this folder? Chats inside will move back to Recent.', confirmText: 'Delete', variant: 'danger' })) return;
        try { await apiJson(`/api/v1/folders/${id}`, { method: 'DELETE' }); showToast('Folder deleted.', 'success'); loadFolders(); loadConversations(); }
        catch (err) { showToast(err.message, 'danger'); }
    });

    // New Chat & Open Chat
    $('.new-chat-btn').on('click', () => {
        state.currentConversationId = null;
        state.userMessageIndex = 0;
        window.history.pushState({}, '', '/chat');
        const userName = window.serverData?.userName || 'User';
        $('#chat-container').empty().append(`
            <div id="greeting-box" class="flex-grow-1 d-flex flex-column align-items-center justify-content-center text-center pb-5 animate__animated animate__fadeIn">
                <h1 class="display-4 fw-bold mb-3" style="background: linear-gradient(to right, #4285f4, #d96570); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Hello, ${escapeHtml(userName)}</h1>
                <p class="lead text-muted">How can I help you today?</p>
            </div>
        `);
        loadConversations();
        if ($(window).width() <= 768) $('#sidebar-backdrop').click();
    });

    $(document).on('click', '.sidebar-chat-title', function () {
        loadConversation($(this).closest('.history-item').data('id'));
    });

    // Chat Actions Modal
    let activeActionConvId = null;
    let activeActionUrl = null;
    const actionsModal = new bootstrap.Modal(document.getElementById('chatActionsModal'));

    $(document).on('click', '.open-chat-actions', async function (e) {
        e.stopPropagation();
        activeActionConvId = $(this).data('conv-id');
        activeActionUrl = $(this).data('conv-url');
        const title = $(this).data('conv-title');
        const currentFolderId = $(this).data('folder-id');

        const open = async () => {
            $('#chatActionsTitle').text(title);
            $('#action-url-display').val(activeActionUrl);
            $('#modal-new-folder-name').val('');
            $('.modal-move-folder-none').toggleClass('bg-primary bg-opacity-10 fw-bold', !currentFolderId);
            const $fl = $('#modal-folder-list').empty();
            try {
                const folders = await apiJson('/api/v1/folders');
                folders.forEach(f => {
                    const isCur = f.id == currentFolderId;
                    $fl.append(`<a href="#" class="list-group-item list-group-item-themed list-group-item-action d-flex align-items-center gap-2 px-4 py-2 modal-move-folder ${isCur ? 'bg-primary bg-opacity-10 fw-bold' : ''}" data-folder-id="${f.id}"><i class="fa-solid fa-folder text-warning opacity-75"></i><span>${escapeHtml(f.name)}</span>${isCur ? '<i class="fa-solid fa-check ms-auto text-primary"></i>' : ''}</a>`);
                });
            } catch { /* ignore */ }
            actionsModal.show();
        };

        const $pm = $(this).closest('.modal');
        if ($pm.length && $pm.hasClass('show')) { $pm.one('hidden.bs.modal', open); bootstrap.Modal.getInstance($pm[0])?.hide(); }
        else open();
    });

    $('#action-copy-url').on('click', () => {
        navigator.clipboard.writeText(activeActionUrl).then(() => showToast('Share link copied.', 'success'));
    });

    async function moveChatToFolder(convId, folderId) {
        await apiJson(`/api/v1/conversations/${convId}/folder`, { method: 'PATCH', body: { folder_id: folderId } });
        actionsModal.hide(); loadFolders(); loadConversations();
    }
    $(document).on('click', '.modal-move-folder-none', e => { e.preventDefault(); moveChatToFolder(activeActionConvId, null); });
    $(document).on('click', '.modal-move-folder', function (e) { e.preventDefault(); moveChatToFolder(activeActionConvId, $(this).data('folder-id')); });

    $('#modal-create-folder-btn').on('click', async () => {
        const name = ($('#modal-new-folder-name').val() || '').trim();
        if (!name) return;
        const res = await apiJson('/api/v1/folders', { method: 'POST', body: { name } });
        await moveChatToFolder(activeActionConvId, res.id);
    });

    $('#modal-new-folder-name').on('keypress', e => {
        if (e.which === 13) { e.preventDefault(); $('#modal-create-folder-btn').click(); }
    });

    $('#action-delete-chat').on('click', async e => {
        e.preventDefault();
        actionsModal.hide();
        if (!await showConfirmDialog({ title: 'Delete Conversation', message: 'Permanently delete this conversation?', confirmText: 'Delete', variant: 'danger' })) return;
        await apiJson(`/api/v1/conversations/${activeActionConvId}`, { method: 'DELETE' });
        showToast('Conversation deleted.', 'success');
        if (state.currentConversationId == activeActionConvId) $('.new-chat-btn').click();
        else loadConversations();
    });

    // Branching
    $(document).on('click', '.branch-msg-btn', async function (e) {
        e.preventDefault();
        const msgId = $(this).data('msg-id');
        if (!state.currentConversationId || !msgId) return;
        if (!await showConfirmDialog({ title: 'Branch Conversation', message: 'Create a new branched chat starting with all messages up to this point?', confirmText: 'Branch Chat' })) return;
        try {
            const res = await apiJson(`/api/v1/conversations/${state.currentConversationId}/branch`, { method: 'POST', body: { message_id: msgId } });
            showToast('Conversation branched!', 'success');
            if (res.uuid) { window.history.pushState({}, '', `/c/${res.uuid}`); loadConversation(res.uuid); }
            else loadConversation(res.conversation_id);
        } catch (err) { showToast(err.message, 'danger'); }
    });

    // Global History Pagination
    let historyPage = 1, historySearch = '', searchTimer = null;
    async function loadPaginatedHistory() {
        $('#allHistoryList').html('<div class="text-center text-muted my-4"><i class="fa-solid fa-circle-notch fa-spin fa-2x"></i></div>');
        const res = await apiJson(`/api/v1/conversations/paginated?page=${historyPage}&search=${encodeURIComponent(historySearch)}`);
        const $list = $('#allHistoryList').empty();
        if (!res.data?.length) {
            $list.html('<div class="text-center text-muted my-4">No conversations found.</div>');
            $('#historyPageInfo').text('Page 0 of 0');
            $('#historyPrevBtn, #historyNextBtn').prop('disabled', true);
            return;
        }
        res.data.forEach(c => {
            const url = `${window.location.origin}/c/${c.uuid}`;
            const dateStr = c.updated_at ? new Date(c.updated_at).toLocaleDateString('en-GB', { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '';
            const folderBadge = c.folder_id ? '<span class="badge bg-warning bg-opacity-25 text-warning-emphasis"><i class="fa-solid fa-folder me-1"></i>Folder</span>' : '';
            $list.append(`
                <div class="card shadow-sm border border-themed rounded-3 mb-2 bg-themed">
                    <div class="card-body p-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                        <div class="flex-grow-1 overflow-hidden">
                            <h6 class="mb-1 text-truncate"><a href="${url}" class="text-decoration-none text-themed fw-bold">${escapeHtml(c.title || 'New Chat')}</a></h6>
                            <div class="text-muted small d-flex flex-wrap gap-3">
                                ${dateStr ? `<span><i class="fa-regular fa-clock me-1"></i>${escapeHtml(dateStr)}</span>` : ''}
                                <span><i class="fa-solid fa-microchip me-1"></i>${escapeHtml(c.models ? c.models.split(',').join(' • ') : 'No AI interaction')}</span>
                                ${folderBadge}
                            </div>
                        </div>
                        <div class="d-flex gap-2 flex-shrink-0">
                            <a href="${url}" class="btn btn-sm btn-primary rounded-pill px-3">Open</a>
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 copy-history-link-btn" data-url="${url}" title="Copy link"><i class="fa-solid fa-link"></i></button>
                            <button class="btn btn-link p-0 text-muted history-dots open-chat-actions" data-conv-id="${c.id}" data-conv-title="${escapeHtml(c.title || 'New Chat')}" data-conv-url="${url}" data-folder-id="${c.folder_id || ''}"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                        </div>
                    </div>
                </div>
            `);
        });
        $('#historyPageInfo').text(`Page ${res.page} of ${res.pages}`);
        $('#historyPrevBtn').prop('disabled', res.page <= 1);
        $('#historyNextBtn').prop('disabled', res.page >= res.pages);
    }

    $('#allHistoryModal').on('show.bs.modal', () => { historyPage = 1; historySearch = ''; $('#historySearchInput').val(''); loadPaginatedHistory(); });
    $('#historySearchInput').on('input', function () { historySearch = $(this).val(); historyPage = 1; clearTimeout(searchTimer); searchTimer = setTimeout(loadPaginatedHistory, 300); });
    $('#historyPrevBtn').on('click', () => { if (historyPage > 1) { historyPage--; loadPaginatedHistory(); } });
    $('#historyNextBtn').on('click', () => { historyPage++; loadPaginatedHistory(); });
    $(document).on('click', '.copy-history-link-btn', function () {
        const url = $(this).data('url');
        if (url) navigator.clipboard.writeText(url).then(() => showToast('Conversation link copied.', 'success'));
    });

    // Thread Export (Markdown, JSON, YAML, XML, PDF)
    $(document).on('click', '.export-chat-btn', async function (e) {
        e.preventDefault();
        if (!state.currentConversationId) { showToast('Please select or start a conversation first.', 'warning'); return; }
        const format = $(this).data('format');
        try {
            const data = await apiJson(`/api/v1/conversations/${state.currentConversationId}`);
            const base = ((data.title && data.title !== 'New Chat') ? data.title.replace(/[^a-z0-9]/gi, '_').toLowerCase() : 'chat_export') + '_' + new Date().toISOString().slice(0, 10);

            if (format === 'markdown') {
                let md = `# ${data.title || 'Conversation'}\n\n`;
                (data.messages || []).forEach(m => {
                    const who = m.role === 'user' ? 'User' : (m.model_name || 'AI');
                    md += `## ${who}\n\n${m.content || ''}\n\n---\n\n`;
                });
                downloadBlob(new Blob([md], { type: 'text/markdown;charset=utf-8' }), `${base}.md`);
            } else if (format === 'json') {
                downloadBlob(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }), `${base}.json`);
            } else if (format === 'yaml') {
                if (typeof jsyaml === 'undefined') { showToast('YAML library still loading.', 'warning'); return; }
                downloadBlob(new Blob([jsyaml.dump(data)], { type: 'text/yaml' }), `${base}.yaml`);
            } else if (format === 'xml') {
                let xml = `<?xml version="1.0" encoding="UTF-8"?>\n<conversation>\n  <title>${escapeXml(data.title || '')}</title>\n  <messages>\n`;
                (data.messages || []).forEach(m => { xml += `    <message><role>${escapeXml(m.role)}</role><model_name>${escapeXml(m.model_name || '')}</model_name><content>${escapeXml(m.content || '')}</content></message>\n`; });
                xml += `  </messages>\n</conversation>`;
                downloadBlob(new Blob([xml], { type: 'application/xml' }), `${base}.xml`);
            } else if (format === 'pdf') {
                if (typeof html2pdf === 'undefined') { showToast('PDF library still loading.', 'warning'); return; }
                const el = document.createElement('div');
                el.style.cssText = 'padding:20px;font-family:Arial,sans-serif;color:#333;line-height:1.6;';
                let html = `<h2>${escapeHtml(data.title || 'Conversation')}</h2>`;
                (data.messages || []).forEach(m => { html += `<div style="margin-bottom:16px;padding:12px;border:1px solid #eee;border-radius:8px;"><strong>${escapeHtml(m.role === 'user' ? 'User' : (m.model_name || 'AI'))}</strong><div>${renderSafeMarkdown(m.content || '')}</div></div>`; });
                el.innerHTML = html;
                await html2pdf().set({ margin: 10, filename: `${base}.pdf`, html2canvas: { scale: 2, useCORS: true }, jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' } }).from(el).save();
            }
            showToast(`Exported as ${format.toUpperCase()}.`, 'success');
        } catch (err) {
            showToast(err.message || 'Export failed.', 'danger');
        }
    });
}
