// Ctrl+K Command Palette & Inline Slash Command Autocomplete
// Merges built-in developer slash prompts with user-saved Prompt Library templates

import { state, escapeHtml } from './state.js';
import { showToast } from './dialogs.js';
import { renderWorkspaceGroupBody } from './workspace.js';

const BUILTIN_PROMPTS = [
    { cmd: '/review',   icon: 'fa-magnifying-glass-chart', desc: 'Deep code review for bugs, security & edge cases', template: 'Please perform a thorough code review of the following code. Highlight bugs, security issues, performance bottlenecks, and maintainability improvements:\n\n' },
    { cmd: '/refactor', icon: 'fa-wand-magic-sparkles',    desc: 'Refactor for clarity, modularity & best practices', template: 'Please refactor the following code for better readability, modularity, and maintainability while preserving behavior:\n\n' },
    { cmd: '/explain',  icon: 'fa-book-open',              desc: 'Step-by-step explanation with clear examples',     template: 'Explain the following concept/code step by step with concrete examples:\n\n' },
    { cmd: '/tests',    icon: 'fa-vial-circle-check',      desc: 'Generate unit and edge-case tests',                template: 'Write comprehensive unit tests covering normal paths and edge cases for the following code:\n\n' },
    { cmd: '/fix',      icon: 'fa-bug-slash',              desc: 'Diagnose root cause and provide minimal fix',      template: 'Diagnose the root cause of this issue and provide a clean, minimal fix:\n\n' },
    { cmd: '/optimize', icon: 'fa-gauge-high',             desc: 'Optimize time and space complexity',               template: 'Analyze and optimize the time/space complexity and runtime performance of the following:\n\n' },
    { cmd: '/docs',     icon: 'fa-file-lines',             desc: 'Write concise technical docs & usage examples',    template: 'Write clear technical documentation and usage examples for the following:\n\n' },
];

function getAllSlashPrompts() {
    const custom = (state.customPrompts || []).map(p => ({
        cmd: '/' + p.slug,
        icon: 'fa-terminal',
        desc: p.title,
        template: p.content + '\n\n',
        isCustom: true,
    }));
    const customCmds = new Set(custom.map(c => c.cmd));
    return [...custom, ...BUILTIN_PROMPTS.filter(b => !customCmds.has(b.cmd))];
}

