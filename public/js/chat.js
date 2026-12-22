$(document).ready(function() {
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="X-CSRF-TOKEN"]').attr('content')
        }
    });

    const $chatInput = $('#chat-input');
    const $chatContainer = $('#chat-container');
    const $inputWrapper = $('#input-wrapper');
    const $filePreviewArea = $('#file-preview-area');
    const $sidebar = $('#sidebar');
    const $sidebarBackdrop = $('#sidebar-backdrop');
    const $mobileSidebarToggle = $('#mobile-sidebar-toggle');
    let attachedFiles = [];
    let activePersonaId = 0;
    let userMessageIndex = 0; // tracks position of user messages in current conversation
    let currentConversationId = null;
    let currentChatRequest = null;
    let userHasScrolledUp = false;
    const $sidebarHistoryList = $('#sidebar-history-list');

    $chatContainer.on('scroll', function() {
        const threshold = 50; // pixels from the bottom
        const isAtBottom = this.scrollTop + this.clientHeight >= this.scrollHeight - threshold;
        userHasScrolledUp = !isAtBottom;
    });

    // --- Artifact Registry & Rich Content State ---
    window.mcArtifacts = {};
    window.mcResponseGroups = {};
    window.allPersonas = [];
    let artifactSeq = 0;
    let mermaidSeq = 0;
    let preferredViewMode = localStorage.getItem('workspace-view-mode') || 'grid';
    let preferredGridCols = localStorage.getItem('workspace-grid-cols') || 'auto';

    if (typeof mermaid !== 'undefined') {
        mermaid.initialize({
            startOnLoad: false,
            theme: (localStorage.getItem('chat-theme') === 'white' || localStorage.getItem('chat-theme') === 'solarized') ? 'default' : 'dark',
            securityLevel: 'strict',
        });
    }

    const PREVIEWABLE_LANGS = new Set(['html', 'htm', 'svg', 'mermaid', 'css', 'js', 'javascript', 'latex', 'tex', 'math']);

    // --- Marked.js & Prism Configuration ---
    const renderer = new marked.Renderer();

    // Custom renderer for code blocks with Copy + Live Preview buttons (and inline Mermaid)
    renderer.code = function(code, language) {
        const lang = (language || '').trim().toLowerCase();
        const validLang = !!(lang && Prism.languages[lang]);
        const highlighted = validLang
            ? Prism.highlight(code, Prism.languages[lang], lang)
            : code.replace(/[<>&"']/g, m => ({'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;',"'":"&#39;"}[m]));
        const langClass = validLang ? `language-${lang}` : '';
        const langLabel = lang ? lang.toUpperCase() : 'CODE';
        const langIcons = {
            js:'fa-brands fa-js', javascript:'fa-brands fa-js', ts:'fa-solid fa-code', typescript:'fa-solid fa-code',
            py:'fa-brands fa-python', python:'fa-brands fa-python', php:'fa-brands fa-php',
            html:'fa-brands fa-html5', htm:'fa-brands fa-html5', css:'fa-brands fa-css3-alt',
            svg:'fa-solid fa-bezier-curve', mermaid:'fa-solid fa-diagram-project',
            latex:'fa-solid fa-square-root-variable', tex:'fa-solid fa-square-root-variable', math:'fa-solid fa-square-root-variable',
            json:'fa-solid fa-brackets-curly', md:'fa-brands fa-markdown'
        };
        const iconClass = langIcons[lang] || 'fa-solid fa-code';

        const artId = 'art_' + (++artifactSeq);
        window.mcArtifacts[artId] = { code: code, language: lang || 'text' };

        const canPreview = PREVIEWABLE_LANGS.has(lang);
        const previewBtn = canPreview
            ? `<button type="button" class="btn btn-sm btn-primary preview-artifact-btn py-0 px-2 d-flex align-items-center gap-1" data-artifact-id="${artId}" style="font-size: 0.75rem;">
                    <i class="fa-solid fa-play"></i> Preview
               </button>`
            : '';

        const inlineMermaid = lang === 'mermaid'
            ? `<div class="mermaid-inline-stage mermaid-inline-target" data-artifact-id="${artId}" data-rendered="false"><span class="text-muted small"><i class="fa-solid fa-circle-notch fa-spin me-1"></i>Rendering diagram...</span></div>`
            : '';

        return `
            <div class="card code-block-card bg-dark text-light mb-3 border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
                <div class="card-header bg-black bg-opacity-25 d-flex justify-content-between align-items-center py-2 border-bottom border-light border-opacity-10">
                    <span class="badge bg-secondary bg-opacity-50 text-light px-2 py-1"><i class="${iconClass} me-1"></i>${langLabel}</span>
                    <div class="d-flex align-items-center gap-2">
                        ${previewBtn}
                        <button type="button" class="btn btn-sm btn-outline-light copy-code-btn py-0 px-2 d-flex align-items-center gap-1" onclick="copyToClipboard(this)" style="font-size: 0.75rem;">
                            <i class="fa-regular fa-copy"></i> Copy
                        </button>
                    </div>
                </div>
                ${inlineMermaid}
                <div class="card-body p-0">
                    <pre class="${langClass} m-0 p-3" style="background-color: #212529 !important;"><code>${highlighted}</code></pre>
                </div>
            </div>
        `;
    };

    marked.setOptions({
        renderer: renderer,
        highlight: function(code, lang) {
            if (Prism.languages[lang]) {
                return Prism.highlight(code, Prism.languages[lang], lang);
            }
            return code;
        },
        breaks: true,
        gfm: true
    });

    window.renderSafeMarkdown = function(content) {
        if (!content) return '';
        const raw = marked.parse(content);
        return (typeof DOMPurify !== 'undefined')
            ? DOMPurify.sanitize(raw, { ADD_ATTR: ['data-artifact-id', 'data-rendered', 'onclick'] })
            : raw;
    };

    // Post-process rendered markdown for KaTeX math and inline Mermaid diagrams
    window.enhanceRichContent = function($root) {
        if (!$root || !$root.length) return;
        const rootEl = $root[0];

        // 1. KaTeX auto-render
        if (typeof renderMathInElement === 'function') {
            try {
                renderMathInElement(rootEl, {
                    delimiters: [
                        { left: '$$', right: '$$', display: true },
                        { left: '\\[', right: '\\]', display: true },
                        { left: '$', right: '$', display: false },
                        { left: '\\(', right: '\\)', display: false },
                    ],
                    throwOnError: false,
                    ignoredTags: ['script', 'noscript', 'style', 'textarea', 'pre', 'code'],
                });
            } catch (e) {
                // Ignore malformed LaTeX
            }
        }

        // 2. Inline Mermaid diagrams
        if (typeof mermaid !== 'undefined') {
            $root.find('.mermaid-inline-target[data-rendered="false"]').each(function() {
                const $el = $(this);
                const artId = $el.data('artifact-id');
                const art = window.mcArtifacts[artId];
                $el.attr('data-rendered', 'true');
                if (!art || !art.code) return;
                const renderId = 'mmd_inline_' + (++mermaidSeq);
                mermaid.render(renderId, art.code).then(function(res) {
                    $el.html(res.svg);
                }).catch(function() {
                    $el.html('<span class="text-warning small"><i class="fa-solid fa-triangle-exclamation me-1"></i>Diagram syntax error — click Preview or inspect code below.</span>');
                });
            });
        }
    };

    // Global copy function (fixed to find <pre> inside .code-block-card/.card)
    window.copyToClipboard = function(btn) {
        const $btn = $(btn);
        const code = $btn.closest('.code-block-card, .card').find('pre code').text() || $btn.siblings('pre').text();
        navigator.clipboard.writeText(code).then(() => {
            const originalHtml = $btn.html();
            $btn.html('<i class="fa-solid fa-check"></i> Copied!');
            $btn.addClass('text-success');
            setTimeout(() => {
                $btn.html(originalHtml);
                $btn.removeClass('text-success');
            }, 2000);
        });
    };

    // --- Modern Modal Dialogs (replaces native prompt/confirm/alert) ---
    const $appDialogModal = $('#appDialogModal');
    const appDialogInstance = $appDialogModal.length ? new bootstrap.Modal($appDialogModal[0]) : null;

    function showConfirmDialog({ title = 'Confirm', message = 'Are you sure?', confirmText = 'Confirm', variant = 'primary' } = {}) {
        return new Promise((resolve) => {
            if (!appDialogInstance) {
                resolve(true);
                return;
            }
            let settled = false;
            $('#appDialogTitle').text(title);
            $('#appDialogMessage').text(message);
            $('#appDialogInputWrap').addClass('d-none');
            const $confirmBtn = $('#appDialogConfirmBtn');
            $confirmBtn.attr('class', `btn btn-sm btn-${variant} rounded-pill px-4`).text(confirmText);

            const cleanup = () => {
                $confirmBtn.off('click.appdialog');
                $appDialogModal.off('hidden.bs.modal.appdialog');
            };

            $confirmBtn.one('click.appdialog', () => {
                settled = true;
                cleanup();
                appDialogInstance.hide();
                resolve(true);
            });

            $appDialogModal.one('hidden.bs.modal.appdialog', () => {
                if (!settled) {
                    cleanup();
                    resolve(false);
                }
            });

            appDialogInstance.show();
        });
    }

    function showPromptDialog({ title = 'Input', message = '', label = '', placeholder = '', defaultValue = '', confirmText = 'Save' } = {}) {
        return new Promise((resolve) => {
            if (!appDialogInstance) {
                resolve(null);
                return;
            }
            let settled = false;
            $('#appDialogTitle').text(title);
            $('#appDialogMessage').text(message).toggleClass('d-none', !message);
            $('#appDialogInputWrap').removeClass('d-none');
            $('#appDialogInputLabel').text(label).toggleClass('d-none', !label);
            const $input = $('#appDialogInput');
            $input.val(defaultValue).attr('placeholder', placeholder);
            const $confirmBtn = $('#appDialogConfirmBtn');
            $confirmBtn.attr('class', 'btn btn-sm btn-primary rounded-pill px-4').text(confirmText);

            const submit = () => {
                const val = ($input.val() || '').trim();
                settled = true;
                cleanup();
                appDialogInstance.hide();
                resolve(val !== '' ? val : null);
            };

            const cleanup = () => {
                $confirmBtn.off('click.appdialog');
                $input.off('keydown.appdialog');
                $appDialogModal.off('shown.bs.modal.appdialog hidden.bs.modal.appdialog');
            };

            $confirmBtn.on('click.appdialog', submit);
            $input.on('keydown.appdialog', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    submit();
                }
            });
            $appDialogModal.one('shown.bs.modal.appdialog', () => $input.trigger('focus').select());
            $appDialogModal.one('hidden.bs.modal.appdialog', () => {
                if (!settled) {
                    cleanup();
                    resolve(null);
                }
            });

            appDialogInstance.show();
        });
    }

    // Theme Logic
    const savedTheme = localStorage.getItem('chat-theme') || 'solarized';
    applyTheme(savedTheme);

    $('.theme-menu .dropdown-item, .theme-selector-modal .theme-card').on('click', function(e) {
        e.preventDefault();
        const theme = $(this).data('theme');
        applyTheme(theme);
        localStorage.setItem('chat-theme', theme);
        
        if ($(this).hasClass('theme-card')) {
            $('.theme-card').removeClass('active');
            $(this).addClass('active');
        }
    });

    function applyTheme(theme) {
        $('body').attr('data-theme', theme);
        $('.theme-card').removeClass('active');
        $(`.theme-card[data-theme="${theme}"]`).addClass('active');
        
        if (theme === 'white') {
            $('.dropdown-menu').removeClass('dropdown-menu-dark');
        } else {
            $('.dropdown-menu').addClass('dropdown-menu-dark');
        }
    }

    // Modal Trigger
    $('#openSettings, #openSettingsDropdown').on('click', function() {
        $('#settingsModal').modal('show');
    });

    // Auto-resize textarea and count tokens
    $chatInput.on('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 200) + 'px';
        calculateTokens();
    });

    // Handle send button click
    $('#send-btn').on('click', function() {
        sendMessage();
    });

    $('#stop-btn').on('click', function() {
        if (currentChatRequest) {
            currentChatRequest.abort();
        }
    });

    // Handle Enter key (Shift+Enter for newline)
    $chatInput.on('keydown', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    });

    // Track the active conversation across messages


    window.loadFolders = function() {
        $.getJSON('/api/v1/folders', function(data) {
            const $container = $('#folders-container');
            $container.empty();
            
            if (!data || data.length === 0) {
                $container.append('<div class="px-3 py-2 text-muted small">No folders created.</div>');
                return;
            }
            
            // Limit to last 5 folders in sidebar
            const limitedFolders = data.slice(0, 5);
            
            limitedFolders.forEach(folder => {
                $container.append(`
                    <div class="folder-wrapper mb-1">
                        <div class="folder-header d-flex align-items-center p-2 rounded-3 hover-bg-subtle cursor-pointer mx-2" data-id="${folder.id}">
                            <i class="fa-solid fa-folder me-2 text-warning opacity-75"></i>
                            <span class="flex-grow-1 fw-medium small text-truncate">${escapeHtml(folder.name)}</span>
                            <button class="btn btn-link btn-sm p-0 text-danger delete-folder-btn opacity-50" data-id="${folder.id}">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                        <div class="folder-items ps-3 d-none" id="folder-items-${folder.id}"></div>
                    </div>
                `);
            });

            if (data.length > 5) {
                $container.append('<div class="px-3 py-1 text-center"><small class="text-muted" style="cursor:pointer;" data-bs-toggle="modal" data-bs-target="#allHistoryModal">Show all folders...</small></div>');
            }
        });
    };

    $(document).on('click', '.folder-header', function() {
        const id = $(this).data('id');
        $(`#folder-items-${id}`).toggleClass('d-none');
        $(this).find('i.fa-folder').toggleClass('fa-folder-open');
    });

    $('#add-folder-btn').on('click', async function() {
        const name = await showPromptDialog({
            title: 'Create Folder',
            label: 'Folder name',
            placeholder: 'e.g. Backend Architecture',
            confirmText: 'Create'
        });
        if (!name) return;
        $.ajax({
            url: '/api/v1/folders',
            method: 'POST',
            data: JSON.stringify({ name: name }),
            contentType: 'application/json',
            success: function() {
                showToast('Folder created.', 'success');
                window.loadFolders();
            },
            error: function() {
                showToast('Failed to create folder.', 'danger');
            }
        });
    });

    $(document).on('click', '.delete-folder-btn', async function(e) {
        e.stopPropagation();
        const id = $(this).data('id');
        const ok = await showConfirmDialog({
            title: 'Delete Folder',
            message: 'Delete this folder? Any chats inside will be moved back to Recent.',
            confirmText: 'Delete',
            variant: 'danger'
        });
        if (!ok) return;
        $.ajax({
            url: `/api/v1/folders/${id}`,
            method: 'DELETE',
            success: function() {
                showToast('Folder deleted.', 'success');
                window.loadFolders();
                window.loadConversations();
            }
        });
    });

    window.loadConversations = function() {
        const $recentList = $('#recent-chats-list');
        $.getJSON('/api/v1/conversations', function(data) {
            $recentList.find('.history-item, .no-chats').remove();
            $('.folder-items').empty();

            if (!data || data.length === 0) {
                $recentList.append('<div class="px-3 py-2 text-muted no-chats" style="font-size: 0.85rem;">No recent chats.</div>');
                return;
            }

            window.allConversations = data;
            
            let recentCount = 0;
            data.forEach(conv => {
                const isActive = (conv.id == currentConversationId) ? 'bg-secondary bg-opacity-25' : '';
                const chatUrl = `${window.location.origin}/c/${conv.uuid}`;
                const itemHtml = `
                    <div class="history-item d-flex justify-content-between align-items-center ${isActive}" data-id="${conv.id}" data-title="${escapeHtml(conv.title).toLowerCase()}">
                        <span class="text-truncate flex-grow-1 sidebar-chat-title" style="cursor:pointer;" title="${escapeHtml(conv.title)}">${escapeHtml(conv.title || 'New Chat')}</span>
                        <button class="btn btn-link text-muted p-0 sidebar-dots open-chat-actions" 
                                data-conv-id="${conv.id}" 
                                data-conv-title="${escapeHtml(conv.title || 'New Chat')}" 
                                data-conv-url="${chatUrl}"
                                data-folder-id="${conv.folder_id || ''}">
                            <i class="fa-solid fa-ellipsis-vertical" style="font-size: 0.75rem;"></i>
                        </button>
                    </div>
                `;

                if (conv.folder_id) {
                    const $fItems = $(`#folder-items-${conv.folder_id}`);
                    if ($fItems.length && $fItems.children().length < 5) {
                        $fItems.append(itemHtml);
                    }
                } else {
                    if (recentCount < 5) {
                        $recentList.append(itemHtml);
                        recentCount++;
                    }
                }
            });

            if (recentCount >= 5) {
                $recentList.append('<div class="px-3 py-1 text-center"><small class="text-muted" style="cursor:pointer;" data-bs-toggle="modal" data-bs-target="#allHistoryModal">Show all history...</small></div>');
            }
        });
    }

    window.loadConversations();
    window.loadFolders();

    // ── Chat Actions Modal ───────────────────────────────────────────────
    let activeActionConvId = null;
    let activeActionUrl = null;
    const $actionsModal = $('#chatActionsModal');
    const actionsModalInstance = new bootstrap.Modal($actionsModal[0]);

    $(document).on('click', '.open-chat-actions', function(e) {
        e.stopPropagation();
        activeActionConvId = $(this).data('conv-id');
        activeActionUrl = $(this).data('conv-url');
        const title = $(this).data('conv-title');
        const currentFolderId = $(this).data('folder-id');
        
        function openActionsModal() {
            $('#chatActionsTitle').text(title);
            $('#action-url-display').val(activeActionUrl);
            $('#modal-new-folder-name').val('');

            // Highlight current folder
            $('.modal-move-folder-none').toggleClass('bg-primary bg-opacity-10 fw-bold', !currentFolderId);

            const $folderList = $('#modal-folder-list');
            $folderList.empty();
            $.getJSON('/api/v1/folders', function(folders) {
                folders.forEach(f => {
                    const isCurrent = (f.id == currentFolderId);
                    const activeClass = isCurrent ? 'bg-primary bg-opacity-10 fw-bold' : '';
                    const checkIcon = isCurrent ? '<i class="fa-solid fa-check ms-auto text-primary"></i>' : '';
                    
                    $folderList.append(`
                        <a href="#" class="list-group-item list-group-item-themed list-group-item-action d-flex align-items-center gap-2 px-4 py-2 modal-move-folder ${activeClass}" data-folder-id="${f.id}">
                            <i class="fa-solid fa-folder text-warning opacity-75"></i> 
                            <span>${escapeHtml(f.name)}</span>
                            ${checkIcon}
                        </a>
                    `);
                });
                actionsModalInstance.show();
            });
        }

        // If triggered from inside another modal (e.g. All History), wait for it to close
        const $parentModal = $(this).closest('.modal');
        if ($parentModal.length && $parentModal.hasClass('show')) {
            $parentModal.one('hidden.bs.modal', function() {
                openActionsModal();
            });
            bootstrap.Modal.getInstance($parentModal[0])?.hide();
        } else {
            openActionsModal();
        }
    });

    // Copy URL
    $('#action-copy-url').on('click', function(e) {
        e.preventDefault();
        const $btn = $(this);
        navigator.clipboard.writeText(activeActionUrl).then(() => {
            $btn.find('i').removeClass('fa-copy').addClass('fa-check text-success');
            setTimeout(() => {
                $btn.find('i').removeClass('fa-check text-success').addClass('fa-copy');
            }, 1500);
        });
    });

    // Move to folder (None / Recent)
    $(document).on('click', '.modal-move-folder-none', function(e) {
        e.preventDefault();
        moveChatToFolder(activeActionConvId, null);
    });

    // Move to a named folder
    $(document).on('click', '.modal-move-folder', function(e) {
        e.preventDefault();
        const folderId = $(this).data('folder-id');
        moveChatToFolder(activeActionConvId, folderId);
    });

    // Create folder inline and immediately move chat into it
    $('#modal-create-folder-btn').on('click', function() {
        const name = $('#modal-new-folder-name').val().trim();
        if (!name) return;
        const $btn = $(this);
        $btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i>');
        $.ajax({
            url: '/api/v1/folders',
            method: 'POST',
            data: JSON.stringify({ name: name }),
            contentType: 'application/json',
            success: function(res) {
                const newFolderId = res.id;
                moveChatToFolder(activeActionConvId, newFolderId);
                window.loadFolders();
            },
            complete: function() {
                $btn.prop('disabled', false).html('<i class="fa-solid fa-plus"></i>');
                $('#modal-new-folder-name').val('');
            }
        });
    });

    // Enter key in the folder name field triggers create
    $('#modal-new-folder-name').on('keypress', function(e) {
        if (e.which === 13) {
            e.preventDefault();
            $('#modal-create-folder-btn').click();
        }
    });

    function moveChatToFolder(convId, folderId) {
        $.ajax({
            url: `/api/v1/conversations/${convId}/folder`,
            method: 'PATCH',
            data: JSON.stringify({ folder_id: folderId }),
            contentType: 'application/json',
            success: function() {
                actionsModalInstance.hide();
                window.loadFolders();
                window.loadConversations();
            }
        });
    }

    // Delete chat
    $('#action-delete-chat').on('click', async function(e) {
        e.preventDefault();
        actionsModalInstance.hide();
        const ok = await showConfirmDialog({
            title: 'Delete Conversation',
            message: 'Permanently delete this conversation and all its messages?',
            confirmText: 'Delete',
            variant: 'danger'
        });
        if (!ok) return;
        $.ajax({
            url: `/api/v1/conversations/${activeActionConvId}`,
            method: 'DELETE',
            success: function() {
                showToast('Conversation deleted.', 'success');
                if (currentConversationId == activeActionConvId) {
                    $('.new-chat-btn').click();
                } else {
                    window.loadConversations();
                }
            }
        });
    });

    $(document).on('click', '.sidebar-chat-title', function() {
        const id = $(this).closest('.history-item').data('id');
        loadConversation(id);
    });

    $(document).on('click', '.delete-chat-btn', async function() {
        const id = $(this).data('id');
        const ok = await showConfirmDialog({
            title: 'Delete Conversation',
            message: 'Permanently delete this conversation?',
            confirmText: 'Delete',
            variant: 'danger'
        });
        if (!ok) return;
        $.ajax({
            url: `/api/v1/conversations/${id}`,
            method: 'DELETE',
            success: function() {
                showToast('Conversation deleted.', 'success');
                if (currentConversationId == id) {
                    $('.new-chat-btn').click();
                } else {
                    window.loadConversations();
                }
            }
        });
    });

    $('.new-chat-btn').on('click', function() {
        currentConversationId = null;
        userMessageIndex = 0;
        window.history.pushState({}, '', '/');
        
        const userName = (window.serverData && window.serverData.userName) ? window.serverData.userName : 'User';
        $chatContainer.empty().append(`
            <div id="greeting-box" class="flex-grow-1 d-flex flex-column align-items-center justify-content-center text-center pb-5 animate__animated animate__fadeIn">
                <h1 class="display-4 fw-bold mb-3" style="background: linear-gradient(to right, #4285f4, #d96570); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Hello, ${userName}</h1>
                <p class="lead text-muted">How can I help you today?</p>
            </div>
        `);
        window.loadConversations();
        if ($(window).width() <= 768) $sidebarBackdrop.click();
    });

    // --- Collapsible Reasoning Traces ---
    function extractInlineReasoning(text) {
        if (!text) return { content: '', reasoning: '' };
        const captured = [];
        let cleaned = text;
        const patterns = [
            /<think>([\s\S]*?)<\/think>/gi,
            /<thought>([\s\S]*?)<\/thought>/gi,
            /\[THOUGHT\]([\s\S]*?)\[\/THOUGHT\]/gi,
        ];
        patterns.forEach(rx => {
            cleaned = cleaned.replace(rx, (_, inner) => {
                if (inner && inner.trim()) captured.push(inner.trim());
                return '';
            });
        });
        return { content: cleaned.trim(), reasoning: captured.join('\n\n').trim() };
    }

    function formatReasoningDuration(ms) {
        if (!ms || ms <= 0) return 'Reasoning Trace';
        const sec = (ms / 1000);
        return sec < 10 ? `Thought for ${sec.toFixed(1)}s` : `Thought for ${Math.round(sec)}s`;
    }

    function buildReasoningAccordionHtml(reasoning, reasoningMs) {
        if (!reasoning || !reasoning.trim()) return '';
        const label = formatReasoningDuration(reasoningMs);
        const rendered = renderSafeMarkdown(reasoning);
        return `
            <details class="reasoning-accordion">
                <summary>
                    <i class="fa-solid fa-brain text-primary"></i>
                    <span>${escapeHtml(label)}</span>
                    <i class="fa-solid fa-chevron-down reasoning-chevron"></i>
                </summary>
                <div class="reasoning-accordion-body markdown-body">${rendered}</div>
            </details>
        `;
    }

    // --- Line-Based LCS Diff Engine (Zero-dependency) ---
    function computeLineDiff(leftText, rightText) {
        const a = (leftText || '').split('\n');
        const b = (rightText || '').split('\n');
        // Safety cap for huge outputs so UI never freezes
        const MAX_LINES = 600;
        const aSlice = a.slice(0, MAX_LINES);
        const bSlice = b.slice(0, MAX_LINES);
        const m = aSlice.length;
        const n = bSlice.length;

        // LCS DP table
        const dp = Array.from({ length: m + 1 }, () => new Uint16Array(n + 1));
        for (let i = m - 1; i >= 0; i--) {
            for (let j = n - 1; j >= 0; j--) {
                if (aSlice[i] === bSlice[j]) {
                    dp[i][j] = dp[i + 1][j + 1] + 1;
                } else {
                    dp[i][j] = dp[i + 1][j] >= dp[i][j + 1] ? dp[i + 1][j] : dp[i][j + 1];
                }
            }
        }

        const ops = [];
        let i = 0, j = 0, added = 0, removed = 0;
        while (i < m && j < n) {
            if (aSlice[i] === bSlice[j]) {
                ops.push({ type: 'eq', leftNum: i + 1, rightNum: j + 1, text: aSlice[i] });
                i++; j++;
            } else if (dp[i + 1][j] >= dp[i][j + 1]) {
                ops.push({ type: 'del', leftNum: i + 1, rightNum: '', text: aSlice[i] });
                removed++; i++;
            } else {
                ops.push({ type: 'add', leftNum: '', rightNum: j + 1, text: bSlice[j] });
                added++; j++;
            }
        }
        while (i < m) {
            ops.push({ type: 'del', leftNum: i + 1, rightNum: '', text: aSlice[i] });
            removed++; i++;
        }
        while (j < n) {
            ops.push({ type: 'add', leftNum: '', rightNum: j + 1, text: bSlice[j] });
            added++; j++;
        }

        return { ops, added, removed, truncated: (a.length > MAX_LINES || b.length > MAX_LINES) };
    }

    function renderDiffHtml(leftEntry, rightEntry) {
        const { ops, added, removed, truncated } = computeLineDiff(leftEntry?.content || '', rightEntry?.content || '');
        const linesHtml = ops.map(op => {
            const cls  = op.type === 'add' ? 'diff-add' : (op.type === 'del' ? 'diff-del' : '');
            const sign = op.type === 'add' ? '+' : (op.type === 'del' ? '-' : ' ');
            const num  = op.type === 'add' ? op.rightNum : op.leftNum;
            return `<div class="diff-line ${cls}"><span class="diff-line-num">${num}</span><span class="diff-line-sign">${sign}</span><span class="diff-line-text">${escapeHtml(op.text)}</span></div>`;
        }).join('');

        return {
            statsHtml: `<span class="badge bg-success bg-opacity-25 text-success">+${added}</span> <span class="badge bg-danger bg-opacity-25 text-danger">-${removed}</span>${truncated ? ' <span class="badge bg-warning text-dark">Truncated at 600 lines</span>' : ''}`,
            bodyHtml: `<div class="diff-output">${linesHtml || '<div class="p-3 text-muted small">No differences.</div>'}</div>`
        };
    }

    // --- Workspace Multi-Model Group Renderer (Grid / Tabs / Diff) ---
    function getGridColClass(count, gridColsMode) {
        if (gridColsMode === '2') return 'col-12 col-md-6';
        if (gridColsMode === '3') return 'col-12 col-md-4';
        if (count === 1) return 'col-12';
        if (count === 2) return 'col-12 col-md-6';
        if (count === 3) return 'col-12 col-md-4';
        if (count === 4) return 'col-12 col-md-6 col-xl-3';
        return 'col-12 col-md-4 col-xl-2';
    }

    function buildWorkspaceToolbarHtml(groupId, entryCount, activeMode, gridColsMode) {
        const showDiff = entryCount >= 2;
        const showColToggle = activeMode === 'grid' && entryCount >= 2;
        return `
            <div class="workspace-view-toolbar" data-group-id="${groupId}">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <div class="btn-group btn-group-sm" role="group" aria-label="Workspace view mode">
                        <button type="button" class="btn btn-outline-secondary ws-mode-btn ${activeMode === 'grid' ? 'active' : ''}" data-group-id="${groupId}" data-mode="grid" title="Side-by-Side Grid">
                            <i class="fa-solid fa-table-columns me-1"></i>Grid
                        </button>
                        <button type="button" class="btn btn-outline-secondary ws-mode-btn ${activeMode === 'tabs' ? 'active' : ''}" data-group-id="${groupId}" data-mode="tabs" title="Tabbed View">
                            <i class="fa-solid fa-folder-tree me-1"></i>Tabs
                        </button>
                        ${showDiff ? `
                        <button type="button" class="btn btn-outline-secondary ws-mode-btn ${activeMode === 'diff' ? 'active' : ''}" data-group-id="${groupId}" data-mode="diff" title="Compare Two Responses">
                            <i class="fa-solid fa-code-compare me-1"></i>Diff
                        </button>` : ''}
                    </div>
                    ${showColToggle ? `
                    <div class="btn-group btn-group-sm ws-cols-group" role="group" aria-label="Grid columns">
                        <button type="button" class="btn btn-outline-secondary ws-cols-btn ${gridColsMode === 'auto' ? 'active' : ''}" data-group-id="${groupId}" data-cols="auto">Auto</button>
                        <button type="button" class="btn btn-outline-secondary ws-cols-btn ${gridColsMode === '2' ? 'active' : ''}" data-group-id="${groupId}" data-cols="2">2-Col</button>
                        <button type="button" class="btn btn-outline-secondary ws-cols-btn ${gridColsMode === '3' ? 'active' : ''}" data-group-id="${groupId}" data-cols="3">3-Col</button>
                    </div>` : ''}
                </div>
                <span class="text-muted small d-none d-sm-inline">${entryCount} response${entryCount === 1 ? '' : 's'}</span>
            </div>
        `;
    }

    function renderWorkspaceGroupBody(groupId) {
        const group = window.mcResponseGroups[groupId];
        if (!group) return;
        const $host = $(`#${groupId} .workspace-group-body`);
        if (!$host.length) return;

        const allEntries = group.master ? [...group.workers, group.master] : [...group.workers];
        const mode = group.mode || preferredViewMode || 'grid';
        const cols = group.cols || preferredGridCols || 'auto';

        let html = buildWorkspaceToolbarHtml(groupId, allEntries.length, mode, cols);

        if (mode === 'tabs') {
            const activeTabIdx = Math.min(group.activeTab || 0, allEntries.length - 1);
            const tabsNav = allEntries.map((entry, idx) => {
                const icon = entry.isMaster ? 'fa-star text-warning' : (providerIcons[entry.provider] || 'fa-microchip');
                return `
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link ws-tab-btn ${idx === activeTabIdx ? 'active' : ''}" data-group-id="${groupId}" data-tab-idx="${idx}">
                            <i class="fa-solid ${icon} me-1"></i>${escapeHtml(entry.label)}
                            ${entry.error ? '<span class="badge bg-danger ms-1">Err</span>' : ''}
                        </button>
                    </li>`;
            }).join('');

            const activeEntry = allEntries[activeTabIdx];
            const reasoningHtml = buildReasoningAccordionHtml(activeEntry.reasoning, activeEntry.reasoning_ms);
            const contentHtml   = renderSafeMarkdown(activeEntry.error ? `⚠️ **Error:** ${activeEntry.error}` : (activeEntry.content || '*(No response)*'));

            html += `
                <ul class="nav nav-tabs workspace-tabs-nav mb-0">${tabsNav}</ul>
                <div class="kanban-card border-top-0" style="border-radius: 0 0 16px 16px;">
                    <div class="kanban-header d-flex justify-content-between align-items-center">
                        <div>
                            <i class="fa-solid ${activeEntry.isMaster ? 'fa-star text-warning' : (providerIcons[activeEntry.provider] || 'fa-microchip')} me-1"></i>
                            ${escapeHtml(activeEntry.label)}
                        </div>
                        <button type="button" class="btn btn-link p-0 copy-kanban-btn text-secondary opacity-75 hover-opacity-100" title="Copy response"><i class="fa-regular fa-copy" style="font-size:0.8rem;"></i></button>
                    </div>
                    <div class="kanban-body markdown-body">${reasoningHtml}${contentHtml}</div>
                </div>
            `;
        } else if (mode === 'diff' && allEntries.length >= 2) {
            const leftIdx  = group.diffLeft  != null ? Math.min(group.diffLeft, allEntries.length - 1) : 0;
            const rightIdx = group.diffRight != null ? Math.min(group.diffRight, allEntries.length - 1) : (allEntries.length > 1 ? 1 : 0);
            const optionsLeft  = allEntries.map((e, i) => `<option value="${i}" ${i === leftIdx ? 'selected' : ''}>${escapeHtml(e.label)}</option>`).join('');
            const optionsRight = allEntries.map((e, i) => `<option value="${i}" ${i === rightIdx ? 'selected' : ''}>${escapeHtml(e.label)}</option>`).join('');
            const diff = renderDiffHtml(allEntries[leftIdx], allEntries[rightIdx]);

            html += `
                <div class="workspace-diff-panel mb-2">
                    <div class="workspace-diff-controls">
                        <span class="small fw-semibold text-muted"><i class="fa-solid fa-code-compare me-1"></i>Compare:</span>
                        <select class="form-select form-select-sm ws-diff-select" data-group-id="${groupId}" data-side="left">${optionsLeft}</select>
                        <i class="fa-solid fa-arrow-right text-muted small"></i>
                        <select class="form-select form-select-sm ws-diff-select" data-group-id="${groupId}" data-side="right">${optionsRight}</select>
                        <div class="ms-auto d-flex align-items-center gap-2">${diff.statsHtml}</div>
                    </div>
                    ${diff.bodyHtml}
                </div>
            `;
        } else {
            // Side-by-Side Grid View
            const colClass = getGridColClass(group.workers.length || 1, cols);
            const workerCards = group.workers.map((entry, idx) => {
                const icon = providerIcons[entry.provider] || 'fa-microchip';
                const bgClass = kanbanClasses[idx % kanbanClasses.length] || 'kanban-bg-primary';
                const reasoningHtml = buildReasoningAccordionHtml(entry.reasoning, entry.reasoning_ms);
                const contentHtml   = renderSafeMarkdown(entry.error ? `⚠️ **Error:** ${entry.error}` : (entry.content || '*(No response)*'));
                return `
                    <div class="${colClass}">
                        <div class="kanban-card ${bgClass}">
                            <div class="kanban-header border-opacity-25 d-flex justify-content-between align-items-center">
                                <div class="text-truncate">
                                    <i class="fa-solid ${icon} me-1"></i> ${escapeHtml(entry.label)}
                                    ${entry.error ? '<span class="badge bg-danger ms-2">Error</span>' : ''}
                                </div>
                                <button type="button" class="btn btn-link p-0 copy-kanban-btn text-secondary opacity-75 hover-opacity-100" title="Copy response"><i class="fa-regular fa-copy" style="font-size:0.8rem;"></i></button>
                            </div>
                            <div class="kanban-body markdown-body">${reasoningHtml}${contentHtml}</div>
                        </div>
                    </div>`;
            }).join('');

            let masterHtml = '';
            if (group.master) {
                const mReasoning = buildReasoningAccordionHtml(group.master.reasoning, group.master.reasoning_ms);
                const mContent   = renderSafeMarkdown(group.master.content || '');
                masterHtml = `
                    <div class="master-evaluation-card mb-2 shadow-sm">
                        <div class="kanban-header text-danger bg-danger bg-opacity-10 d-flex justify-content-between align-items-center">
                            <div><i class="fa-solid fa-star me-1"></i> ${escapeHtml(group.master.label)}</div>
                            <button type="button" class="btn btn-link p-0 copy-kanban-btn text-danger opacity-75 hover-opacity-100" title="Copy response"><i class="fa-regular fa-copy" style="font-size:0.8rem;"></i></button>
                        </div>
                        <div class="kanban-body markdown-body">${mReasoning}${mContent}</div>
                    </div>
                `;
            }

            html += `<div class="row g-2 kanban-container mb-3">${workerCards}</div>${masterHtml}`;
        }

        $host.html(html);
        window.enhanceRichContent($host);
    }

    // View mode toolbar event handlers
    $(document).on('click', '.ws-mode-btn', function() {
        const groupId = $(this).data('group-id');
        const mode    = $(this).data('mode');
        if (!window.mcResponseGroups[groupId]) return;
        window.mcResponseGroups[groupId].mode = mode;
        preferredViewMode = mode;
        localStorage.setItem('workspace-view-mode', mode);
        renderWorkspaceGroupBody(groupId);
    });

    $(document).on('click', '.ws-cols-btn', function() {
        const groupId = $(this).data('group-id');
        const cols    = String($(this).data('cols'));
        if (!window.mcResponseGroups[groupId]) return;
        window.mcResponseGroups[groupId].cols = cols;
        preferredGridCols = cols;
        localStorage.setItem('workspace-grid-cols', cols);
        renderWorkspaceGroupBody(groupId);
    });

    $(document).on('click', '.ws-tab-btn', function() {
        const groupId = $(this).data('group-id');
        const tabIdx  = parseInt($(this).data('tab-idx'), 10);
        if (!window.mcResponseGroups[groupId]) return;
        window.mcResponseGroups[groupId].activeTab = tabIdx;
        renderWorkspaceGroupBody(groupId);
    });

    $(document).on('change', '.ws-diff-select', function() {
        const groupId = $(this).data('group-id');
        const side    = $(this).data('side');
        const idx     = parseInt($(this).val(), 10);
        if (!window.mcResponseGroups[groupId]) return;
        if (side === 'left') {
            window.mcResponseGroups[groupId].diffLeft = idx;
        } else {
            window.mcResponseGroups[groupId].diffRight = idx;
        }
        renderWorkspaceGroupBody(groupId);
    });

    function appendHistoricalMultiModelGroup(aiMessages) {
        const groupId = 'hist-multi-' + Date.now() + '-' + Math.floor(Math.random() * 10000);
        const workers = [];
        let master = null;

        aiMessages.forEach(msg => {
            const rawName = msg.model_name || 'AI Model';
            const isMaster = rawName.endsWith('[Master]');
            const inline = extractInlineReasoning(msg.content || '');
            const reasoning = msg.reasoning || inline.reasoning || null;
            const content   = msg.reasoning ? (msg.content || '') : inline.content;
            const entry = {
                label:        rawName,
                provider:     '',
                content:      content,
                reasoning:    reasoning,
                reasoning_ms: msg.reasoning_ms ? parseInt(msg.reasoning_ms, 10) : null,
                isMaster:     isMaster,
                error:        null,
            };
            if (isMaster) {
                master = entry;
            } else {
                workers.push(entry);
            }
        });

        window.mcResponseGroups[groupId] = {
            workers:   workers,
            master:    master,
            mode:      preferredViewMode,
            cols:      preferredGridCols,
            activeTab: 0,
            diffLeft:  0,
            diffRight: (workers.length > 1) ? 1 : (master ? workers.length : 0),
        };

        const ts = aiMessages[0]?.created_at || getFullTimestamp();
        $chatContainer.append(`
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

    window.loadConversation = function(id) {
        userMessageIndex = 0; // reset branch index
        $chatContainer.empty().append('<div class="text-center mt-5 text-muted"><i class="fa-solid fa-circle-notch fa-spin fa-2x"></i> Loading...</div>');

        $.getJSON(`/api/v1/conversations/${id}`, function(data) {
            currentConversationId = data.id;
            activePersonaId = data.persona_id || 0;
            $('#current-persona-name').text(data.persona_name || 'Default Assistant');
            $chatContainer.empty();

            if (data.messages === undefined || data.messages.length === 0) {
                $chatContainer.append('<div class="text-center mt-5 text-muted">No messages found.</div>');
            } else {
                // Group consecutive AI responses into multi-model workspace blocks (Grid/Tabs/Diff)
                let i = 0;
                const msgs = data.messages;
                while (i < msgs.length) {
                    const msg = msgs[i];
                    if (msg.role === 'user') {
                        appendMessage('user', msg.content, null, msg.id);
                        i++;
                    } else {
                        const aiBatch = [];
                        while (i < msgs.length && msgs[i].role === 'ai') {
                            aiBatch.push(msgs[i]);
                            i++;
                        }
                        if (aiBatch.length > 1) {
                            appendHistoricalMultiModelGroup(aiBatch);
                        } else if (aiBatch.length === 1) {
                            const single = aiBatch[0];
                            appendMessage('ai', single.content, single.model_name, single.id, single.reasoning, single.reasoning_ms);
                        }
                    }
                }
            }
            scrollToBottom(true);
            window.loadConversations();
            if ($(window).width() <= 768) $sidebarBackdrop.click();
        }).fail(function() {
            $chatContainer.empty().append('<div class="text-center mt-5 text-danger">Failed to load conversation.</div>');
        });
    }

    // Check if unique URL ID was passed (moved here after loadConversation is defined)
    if (window.serverData && window.serverData.chatUuid) {
        loadConversation(window.serverData.chatUuid);
    }

    function sendMessage() {
        if (currentChatRequest) return;
        const message = $chatInput.val().trim();
        if (message === '' && attachedFiles.length === 0) return;

        let activeModelKeys = [];
        let hasConfiguredAny = false;
        if (window.activeChatModels) {
            for (let i = 1; i <= 6; i++) {
                const s = window.activeChatModels[i];
                const configured = s && (s.is_configured || (s.model_name && (s.has_key || s.provider === 'custom')));
                if (configured) {
                    hasConfiguredAny = true;
                    if (s.is_enabled !== false) {
                        activeModelKeys.push(i);
                    }
                }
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

        const masterSlot = window.activeChatModels ? window.activeChatModels[7] : null;
        const masterEnabled = masterSlot ? (masterSlot.is_enabled !== false) : true;

        appendMessage('user', message);
        $chatInput.val('').css('height', 'auto');
        $('#send-btn').addClass('d-none');
        $('#stop-btn').removeClass('d-none');

        // Collect file context
        const fileContext = attachedFiles.map(f => `=== ${f.name} ===\n${f.content || ''}`).join('\n\n');
        clearFiles();
        calculateTokens();

        if ($('#greeting-box').length) {
            $('#greeting-box').fadeOut(300, function() { $(this).remove(); });
        }

        appendMultiModelResponse(message, fileContext, activeModelKeys, masterEnabled);
    }

    function appendMessage(role, text, customTitle = null, msgId = null, reasoning = null, reasoningMs = null) {
        let avatar = 'AI';
        if (role === 'user') {
            if (window.serverData.userAvatar) {
                avatar = `<img src="${window.serverData.userAvatar}" class="w-100 h-100 rounded-circle object-fit-cover">`;
            } else {
                avatar = window.serverData.userInitials || 'U';
            }
        }
        const timestampStr = getFullTimestamp();
        let messageContent = text;
        let reasoningHtml  = '';

        if (role === 'ai') {
            const inline = extractInlineReasoning(text || '');
            const finalReasoning = reasoning || inline.reasoning || null;
            const finalText      = reasoning ? (text || '') : inline.content;
            reasoningHtml  = buildReasoningAccordionHtml(finalReasoning, reasoningMs ? parseInt(reasoningMs, 10) : null);
            messageContent = renderSafeMarkdown(finalText);
        } else {
            messageContent = escapeHtml(text);
        }

        const titleHtml = customTitle ? `<div class="mb-2 fw-semibold text-primary"><i class="fa-solid fa-microchip me-1"></i> ${escapeHtml(customTitle)}</div>` : '';

        // Branch & Retry buttons only on user messages
        const msgIdx = role === 'user' ? ++userMessageIndex : null;
        const branchBtn = (role === 'user')
            ? `<button class="btn btn-link p-0 ms-2 branch-msg-btn text-muted" title="Branch from here" data-msg-idx="${msgIdx}" ${msgId ? `data-msg-id="${msgId}"` : ''}><i class="fa-solid fa-code-branch" style="font-size:0.8rem;"></i></button>
               <button class="btn btn-link p-0 ms-2 retry-msg-btn text-muted" title="Resend this query"><i class="fa-solid fa-arrows-rotate" style="font-size:0.8rem;"></i></button>`
            : `<button class="btn btn-link p-0 ms-2 copy-ai-btn text-muted" title="Copy response"><i class="fa-regular fa-copy" style="font-size:0.8rem;"></i></button>`;

        const $msgEl = $(`
            <div class="message ${role} animate__animated animate__fadeInUp" ${msgId ? `data-msg-id="${msgId}"` : `data-msg-idx="${msgIdx}"`}>
                <div class="avatar">${avatar}</div>
                <div class="message-body">
                    <div class="message-content">${titleHtml}${reasoningHtml}${messageContent}</div>
                    <div class="message-timestamp d-flex align-items-center gap-2">${timestampStr}${branchBtn}</div>
                </div>
            </div>
        `);
        $chatContainer.append($msgEl);
        if (role === 'ai') {
            window.enhanceRichContent($msgEl);
        }
        scrollToBottom(true);
    }

    // Icon map for known providers
    const providerIcons = {
        openai:     'fa-robot',
        anthropic:  'fa-sparkles',
        gemini:     'fa-microchip',
        deepseek:   'fa-brain',
        grok:       'fa-bolt',
        kimi:       'fa-moon',
        minimax:    'fa-comments',
        groq:       'fa-gauge-high',
        openrouter: 'fa-network-wired',
        custom:     'fa-server',
    };
    const kanbanClasses = ['kanban-bg-primary', 'kanban-bg-success', 'kanban-bg-info', 'kanban-bg-warning', 'kanban-bg-secondary', 'kanban-bg-dark'];

    function getKanbanColClass(count) {
        return getGridColClass(count, preferredGridCols);
    }

    function appendMultiModelResponse(userPrompt, fileContext, activeModelKeys, masterEnabled = true) {
        const timestampStr = getFullTimestamp();
        const messageId    = 'multi-' + Date.now();
        const activeCount  = activeModelKeys?.length || 1;
        const colClass     = getKanbanColClass(activeCount);
        const skeletons    = Array.from({length: activeCount}, (_, i) => i);

        // Show skeleton loader while API is in-flight
        const skeletonHtml = `
            <div id="${messageId}" class="message ai multi-model-response animate__animated animate__fadeInUp w-100 pe-md-5">
                <div class="avatar"><i class="fa-solid fa-layer-group"></i></div>
                <div class="message-body w-100">
                    <div class="row g-2 kanban-container mb-3">
                        ${skeletons.map(() => `
                        <div class="${colClass}">
                            <div class="kanban-card">
                                <div class="kanban-header"><i class="fa-solid fa-circle-notch fa-spin me-2 opacity-50"></i> Querying...</div>
                                <div class="kanban-body">
                                    <div class="skeleton-line" style="width: 80%"></div>
                                    <div class="skeleton-line" style="width: 100%"></div>
                                    <div class="skeleton-line" style="width: 60%"></div>
                                </div>
                            </div>
                        </div>`).join('')}
                    </div>
                    <div class="text-muted small ps-1"><i class="fa-solid fa-circle-notch fa-spin me-1"></i> Awaiting AI responses…</div>
                </div>
            </div>
        `;
        $chatContainer.append(skeletonHtml);
        scrollToBottom(true);

        // POST to real backend
        currentChatRequest = $.ajax({
            url: '/api/v1/chat',
            method: 'POST',
            contentType: 'application/json',
            timeout: 300000, // 5 minutes
            data: JSON.stringify({
                prompt:          userPrompt,
                file_context:    fileContext,
                conversation_id: currentConversationId,
                persona_id:      activePersonaId,
                active_slots:    activeModelKeys,
                master_enabled:  masterEnabled,
            }),
            success: function(data) {
                const wasNew = !currentConversationId;
                currentConversationId = data.conversation_id;

                if (data.user_message_id) {
                    const $lastUserMsg = $(`.message.user[data-msg-idx="${userMessageIndex}"]`);
                    $lastUserMsg.attr('data-msg-id', data.user_message_id);
                    $lastUserMsg.find('.branch-msg-btn').attr('data-msg-id', data.user_message_id);
                }

                if (wasNew) {
                    window.loadConversations();
                    if (data.uuid) {
                        window.history.pushState({}, '', `/c/${data.uuid}`);
                    }
                }

                const models     = data.models || [];
                const masterEval = data.master_eval;
                const masterName = data.master_model_name || 'Master Evaluation';

                // Register structured response group for Grid / Tabs / Diff switching
                const workers = models.map(m => {
                    const inline = extractInlineReasoning(m.content || '');
                    const finalReasoning = m.reasoning || inline.reasoning || null;
                    const finalContent   = m.reasoning ? (m.content || '') : inline.content;
                    return {
                        label:        m.model_name,
                        provider:     m.provider,
                        content:      finalContent,
                        reasoning:    finalReasoning,
                        reasoning_ms: m.reasoning_ms || null,
                        isMaster:     false,
                        error:        m.error || null,
                    };
                });

                let masterEntry = null;
                if (masterEval) {
                    const mInline = extractInlineReasoning(masterEval);
                    masterEntry = {
                        label:        masterName + ' [Master]',
                        provider:     '',
                        content:      data.master_reasoning ? masterEval : mInline.content,
                        reasoning:    data.master_reasoning || mInline.reasoning || null,
                        reasoning_ms: data.master_reasoning_ms || null,
                        isMaster:     true,
                        error:        null,
                    };
                }

                window.mcResponseGroups[messageId] = {
                    workers:   workers,
                    master:    masterEntry,
                    mode:      preferredViewMode,
                    cols:      preferredGridCols,
                    activeTab: 0,
                    diffLeft:  0,
                    diffRight: (workers.length > 1) ? 1 : (masterEntry ? workers.length : 0),
                };

                $(`#${messageId} .message-body`).html(`
                    <div class="workspace-group-body w-100"></div>
                    <div class="message-timestamp">${timestampStr}</div>
                `);

                renderWorkspaceGroupBody(messageId);
                scrollToBottom(true);
            },
            error: function(xhr, status) {
                if (status === 'abort') {
                    $(`#${messageId} .message-body`).html(`
                        <div class="alert alert-warning d-flex align-items-center gap-2 mb-0 border-warning-subtle" role="alert">
                            <i class="fa-solid fa-hand text-warning"></i>
                            <div>Generation aborted by user.</div>
                        </div>
                    `);
                    return;
                }
                const errMsg = xhr.responseJSON?.messages?.error || xhr.responseJSON?.message || 'Failed to contact the AI backend.';
                $(`#${messageId} .message-body`).html(`
                    <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <div>${escapeHtml(errMsg)}</div>
                    </div>
                `);
            },
            complete: function() {
                $('#send-btn').removeClass('d-none');
                $('#stop-btn').addClass('d-none');
                currentChatRequest = null;
            }
        });
    }

    // --- File Upload Logic ---
    const $fileInput = $('#file-upload-input');

    $('#upload-btn').on('click', function() {
        $fileInput.trigger('click');
    });

    $fileInput.on('change', function(e) {
        handleFiles(e.target.files);
        // Reset input so the same file can be selected again if needed
        $(this).val('');
    });

    $inputWrapper.on('dragover', function(e) {
        e.preventDefault();
        $(this).addClass('dragover');
    });

    $inputWrapper.on('dragleave drop', function(e) {
        e.preventDefault();
        $(this).removeClass('dragover');
    });

    $inputWrapper.on('drop', function(e) {
        const files = e.originalEvent.dataTransfer.files;
        handleFiles(files);
    });

    function handleFiles(files) {
        // Map of file extensions → Bootstrap colour tokens
        const extColors = {
            js:   { bg: '#f7df1e22', border: '#f7df1e55', badge: '#f7df1e', text: '#212529', icon: 'fa-js' },
            ts:   { bg: '#3178c622', border: '#3178c655', badge: '#3178c6', text: '#fff',    icon: 'fa-code' },
            py:   { bg: '#3572a522', border: '#3572a555', badge: '#3572a5', text: '#fff',    icon: 'fa-python' },
            php:  { bg: '#6e4f9e22', border: '#6e4f9e55', badge: '#6e4f9e', text: '#fff',    icon: 'fa-php' },
            html: { bg: '#e34c2622', border: '#e34c2655', badge: '#e34c26', text: '#fff',    icon: 'fa-html5' },
            css:  { bg: '#563d7c22', border: '#563d7c55', badge: '#563d7c', text: '#fff',    icon: 'fa-css3-alt' },
            json: { bg: '#0d6efd22', border: '#0d6efd55', badge: '#0d6efd', text: '#fff',    icon: 'fa-brackets-curly' },
            md:   { bg: '#6610f222', border: '#6610f255', badge: '#6610f2', text: '#fff',    icon: 'fa-markdown' },
            csv:  { bg: '#19875422', border: '#19875455', badge: '#198754', text: '#fff',    icon: 'fa-table' },
        };
        const defaultColor = { bg: '#6c757d22', border: '#6c757d55', badge: '#6c757d', text: '#fff', icon: 'fa-file-code' };

        function formatSize(bytes) {
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
        }

        Array.from(files).forEach(file => {
            const ext = file.name.split('.').pop().toLowerCase();
            const isText = file.type.startsWith('text/') || /\.(js|ts|py|php|css|html|md|json|csv)$/i.test(file.name);
            const colors = extColors[ext] || defaultColor;
            const iconClass = 'fa-brands ' + (colors.icon.startsWith('fa-python') || colors.icon.startsWith('fa-php') || colors.icon.startsWith('fa-js') || colors.icon.startsWith('fa-html') || colors.icon.startsWith('fa-css') || colors.icon.startsWith('fa-markdown') ? colors.icon : 'fa-regular fa-file-code');
            
            // Use fa-brands for known brand icons, fa-regular for generic
            const brandIcons = ['fa-js','fa-python','fa-php','fa-html5','fa-css3-alt','fa-markdown'];
            const iconPrefix = brandIcons.includes(colors.icon) ? 'fa-brands' : 'fa-solid';

            const $chip = $(`
                <div class="card d-inline-flex flex-row align-items-center p-2 me-2 mb-2 shadow-sm border border-secondary border-opacity-25 bg-body-tertiary" style="border-radius: 12px; max-width: 260px;">
                    <span class="badge bg-primary px-2 py-2 rounded-3 me-2 fs-6 shadow-sm d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                        ${ext.toUpperCase()}
                    </span>
                    <div class="d-flex flex-column me-3 overflow-hidden text-nowrap">
                        <span class="text-truncate fw-semibold" style="font-size: 0.85rem;" title="${file.name}">${file.name}</span>
                        <small class="text-muted d-flex align-items-center gap-1" style="font-size: 0.75rem;">
                            <i class="${iconPrefix} ${colors.icon}"></i> ${formatSize(file.size)}${!isText ? ' (No Context)' : ''}
                        </small>
                    </div>
                    <button type="button" class="btn-close ms-auto chip-remove" aria-label="Remove file" style="font-size: 0.65rem;"></button>
                </div>
            `);

            const reader = new FileReader();
            reader.onload = (e) => {
                file.content = e.target.result;
                attachedFiles.push(file);
                calculateTokens();
            };

            if (isText) {
                reader.readAsText(file);
            } else {
                file.content = '[Binary file — no text context]';
                attachedFiles.push(file);
                calculateTokens();
            }

            $chip.find('.chip-remove').on('click', function() {
                attachedFiles = attachedFiles.filter(f => f !== file);
                calculateTokens();
                $chip.addClass('chip-exit');
                setTimeout(() => $chip.remove(), 200);
            });

            $filePreviewArea.append($chip);
        });
    }


    function clearFiles() {
        attachedFiles = [];
        $filePreviewArea.empty();
        calculateTokens();
    }
    
    function calculateTokens() {
        const text = $chatInput.val().trim() || '';
        let totalChars = text.length;
        
        attachedFiles.forEach(f => {
            if (f.content) {
                totalChars += f.content.length;
            }
        });

        if (totalChars === 0) {
            $('#token-estimate-container').addClass('d-none');
            return;
        }

        $('#token-estimate-container').removeClass('d-none');
        // Rough heuristic: ~4 characters per token for English text/code
        const estimatedTokens = Math.ceil(totalChars / 4);
        
        // Cost heuristic (e.g. $2.50 per 1M input tokens, or $0.0025 per 1k)
        // using a somewhat generic blended cost for high end models 
        const costPer1k = 0.0025; 
        let estimatedCost = (estimatedTokens / 1000) * costPer1k;
        
        // Keep to 4 decimal places unless it's practically zero
        let costStr = estimatedCost.toFixed(4);
        if (estimatedCost < 0.0001 && estimatedCost > 0) {
            costStr = '< 0.0001';
        }

        $('#token-count-val').text(estimatedTokens.toLocaleString());
        $('#token-cost-val').text(`~$${costStr}`);
    }

    function getFullTimestamp() {
        const now = new Date();
        const dateOptions = { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' };
        const timeOptions = { hour: '2-digit', minute: '2-digit' };
        return `${now.toLocaleDateString('en-GB', dateOptions)}, ${now.toLocaleTimeString([], timeOptions)}`;
    }

    function escapeHtml(text) {
        return text.replace(/[&<>"']/g, function(m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
        });
    }

    function cleanseAiResponse(text) {
        if (!text) return '';
        // Remove XML-style thought tags (DeepSeek/Gemini patterns)
        let cleansed = text.replace(/<thought>[\s\S]*?<\/thought>/gi, '');
        // Remove common reasoning block markers
        cleansed = cleansed.replace(/\[THOUGHT\][\s\S]*?\[\/THOUGHT\]/gi, '');
        // Remove explicit "Okay, I will think..." style patterns if they are at the very start
        // but only if there is a clear separation or if it's overly verbose.
        // For safety, we prioritize tag removal as instructed by the backend prompt.
        return cleansed.trim();
    }

    function scrollToBottom(force = false) {
        if (!force && userHasScrolledUp) return;
        const scrollHeight = $chatContainer[0].scrollHeight;
        // Faster animation (200ms) prevents fighting with user's manual scroll intent
        $chatContainer.stop().animate({ scrollTop: scrollHeight }, 200); 
    }

    $('.toggle-sidebar').on('click', function() {
        $('#sidebar').toggleClass('collapsed');
    });

    // --- All History Modal Logic ---
    let historyPage = 1;
    let historySearch = '';

    $('#allHistoryModal').on('show.bs.modal', function() {
        historyPage = 1;
        $('#historySearchInput').val('');
        historySearch = '';
        loadPaginatedHistory();
    });

    $('#historySearchInput').on('input', function() {
        historySearch = $(this).val();
        historyPage = 1; // reset page when searching
        if (window.historySearchTimer) clearTimeout(window.historySearchTimer);
        window.historySearchTimer = setTimeout(loadPaginatedHistory, 300);
    });

    $('#historyPrevBtn').on('click', function() {
        if (historyPage > 1) { historyPage--; loadPaginatedHistory(); }
    });

    $('#historyNextBtn').on('click', function() {
        historyPage++; loadPaginatedHistory();
    });

    function loadPaginatedHistory() {
        $('#allHistoryList').html('<div class="text-center text-muted my-4"><i class="fa-solid fa-circle-notch fa-spin fa-2x"></i></div>');
        $.getJSON(`/api/v1/conversations/paginated?page=${historyPage}&search=${encodeURIComponent(historySearch)}`, function(res) {
            $('#allHistoryList').empty();
            if (!res.data || res.data.length === 0) {
                $('#allHistoryList').html('<div class="text-center text-muted my-4">No conversations found.</div>');
                $('#historyPageInfo').text('Page 0 of 0');
                $('#historyPrevBtn').prop('disabled', true);
                $('#historyNextBtn').prop('disabled', true);
                return;
            }
            
            res.data.forEach(function(conv) {
                const dateOptions = { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' };
                const dateStr = new Date(conv.updated_at).toLocaleDateString('en-GB', dateOptions);
                const models = conv.models ? conv.models.split(',').join(' • ') : 'No AI interaction';
                const url = window.location.origin + '/c/' + conv.uuid;

                // Create unique URL link
                const folderBadge = conv.folder_id ? `<span class="badge bg-warning bg-opacity-25 text-warning-emphasis"><i class="fa-solid fa-folder me-1"></i>Folder</span>` : '';
                
                $('#allHistoryList').append(`
                    <div class="card shadow-sm border border-themed rounded-3 mb-2 bg-themed">
                        <div class="card-body p-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                            <div class="flex-grow-1 overflow-hidden">
                                <h6 class="mb-1 text-truncate">
                                    <a href="${url}" class="text-decoration-none text-themed fw-bold">${escapeHtml(conv.title || 'New Chat')}</a>
                                </h6>
                                <div class="text-muted small d-flex flex-wrap gap-3">
                                    <span><i class="fa-regular fa-clock me-1"></i> ${dateStr}</span>
                                    <span><i class="fa-solid fa-microchip me-1"></i> ${escapeHtml(models)}</span>
                                    ${folderBadge}
                                </div>
                            </div>
                            <div class="d-flex gap-2 flex-shrink-0">
                                <a href="${url}" class="btn btn-sm btn-primary rounded-pill px-3">Open</a>
                                <button class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="copyUniqueUrl('${url}', this)"><i class="fa-solid fa-link"></i></button>
                                <button class="btn btn-link p-0 text-muted history-dots open-chat-actions" 
                                        data-conv-id="${conv.id}" 
                                        data-conv-title="${escapeHtml(conv.title || 'New Chat')}" 
                                        data-conv-url="${url}"
                                        data-folder-id="${conv.folder_id || ''}">
                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                `);
            });

            $('#historyPageInfo').text(`Page ${res.page} of ${res.pages}`);
            $('#historyPrevBtn').prop('disabled', res.page <= 1);
            $('#historyNextBtn').prop('disabled', res.page >= res.pages);
        });
    }

    window.copyUniqueUrl = function(text, btn) {
        navigator.clipboard.writeText(text).then(() => {
            const $btn = $(btn);
            const originalHtml = $btn.html();
            $btn.html('<i class="fa-solid fa-check"></i>');
            $btn.addClass('text-success border-success');
            setTimeout(() => {
                $btn.html(originalHtml);
                $btn.removeClass('text-success border-success');
            }, 2000);
        });
    }

    // --- Copy Actions ---
    $(document).on('click', '.copy-kanban-btn', function(e) {
        e.preventDefault();
        const $btn = $(this);
        const text = $btn.closest('.kanban-card, .master-evaluation-card').find('.kanban-body').text().trim();
        if (text) {
            navigator.clipboard.writeText(text).then(() => {
                const origHtml = $btn.html();
                $btn.html('<i class="fa-solid fa-check text-success" style="font-size:0.8rem;"></i>');
                setTimeout(() => $btn.html(origHtml), 2000);
            });
        }
    });

    $(document).on('click', '.copy-ai-btn', function(e) {
        e.preventDefault();
        const $btn = $(this);
        const text = $btn.closest('.message').find('.message-content').text().trim();
        if (text) {
            navigator.clipboard.writeText(text).then(() => {
                const origHtml = $btn.html();
                $btn.html('<i class="fa-solid fa-check text-success" style="font-size:0.8rem;"></i>');
                setTimeout(() => $btn.html(origHtml), 2000);
            });
        }
    });

    // --- Branching & Retry Logic ---
    $(document).on('click', '.retry-msg-btn', function(e) {
        e.preventDefault();
        const $msg = $(this).closest('.message.user');
        const text = $msg.find('.message-content').text().trim();
        if (text) {
            $chatInput.val(text);
            sendMessage();
        }
    });

    $(document).on('click', '.branch-msg-btn', async function(e) {
        e.preventDefault();
        const $btn = $(this);
        const msgId = $btn.data('msg-id');

        if (!currentConversationId) return;

        const ok = await showConfirmDialog({
            title: 'Branch Conversation',
            message: 'Create a new branched chat starting with all messages up to this point?',
            confirmText: 'Branch Chat',
            variant: 'primary'
        });
        if (!ok) return;

        $btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i>');

        $.ajax({
            url: `/api/v1/conversations/${currentConversationId}/branch`,
            method: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({ message_id: msgId }),
            success: function(res) {
                showToast('Conversation branched successfully!', 'success');
                // Navigate to the new conversation
                if (res.uuid) {
                    window.history.pushState({}, '', `/c/${res.uuid}`);
                    loadConversation(res.uuid);
                } else {
                    loadConversation(res.conversation_id);
                }
                // Refresh sidebar to show new branch
                window.loadConversations();
            },
            error: function(xhr) {
                const msg = xhr.responseJSON?.message || 'Failed to branch conversation.';
                showToast(msg, 'danger');
                $btn.prop('disabled', false).html('<i class="fa-solid fa-code-branch" style="font-size:0.8rem;"></i>');
            }
        });
    });

    function showToast(message, type = 'success') {
        const toastId = 'toast-' + Date.now();
        const toastHtml = `
            <div id="${toastId}" class="toast align-items-center text-white bg-${type} border-0 animate__animated animate__fadeInRight" role="alert" aria-live="assertive" aria-atomic="true" style="position: fixed; top: 20px; right: 20px; z-index: 9999;">
                <div class="d-flex">
                    <div class="toast-body">
                        ${message}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>
        `;
        $('body').append(toastHtml);
        const $toast = $(`#${toastId}`);
        const bsToast = new bootstrap.Toast($toast[0], { delay: 3000 });
        bsToast.show();
        $toast.on('hidden.bs.toast', function () {
            $(this).remove();
        });
    }

    // --- Export Logic ---
    $(document).on('click', '.export-chat-btn', function(e) {
        e.preventDefault();
        // Fallback for new empty chat if no ID yet
        if (!currentConversationId) {
            showToast('Please select or start a conversation first.', 'warning');
            return;
        }

        const format = $(this).data('format');
        const $icon = $(this).find('i').first();
        const originalIconClass = $icon.attr('class');
        $icon.attr('class', 'fa-solid fa-circle-notch fa-spin me-2 opacity-50');

        $.getJSON(`/api/v1/conversations/${currentConversationId}`, function(data) {
            const title = (data.title && data.title !== 'New Chat') ? data.title.replace(/[^a-z0-9]/gi, '_').toLowerCase() : 'chat_export';
            const filename = `${title}_${new Date().toISOString().slice(0,10)}`;

            if (format === 'json') {
                const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
                downloadBlob(blob, `${filename}.json`);
                restoreIcon();
            } else if (format === 'yaml') {
                if (typeof jsyaml === 'undefined') {
                    showToast('YAML generation library is loading. Please try again.', 'warning');
                    restoreIcon();
                    return;
                }
                const yamlStr = jsyaml.dump(data);
                const blob = new Blob([yamlStr], { type: 'text/yaml' });
                downloadBlob(blob, `${filename}.yaml`);
                restoreIcon();
            } else if (format === 'xml') {
                let xmlStr = `<?xml version="1.0" encoding="UTF-8"?>\n<conversation>\n`;
                xmlStr += `  <title>${escapeXml(data.title || 'New Chat')}</title>\n`;
                xmlStr += `  <uuid>${escapeXml(data.uuid || '')}</uuid>\n`;
                xmlStr += `  <created_at>${escapeXml(data.created_at || '')}</created_at>\n`;
                xmlStr += `  <messages>\n`;
                if (data.messages && data.messages.length > 0) {
                    data.messages.forEach(msg => {
                        xmlStr += `    <message>\n`;
                        xmlStr += `      <role>${escapeXml(msg.role)}</role>\n`;
                        if (msg.model_name) xmlStr += `      <model_name>${escapeXml(msg.model_name)}</model_name>\n`;
                        xmlStr += `      <content>${escapeXml(msg.content)}</content>\n`;
                        xmlStr += `      <created_at>${escapeXml(msg.created_at || '')}</created_at>\n`;
                        xmlStr += `    </message>\n`;
                    });
                }
                xmlStr += `  </messages>\n</conversation>`;
                const blob = new Blob([xmlStr], { type: 'application/xml' });
                downloadBlob(blob, `${filename}.xml`);
                restoreIcon();
            } else if (format === 'pdf') {
                if (typeof html2pdf === 'undefined') {
                    showToast('PDF generation library is loading. Please try again in a moment.', 'warning');
                    restoreIcon();
                    return;
                }
                
                const element = document.createElement('div');
                element.style.padding = '20px';
                element.style.fontFamily = 'Arial, sans-serif';
                element.style.color = '#333';
                element.style.lineHeight = '1.6';
                
                let html = `<h2 style="margin-bottom:20px; font-weight:bold; border-bottom:1px solid #ddd; padding-bottom:10px;">${escapeHtml(data.title || 'Conversation')}</h2>`;
                if (data.messages && data.messages.length > 0) {
                    data.messages.forEach(msg => {
                        const sender = msg.role === 'user' ? '<b>User</b>' : `<b>${escapeHtml(msg.model_name || 'AI')}</b>`;
                        html += `<div style="margin-bottom: 20px; padding: 15px; border: 1px solid #eee; border-radius: 8px; background: ${msg.role === 'user' ? '#fdfdfd' : '#f4fbff'}; page-break-inside: avoid;">`;
                        html += `<div style="margin-bottom: 10px; font-size: 0.9em; color: #555;">${sender}</div>`;
                        // parse markdown but apply some reset styles so it looks ok without Bootstrap
                        let parsed = renderSafeMarkdown(msg.content);
                        parsed = parsed.replace(/<pre>/g, '<pre style="background:#2d2d2d; color:#ccc; padding:15px; border-radius:5px; overflow-x:auto;">');
                        parsed = parsed.replace(/<code>/g, '<code style="font-family:monospace; background:rgba(0,0,0,0.05); padding:2px 4px; border-radius:3px;">');
                        html += `<div>${parsed}</div>`;
                        html += `</div>`;
                    });
                } else {
                    html += '<p>No messages.</p>';
                }
                element.innerHTML = html;
                
                const opt = {
                    margin:       10,
                    filename:     `${filename}.pdf`,
                    image:        { type: 'jpeg', quality: 0.98 },
                    html2canvas:  { scale: 2, useCORS: true },
                    jsPDF:        { unit: 'mm', format: 'a4', orientation: 'portrait' }
                };

                html2pdf().set(opt).from(element).save().then(() => {
                    restoreIcon();
                }).catch(err => {
                    console.error("PDF generation failed", err);
                    showToast('Failed to generate PDF.', 'danger');
                    restoreIcon();
                });
            }

            function restoreIcon() {
                $icon.attr('class', originalIconClass);
            }
        }).fail(function() {
            showToast('Failed to fetch conversation data for export.', 'danger');
            $icon.attr('class', originalIconClass);
        });
    });

    // --- Multi-Persona Management ---
    function loadPersonas() {
        $.getJSON('/api/v1/personas', function(data) {
            window.allPersonas = Array.isArray(data) ? data : [];
            // Populate Settings List
            const $list = $('#personas-list-container');
            $list.empty();
            
            // Populate Chat Dropdown
            const $dropdown = $('#persona-list-dropdown');
            $dropdown.find('li:gt(1)').remove(); // Keep header and divider

            if (data.length === 0) {
                $list.append('<div class="text-center py-3 text-muted small">No custom personas yet. Create one to get started!</div>');
                $dropdown.append('<li><a class="dropdown-item small text-muted" href="#">No personas found</a></li>');
            } else {
                data.forEach(persona => {
                    const isDefault = persona.is_default == 1;
                    if (isDefault && activePersonaId === 0 && !currentConversationId) {
                        activePersonaId = persona.id;
                        $('#current-persona-name').text(persona.name);
                    }

                    // Settings List Item
                    $list.append(`
                        <div class="persona-item d-flex align-items-center justify-content-between p-2 mb-2 border border-secondary border-opacity-10 rounded bg-black bg-opacity-10 shadow-sm">
                            <div class="flex-grow-1 min-width-0 pe-2">
                                <div class="fw-semibold small text-truncate">${escapeHtml(persona.name)} ${isDefault ? '<span class="badge bg-primary transform-scale-75 origin-left">Default</span>' : ''}</div>
                                <div class="text-muted small text-truncate" style="font-size: 0.7rem;">${escapeHtml(persona.instructions)}</div>
                            </div>
                            <div class="d-flex gap-1">
                                <button class="btn btn-sm btn-outline-primary edit-persona-btn p-1 px-2" data-id="${persona.id}" data-name="${escapeHtml(persona.name)}" data-instructions="${escapeHtml(persona.instructions)}" data-default="${persona.is_default}"><i class="fa-solid fa-pen"></i></button>
                                <button class="btn btn-sm btn-outline-danger delete-persona-btn p-1 px-2" data-id="${persona.id}"><i class="fa-solid fa-trash-can"></i></button>
                            </div>
                        </div>
                    `);

                    // Dropdown Item
                    $dropdown.append(`
                        <li><a class="dropdown-item persona-select-item d-flex justify-content-between align-items-center py-2" href="#" data-id="${persona.id}" data-name="${escapeHtml(persona.name)}">
                            ${escapeHtml(persona.name)}
                            ${persona.id == activePersonaId ? '<i class="fa-solid fa-check text-success ms-2"></i>' : ''}
                        </a></li>
                    `);
                });
            }
            
            // Add "Default" option to dropdown
            $dropdown.prepend(`<li><a class="dropdown-item persona-select-item" href="#" data-id="0" data-name="Default Assistant">Default Assistant ${activePersonaId == 0 ? '<i class="fa-solid fa-check text-success ms-2"></i>' : ''}</a></li>`);
        });
    }

    // Initial Load
    loadPersonas();

    // Toggle Editor
    $('#add-persona-btn').on('click', function() {
        $('#persona-editor-title').text('Create New Persona');
        $('#edit-persona-id').val('0');
        $('#edit-persona-name').val('');
        $('#edit-persona-instructions').val('');
        $('#edit-persona-default').prop('checked', false);
        $('#persona-editor-card').removeClass('d-none').addClass('animate__animated animate__fadeInDown');
        $(this).fadeOut(200);
    });

    $('#cancel-persona-btn').on('click', function() {
        $('#persona-editor-card').addClass('d-none');
        $('#add-persona-btn').fadeIn(200);
    });

    $(document).on('click', '.edit-persona-btn', function() {
        const d = $(this).data();
        $('#persona-editor-title').text('Edit Persona');
        $('#edit-persona-id').val(d.id);
        $('#edit-persona-name').val(d.name);
        $('#edit-persona-instructions').val(d.instructions);
        $('#edit-persona-default').prop('checked', d.default == 1);
        $('#persona-editor-card').removeClass('d-none');
        $('#add-persona-btn').fadeOut(200);
    });

    $('#save-persona-btn').on('click', function() {
        const data = {
            id: $('#edit-persona-id').val(),
            name: $('#edit-persona-name').val(),
            instructions: $('#edit-persona-instructions').val(),
            is_default: $('#edit-persona-default').is(':checked')
        };

        if (!data.name || !data.instructions) {
            showToast('Please fill in all fields.', 'warning');
            return;
        }

        const $btn = $(this);
        $btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i> Saving...');

        $.ajax({
            url: '/api/v1/personas',
            method: 'POST',
            contentType: 'application/json',
            data: JSON.stringify(data),
            success: function() {
                showToast('Persona saved successfully!', 'success');
                $('#persona-editor-card').addClass('d-none');
                $('#add-persona-btn').show();
                loadPersonas();
            },
            error: function() { showToast('Failed to save persona.', 'danger'); },
            complete: function() { $btn.prop('disabled', false).text('Save Persona'); }
        });
    });

    $(document).on('click', '.delete-persona-btn', async function() {
        const id = $(this).data('id');
        const ok = await showConfirmDialog({
            title: 'Delete Persona',
            message: 'Are you sure you want to delete this persona?',
            confirmText: 'Delete',
            variant: 'danger'
        });
        if (!ok) return;
        $.ajax({
            url: `/api/v1/personas/${id}`,
            method: 'DELETE',
            success: function() {
                showToast('Persona deleted.', 'success');
                loadPersonas();
            }
        });
    });

    // Selecting Persona
    $(document).on('click', '.persona-select-item', function(e) {
        e.preventDefault();
        const id = $(this).data('id');
        const name = $(this).data('name');
        activePersonaId = id;
        $('#current-persona-name').text(name);
        
        // Visual indicator in dropdown
        $('.persona-select-item i.fa-check').remove();
        $(this).append('<i class="fa-solid fa-check text-success ms-2"></i>');

        // If in an active conversation, we could optionally update the DB persona_id immediately
        // but for now we'll do it on the next message send.
    });

    function downloadBlob(blob, filename) {
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        window.URL.revokeObjectURL(url);
    }
    
    function escapeXml(unsafe) {
        if (!unsafe) return '';
        return unsafe.toString().replace(/[<>&'"]/g, function (c) {
            switch (c) {
                case '<': return '&lt;';
                case '>': return '&gt;';
                case '&': return '&amp;';
                case '\'': return '&apos;';
                case '"': return '&quot;';
            }
        });
    }
    // ─── Profile Management ──────────────────────────────────
    $('#avatar-input').on('change', function() {
        const file = this.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                $('#settings-avatar-preview').html(`<img src="${e.target.result}" class="w-100 h-100 rounded-circle object-fit-cover">`);
            }
            reader.readAsDataURL(file);
        }
    });

    $('#save-profile-btn').on('click', function() {
        const $btn = $(this);
        const originalHtml = $btn.html();
        
        const username = $('#profile-username').val();
        const bio = $('#profile-bio').val();
        const avatarFile = $('#avatar-input')[0].files[0];

        if (!username) {
            showToast('Username is required.', 'danger');
            return;
        }

        $btn.prop('disabled', true).html('<i class="fa-solid fa-circle-notch fa-spin me-2"></i> Saving...');

        const formData = new FormData();
        formData.append('username', username);
        formData.append('bio', bio);
        if (avatarFile) {
            formData.append('avatar', avatarFile);
        }

        $.ajax({
            url: '/api/v1/user/profile',
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(res) {
                showToast(res.message, 'success');
                // Update header/sidebar displays
                if (res.user.avatar) {
                    $('#sidebar-avatar').html(`<img src="${res.user.avatar}" class="w-100 h-100 rounded-circle object-fit-cover">`);
                    window.serverData.userAvatar = res.user.avatar;
                }
                $('#sidebar-username').text(res.user.username);
                window.serverData.userName = res.user.username;
                window.serverData.userInitials = res.user.username.substring(0, 2).toUpperCase();
                
                // Update initials display if no avatar
                if (!res.user.avatar) {
                    $('#settings-avatar-preview').text(window.serverData.userInitials);
                }

                // Also update the greeting if visible
                $('#greeting-box h1').html(`Hello, ${res.user.username}`);
            },
            error: function(xhr) {
                const err = xhr.responseJSON ? xhr.responseJSON.messages : { error: 'Failed to update profile.' };
                const msg = typeof err === 'object' ? Object.values(err).join(' ') : err;
                showToast(msg, 'danger');
            },
            complete: function() {
                $btn.prop('disabled', false).html(originalHtml);
            }
        });
    });

    // ─── Live Artifact / Preview Drawer ──────────────────────
    let activeArtifact = null;

    function buildSandboxSrcDoc(code, language) {
        const lang = (language || 'html').toLowerCase();
        if (lang === 'html' || lang === 'htm') {
            if (/<html[\s>]/i.test(code)) {
                return code;
            }
            return `<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font-family:Inter,system-ui,sans-serif;padding:20px;margin:0;color:#111827;background:#ffffff;}</style></head><body>${code}</body></html>`;
        }
        if (lang === 'svg') {
            return `<!DOCTYPE html><html><head><meta charset="utf-8"><style>html,body{height:100%;margin:0;display:flex;align-items:center;justify-content:center;background:#ffffff;}svg{max-width:95vw;max-height:95vh;height:auto;}</style></head><body>${code}</body></html>`;
        }
        if (lang === 'css') {
            return `<!DOCTYPE html><html><head><meta charset="utf-8"><style>${code}</style></head><body style="font-family:Inter,system-ui,sans-serif;padding:24px;"><div class="preview-demo"><h2>CSS Preview</h2><p>Styled sample content.</p><button>Button</button></div></body></html>`;
        }
        // JS / JavaScript sandbox with live console capture
        const safeCode = code.replace(/<\/script>/gi, '<\\/script>');
        return `<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{font-family:monospace;background:#0f172a;color:#e2e8f0;padding:16px;margin:0;}pre{white-space:pre-wrap;margin:4px 0;padding:6px 10px;border-radius:6px;background:rgba(255,255,255,0.06);}.err{color:#f87171;}</style></head><body><div id="app"></div><div id="console-out"></div><script>(function(){const out=document.getElementById('console-out');const log=(cls,args)=>{const p=document.createElement('pre');if(cls)p.className=cls;p.textContent=args.map(a=>typeof a==='object'?JSON.stringify(a,null,2):String(a)).join(' ');out.appendChild(p);};console.log=(...a)=>log('',a);console.error=(...a)=>log('err',a);console.warn=(...a)=>log('err',a);try{${safeCode}}catch(e){log('err',[e.stack||e.message]);}})();<\/script></body></html>`;
    }

    function renderArtifactInDrawer(art) {
        if (!art) return;
        activeArtifact = art;
        const lang = (art.language || 'html').toLowerCase();
        $('#artifact-lang-badge').text(lang.toUpperCase());
        $('#artifact-title').text(art.title || `${lang.toUpperCase()} Live Preview`);

        // Populate Code pane
        const validLang = !!(lang && Prism.languages[lang]);
        const highlighted = validLang
            ? Prism.highlight(art.code, Prism.languages[lang], lang)
            : escapeHtml(art.code);
        $('#artifact-code-content').attr('class', validLang ? `language-${lang}` : '').html(highlighted);

        const $frame = $('#artifact-sandbox-frame');
        const $stage = $('#artifact-rich-stage');

        if (lang === 'mermaid') {
            $frame.addClass('d-none').attr('srcdoc', '');
            $stage.removeClass('d-none').html('<div class="text-center text-muted py-4"><i class="fa-solid fa-circle-notch fa-spin me-2"></i>Rendering Mermaid diagram...</div>');
            if (typeof mermaid !== 'undefined') {
                const renderId = 'mmd_drawer_' + (++mermaidSeq);
                mermaid.render(renderId, art.code).then(res => {
                    $stage.html(`<div class="d-flex justify-content-center">${res.svg}</div>`);
                }).catch(err => {
                    $stage.html(`<div class="alert alert-danger small">Mermaid render error: ${escapeHtml(err.message || String(err))}</div>`);
                });
            }
        } else if (lang === 'latex' || lang === 'tex' || lang === 'math') {
            $frame.addClass('d-none').attr('srcdoc', '');
            $stage.removeClass('d-none').empty();
            if (typeof katex !== 'undefined') {
                try {
                    const cleaned = art.code.replace(/^\$\$|\$\$$/g, '').trim();
                    katex.render(cleaned, $stage[0], { displayMode: true, throwOnError: false });
                } catch (e) {
                    $stage.text(art.code);
                }
            } else {
                $stage.text(art.code);
            }
        } else {
            $stage.addClass('d-none').empty();
            $frame.removeClass('d-none').attr('srcdoc', buildSandboxSrcDoc(art.code, lang));
        }
    }

    window.openArtifactDrawer = function(artifactId) {
        const art = window.mcArtifacts[artifactId];
        if (!art) return;
        renderArtifactInDrawer(art);
        $('#artifact-tab-preview').click();
        $('#artifact-drawer').addClass('open').attr('aria-hidden', 'false');
    };

    $(document).on('click', '.preview-artifact-btn', function(e) {
        e.preventDefault();
        const artId = $(this).data('artifact-id');
        window.openArtifactDrawer(artId);
    });

    $('#artifact-tab-preview').on('click', function() {
        $(this).addClass('active');
        $('#artifact-tab-code').removeClass('active');
        $('#artifact-preview-pane').removeClass('d-none');
        $('#artifact-code-pane').addClass('d-none');
    });

    $('#artifact-tab-code').on('click', function() {
        $(this).addClass('active');
        $('#artifact-tab-preview').removeClass('active');
        $('#artifact-preview-pane').addClass('d-none');
        $('#artifact-code-pane').removeClass('d-none');
    });

    $('#artifact-refresh-btn').on('click', function() {
        if (activeArtifact) renderArtifactInDrawer(activeArtifact);
    });

    $('#artifact-copy-btn').on('click', function() {
        if (!activeArtifact) return;
        navigator.clipboard.writeText(activeArtifact.code).then(() => {
            showToast('Artifact code copied.', 'success');
        });
    });

    $('#artifact-download-btn').on('click', function() {
        if (!activeArtifact) return;
        const extMap = { html: 'html', htm: 'html', svg: 'svg', mermaid: 'mmd', css: 'css', js: 'js', javascript: 'js', latex: 'tex', tex: 'tex', math: 'tex' };
        const ext = extMap[activeArtifact.language] || 'txt';
        const blob = new Blob([activeArtifact.code], { type: 'text/plain;charset=utf-8' });
        downloadBlob(blob, `artifact_${Date.now()}.${ext}`);
    });

    $('#artifact-expand-btn').on('click', function() {
        $('#artifact-drawer').toggleClass('wide');
    });

    $('#artifact-close-btn').on('click', function() {
        $('#artifact-drawer').removeClass('open wide').attr('aria-hidden', 'true');
        $('#artifact-sandbox-frame').attr('srcdoc', '');
    });

    // ─── Slash Commands & Command Palette (Ctrl+K) ───────────
    const SLASH_PROMPTS = [
        { cmd: '/review',   icon: 'fa-magnifying-glass-chart', desc: 'Deep code review for bugs, security & edge cases', template: 'Please perform a thorough code review of the following code. Highlight any bugs, security issues, performance bottlenecks, and maintainability improvements:\n\n' },
        { cmd: '/refactor', icon: 'fa-wand-magic-sparkles',    desc: 'Refactor for clarity, modularity & best practices', template: 'Please refactor the following code for better readability, modularity, and maintainability while preserving behavior:\n\n' },
        { cmd: '/explain',  icon: 'fa-book-open',              desc: 'Step-by-step explanation with clear examples',     template: 'Explain the following concept/code step by step with concrete examples:\n\n' },
        { cmd: '/tests',    icon: 'fa-vial-circle-check',      desc: 'Generate unit and edge-case tests',                template: 'Write comprehensive unit tests covering normal paths and edge cases for the following code:\n\n' },
        { cmd: '/fix',      icon: 'fa-bug-slash',              desc: 'Diagnose root cause and provide minimal fix',      template: 'Diagnose the root cause of this issue and provide a clean, minimal fix:\n\n' },
        { cmd: '/optimize', icon: 'fa-gauge-high',             desc: 'Optimize time and space complexity',               template: 'Analyze and optimize the time/space complexity and runtime performance of the following:\n\n' },
        { cmd: '/docs',     icon: 'fa-file-lines',             desc: 'Write concise technical docs & usage examples',    template: 'Write clear technical documentation and usage examples for the following:\n\n' },
    ];

    const $slashMenu = $('#slash-command-menu');
    let slashActiveIdx = 0;
    let slashMatches = [];

    function renderSlashMenu(query) {
        const q = query.toLowerCase();
        slashMatches = SLASH_PROMPTS.filter(p => p.cmd.startsWith(q) || p.desc.toLowerCase().includes(q.slice(1)));
        if (slashMatches.length === 0) {
            $slashMenu.addClass('d-none').empty();
            return;
        }
        slashActiveIdx = 0;
        const html = slashMatches.map((p, idx) => `
            <div class="slash-cmd-item ${idx === 0 ? 'active' : ''}" data-idx="${idx}">
                <div>
                    <i class="fa-solid ${p.icon} text-primary me-2"></i>
                    <strong class="small">${p.cmd}</strong>
                    <span class="text-muted small ms-2">${escapeHtml(p.desc)}</span>
                </div>
                <kbd class="cmd-kbd">↵</kbd>
            </div>
        `).join('');
        $slashMenu.html(html).removeClass('d-none');
    }

    function applySlashPrompt(item) {
        if (!item) return;
        $slashMenu.addClass('d-none').empty();
        $chatInput.val(item.template).trigger('input').trigger('focus');
    }

    $chatInput.on('input.slash', function() {
        const val = $(this).val();
        if (val.startsWith('/') && !val.includes('\n') && !val.includes(' ')) {
            renderSlashMenu(val);
        } else {
            $slashMenu.addClass('d-none').empty();
        }
    });

    $chatInput.on('keydown.slash', function(e) {
        if ($slashMenu.hasClass('d-none') || slashMatches.length === 0) return;
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            slashActiveIdx = (slashActiveIdx + 1) % slashMatches.length;
            $slashMenu.find('.slash-cmd-item').removeClass('active').eq(slashActiveIdx).addClass('active');
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            slashActiveIdx = (slashActiveIdx - 1 + slashMatches.length) % slashMatches.length;
            $slashMenu.find('.slash-cmd-item').removeClass('active').eq(slashActiveIdx).addClass('active');
        } else if (e.key === 'Tab' || e.key === 'Enter') {
            e.preventDefault();
            e.stopImmediatePropagation();
            applySlashPrompt(slashMatches[slashActiveIdx]);
        } else if (e.key === 'Escape') {
            $slashMenu.addClass('d-none').empty();
        }
    });

    $(document).on('click', '.slash-cmd-item', function() {
        const idx = parseInt($(this).data('idx'), 10);
        applySlashPrompt(slashMatches[idx]);
    });

    // Command Palette Modal (Ctrl+K / Cmd+K)
    const $cmdModal = $('#commandPaletteModal');
    const cmdModalInstance = $cmdModal.length ? new bootstrap.Modal($cmdModal[0]) : null;
    let paletteItems = [];
    let paletteActiveIdx = 0;

    function buildCommandPaletteItems(query) {
        const q = (query || '').trim().toLowerCase();
        const items = [];

        // 1. Slash Prompts
        SLASH_PROMPTS.forEach(p => {
            if (!q || p.cmd.includes(q) || p.desc.toLowerCase().includes(q)) {
                items.push({
                    section: 'Slash Prompts',
                    icon: p.icon,
                    title: p.cmd,
                    desc: p.desc,
                    action: () => applySlashPrompt(p)
                });
            }
        });

        // 2. Quick Actions
        const quickActions = [
            { title: 'New Chat', desc: 'Start a fresh conversation', icon: 'fa-plus', action: () => $('.new-chat-btn').click() },
            { title: 'Open Model Settings', desc: 'Configure providers, keys, discovery & tuning', icon: 'fa-sliders', action: () => { $('#settingsModal').modal('show'); $('button[data-bs-target="#sp-models"]').tab('show'); } },
            { title: 'Switch View: Grid', desc: 'Side-by-side multi-model columns', icon: 'fa-table-columns', action: () => setGlobalWorkspaceMode('grid') },
            { title: 'Switch View: Tabs', desc: 'Full-width tabbed model responses', icon: 'fa-folder-tree', action: () => setGlobalWorkspaceMode('tabs') },
            { title: 'Switch View: Diff', desc: 'Line-by-line comparison between models', icon: 'fa-code-compare', action: () => setGlobalWorkspaceMode('diff') },
            { title: 'Theme: Dark / Solarized / Light', desc: 'Cycle interface color theme', icon: 'fa-palette', action: () => cycleTheme() },
        ];
        quickActions.forEach(a => {
            if (!q || a.title.toLowerCase().includes(q) || a.desc.toLowerCase().includes(q)) {
                items.push({ section: 'Actions', ...a });
            }
        });

        // 3. Configured Models (quick mute/unmute)
        if (window.activeChatModels) {
            for (let slot = 1; slot <= 7; slot++) {
                const m = window.activeChatModels[slot];
                if (!m || !m.model_name) continue;
                const enabled = m.is_enabled !== false;
                const label = slot === 7 ? `Master: ${m.model_name}` : `Slot ${slot}: ${m.model_name}`;
                if (!q || label.toLowerCase().includes(q) || (m.provider || '').toLowerCase().includes(q)) {
                    items.push({
                        section: 'Models (Click to Toggle)',
                        icon: slot === 7 ? 'fa-star' : 'fa-microchip',
                        title: label,
                        desc: enabled ? 'Active — press Enter to mute' : 'Muted — press Enter to enable',
                        action: () => { $(`.slot-toggle-pill[data-slot="${slot}"]`).click(); }
                    });
                }
            }
        }

        // 4. Personas
        const personas = [{ id: 0, name: 'Default Assistant', instructions: 'Standard assistant' }, ...(window.allPersonas || [])];
        personas.forEach(p => {
            if (!q || (p.name || '').toLowerCase().includes(q)) {
                items.push({
                    section: 'Personas',
                    icon: 'fa-user-ninja',
                    title: p.name,
                    desc: (p.id == activePersonaId) ? 'Currently active' : (p.instructions || '').slice(0, 70),
                    action: () => {
                        activePersonaId = p.id;
                        $('#current-persona-name').text(p.name);
                        showToast(`Switched persona to ${p.name}`, 'info');
                    }
                });
            }
        });

        // 5. Recent Conversations
        (window.allConversations || []).slice(0, 20).forEach(c => {
            const title = c.title || 'New Chat';
            if (!q || title.toLowerCase().includes(q)) {
                items.push({
                    section: 'Conversations',
                    icon: 'fa-message',
                    title: title,
                    desc: c.updated_at || '',
                    action: () => loadConversation(c.id)
                });
            }
        });

        return items.slice(0, 40);
    }

    function setGlobalWorkspaceMode(mode) {
        preferredViewMode = mode;
        localStorage.setItem('workspace-view-mode', mode);
        Object.keys(window.mcResponseGroups).forEach(gid => {
            window.mcResponseGroups[gid].mode = mode;
            renderWorkspaceGroupBody(gid);
        });
        showToast(`Workspace view switched to ${mode.toUpperCase()}`, 'info');
    }

    function cycleTheme() {
        const themes = ['dark', 'solarized', 'white'];
        const cur = $('body').attr('data-theme') || 'dark';
        const next = themes[(themes.indexOf(cur) + 1) % themes.length];
        applyTheme(next);
        localStorage.setItem('chat-theme', next);
        showToast(`Theme switched to ${next}`, 'info');
    }

    function renderCommandPalette(query) {
        paletteItems = buildCommandPaletteItems(query);
        paletteActiveIdx = 0;
        const $list = $('#command-palette-results');
        if (paletteItems.length === 0) {
            $list.html('<div class="text-center text-muted py-4 small">No matching commands, chats, or models.</div>');
            return;
        }
        let html = '';
        let lastSection = '';
        paletteItems.forEach((item, idx) => {
            if (item.section !== lastSection) {
                html += `<div class="command-palette-section">${escapeHtml(item.section)}</div>`;
                lastSection = item.section;
            }
            html += `
                <div class="command-palette-item ${idx === 0 ? 'active' : ''}" data-pidx="${idx}">
                    <span class="cmd-icon"><i class="fa-solid ${item.icon}"></i></span>
                    <div class="flex-grow-1 min-width-0">
                        <div class="fw-semibold small text-truncate">${escapeHtml(item.title)}</div>
                        ${item.desc ? `<div class="cmd-desc text-truncate">${escapeHtml(item.desc)}</div>` : ''}
                    </div>
                </div>
            `;
        });
        $list.html(html);
    }

    function openCommandPalette() {
        if (!cmdModalInstance) return;
        $('#command-palette-input').val('');
        renderCommandPalette('');
        cmdModalInstance.show();
    }

    $cmdModal.on('shown.bs.modal', function() {
        $('#command-palette-input').trigger('focus');
    });

    $('#open-command-palette-btn').on('click', openCommandPalette);

    $('#command-palette-input').on('input', function() {
        renderCommandPalette($(this).val());
    });

    $('#command-palette-input').on('keydown', function(e) {
        if (!paletteItems.length) return;
        const $items = $('#command-palette-results .command-palette-item');
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            paletteActiveIdx = (paletteActiveIdx + 1) % paletteItems.length;
            $items.removeClass('active').eq(paletteActiveIdx).addClass('active')[0]?.scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            paletteActiveIdx = (paletteActiveIdx - 1 + paletteItems.length) % paletteItems.length;
            $items.removeClass('active').eq(paletteActiveIdx).addClass('active')[0]?.scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter') {
            e.preventDefault();
            const chosen = paletteItems[paletteActiveIdx];
            cmdModalInstance.hide();
            if (chosen && typeof chosen.action === 'function') chosen.action();
        }
    });

    $(document).on('click', '.command-palette-item', function() {
        const idx = parseInt($(this).data('pidx'), 10);
        const chosen = paletteItems[idx];
        cmdModalInstance.hide();
        if (chosen && typeof chosen.action === 'function') chosen.action();
    });

    // Global Ctrl+K / Cmd+K shortcut & Escape to close Artifact Drawer
    $(document).on('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            if ($cmdModal.hasClass('show')) {
                cmdModalInstance.hide();
            } else {
                openCommandPalette();
            }
        } else if (e.key === 'Escape' && $('#artifact-drawer').hasClass('open')) {
            $('#artifact-close-btn').click();
        }
    });
});