export function initCommandPalette({ loadConversation, applyTheme }) {
    const $chatInput = $('#chat-input');
    const $slashMenu = $('#slash-command-menu');
    let slashActiveIdx = 0;
    let slashMatches = [];

    function applySlashPrompt(item) {
        if (!item) return;
        $slashMenu.addClass('d-none').empty();
        $chatInput.val(item.template).trigger('input').trigger('focus');
    }

    function renderSlashMenu(query) {
        const q = query.toLowerCase();
        slashMatches = getAllSlashPrompts().filter(p => p.cmd.startsWith(q) || p.desc.toLowerCase().includes(q.slice(1)));
        if (!slashMatches.length) { $slashMenu.addClass('d-none').empty(); return; }
        slashActiveIdx = 0;
        const html = slashMatches.map((p, idx) => `
            <div class="slash-cmd-item ${idx === 0 ? 'active' : ''}" data-idx="${idx}">
                <div class="text-truncate">
                    <i class="fa-solid ${p.icon} text-primary me-2"></i>
                    <strong class="small">${escapeHtml(p.cmd)}</strong>
                    ${p.isCustom ? '<span class="badge bg-info bg-opacity-25 text-info ms-1" style="font-size:0.62rem;">Saved</span>' : ''}
                    <span class="text-muted small ms-2">${escapeHtml(p.desc)}</span>
                </div>
                <kbd class="cmd-kbd">↵</kbd>
            </div>
        `).join('');
        $slashMenu.html(html).removeClass('d-none');
    }

    $chatInput.on('input.slash', function () {
        const val = $(this).val();
        if (val.startsWith('/') && !val.includes('\n') && !val.includes(' ')) renderSlashMenu(val);
        else $slashMenu.addClass('d-none').empty();
    });

    $chatInput.on('keydown.slash', function (e) {
        if ($slashMenu.hasClass('d-none') || !slashMatches.length) return;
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

    $(document).on('click', '.slash-cmd-item', function () {
        applySlashPrompt(slashMatches[parseInt($(this).data('idx'), 10)]);
    });

    // Command Palette Modal
    const $cmdModal = $('#commandPaletteModal');
    const cmdModalInstance = $cmdModal.length ? new bootstrap.Modal($cmdModal[0]) : null;
    let paletteItems = [];
    let paletteActiveIdx = 0;

    function setGlobalWorkspaceMode(mode) {
        state.preferredViewMode = mode;
        localStorage.setItem('workspace-view-mode', mode);
        Object.keys(state.responseGroups).forEach(gid => {
            state.responseGroups[gid].mode = mode;
            renderWorkspaceGroupBody(gid);
        });
        showToast(`Workspace view switched to ${mode.toUpperCase()}`, 'info');
    }

    function buildItems(query) {
        const q = (query || '').trim().toLowerCase();
        const items = [];

        getAllSlashPrompts().forEach(p => {
            if (!q || p.cmd.includes(q) || p.desc.toLowerCase().includes(q)) {
                items.push({ section: 'Slash Prompts', icon: p.icon, title: p.cmd, desc: p.desc, action: () => applySlashPrompt(p) });
            }
        });

        const actions = [
            { title: 'New Chat', desc: 'Start a fresh conversation', icon: 'fa-plus', action: () => $('.new-chat-btn').click() },
            { title: 'Open Model Settings', desc: 'Providers, live discovery & tuning', icon: 'fa-sliders', action: () => { $('#settingsModal').modal('show'); $('button[data-bs-target="#sp-models"]').tab('show'); } },
            { title: 'Open Usage & Cost Dashboard', desc: 'Real token & USD spend telemetry', icon: 'fa-chart-line', action: () => { $('#settingsModal').modal('show'); $('button[data-bs-target="#sp-usage"]').tab('show'); } },
            { title: 'Manage Prompt Library', desc: 'Create or edit reusable /slash templates', icon: 'fa-terminal', action: () => { $('#settingsModal').modal('show'); $('button[data-bs-target="#sp-prompts"]').tab('show'); } },
            { title: 'Switch View: Grid', desc: 'Side-by-side multi-model columns', icon: 'fa-table-columns', action: () => setGlobalWorkspaceMode('grid') },
            { title: 'Switch View: Tabs', desc: 'Full-width tabbed model responses', icon: 'fa-folder-tree', action: () => setGlobalWorkspaceMode('tabs') },
            { title: 'Switch View: Diff', desc: 'Line-by-line comparison between models', icon: 'fa-code-compare', action: () => setGlobalWorkspaceMode('diff') },
            { title: 'Cycle Theme (Dark / Solarized / Light)', desc: 'Switch color theme', icon: 'fa-palette', action: () => {
                const themes = ['dark', 'solarized', 'white'];
                const next = themes[(themes.indexOf($('body').attr('data-theme') || 'dark') + 1) % themes.length];
                applyTheme(next); localStorage.setItem('chat-theme', next); showToast(`Theme: ${next}`, 'info');
            } },
        ];
        actions.forEach(a => {
            if (!q || a.title.toLowerCase().includes(q) || a.desc.toLowerCase().includes(q)) items.push({ section: 'Actions', ...a });
        });

        for (let slot = 1; slot <= 7; slot++) {
            const m = state.activeChatModels[slot];
            if (!m || !m.model_name) continue;
            const enabled = m.is_enabled !== false;
            const label = slot === 7 ? `Master: ${m.model_name}` : `Slot ${slot}: ${m.model_name}`;
            if (!q || label.toLowerCase().includes(q) || (m.provider || '').toLowerCase().includes(q)) {
                items.push({
                    section: 'Models (Toggle ON/OFF)',
                    icon: slot === 7 ? 'fa-star' : 'fa-microchip',
                    title: label,
                    desc: enabled ? 'Active — press Enter to mute' : 'Muted — press Enter to enable',
                    action: () => $(`.slot-toggle-pill[data-slot="${slot}"]`).click(),
                });
            }
        }

        const personas = [{ id: 0, name: 'Default Assistant', instructions: 'Standard assistant' }, ...(state.allPersonas || [])];
        personas.forEach(p => {
            if (!q || (p.name || '').toLowerCase().includes(q)) {
                items.push({
                    section: 'Personas',
                    icon: 'fa-user-ninja',
                    title: p.name,
                    desc: p.id == state.activePersonaId ? 'Currently active' : (p.instructions || '').slice(0, 70),
                    action: () => { state.activePersonaId = p.id; $('#current-persona-name').text(p.name); showToast(`Persona: ${p.name}`, 'info'); },
                });
            }
        });

        (state.allConversations || []).slice(0, 20).forEach(c => {
            const title = c.title || 'New Chat';
            if (!q || title.toLowerCase().includes(q)) {
                items.push({ section: 'Conversations', icon: 'fa-message', title, desc: c.updated_at || '', action: () => loadConversation(c.id) });
            }
        });

        return items.slice(0, 40);
    }

    function renderPalette(query) {
        paletteItems = buildItems(query);
        paletteActiveIdx = 0;
        const $list = $('#command-palette-results');
        if (!paletteItems.length) { $list.html('<div class="text-center text-muted py-4 small">No matching commands, chats, or models.</div>'); return; }
        let html = '', lastSec = '';
        paletteItems.forEach((item, idx) => {
            if (item.section !== lastSec) { html += `<div class="command-palette-section">${escapeHtml(item.section)}</div>`; lastSec = item.section; }
            html += `<div class="command-palette-item ${idx === 0 ? 'active' : ''}" data-pidx="${idx}">
                <span class="cmd-icon"><i class="fa-solid ${item.icon}"></i></span>
                <div class="flex-grow-1 min-width-0">
                    <div class="fw-semibold small text-truncate">${escapeHtml(item.title)}</div>
                    ${item.desc ? `<div class="cmd-desc text-truncate">${escapeHtml(item.desc)}</div>` : ''}
                </div>
            </div>`;
        });
        $list.html(html);
    }

    function openPalette() {
        if (!cmdModalInstance) return;
        $('#command-palette-input').val('');
        renderPalette('');
        cmdModalInstance.show();
    }

    $cmdModal.on('shown.bs.modal', () => $('#command-palette-input').trigger('focus'));
    $('#open-command-palette-btn').on('click', openPalette);
    $('#command-palette-input').on('input', function () { renderPalette($(this).val()); });
    $('#command-palette-input').on('keydown', function (e) {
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
            if (chosen?.action) chosen.action();
        }
    });
    $(document).on('click', '.command-palette-item', function () {
        const chosen = paletteItems[parseInt($(this).data('pidx'), 10)];
        cmdModalInstance.hide();
        if (chosen?.action) chosen.action();
    });

    $(document).on('keydown', e => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            if ($cmdModal.hasClass('show')) cmdModalInstance.hide();
            else openPalette();
        } else if (e.key === 'Escape' && $('#artifact-drawer').hasClass('open')) {
            $('#artifact-close-btn').click();
        }
    });
}
