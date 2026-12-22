// Shared state & pure utilities for the modular chat workspace

export const state = {
    currentConversationId: null,
    activePersonaId: 0,
    userMessageIndex: 0,
    activeAbortController: null,
    userHasScrolledUp: false,
    webSearchEnabled: localStorage.getItem('mc-web-search') === '1',
    preferredViewMode: localStorage.getItem('workspace-view-mode') || 'grid',
    preferredGridCols: localStorage.getItem('workspace-grid-cols') || 'auto',
    activeChatModels: {},
    allConversations: [],
    allPersonas: [],
    customPrompts: [],
    textAttachments: [],   // { name, content, type }
    mediaAttachments: [],  // { name, mime_type, data_base64, previewUrl }
    artifacts: {},
    responseGroups: {},
};

export const PROVIDER_ICONS = {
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

export const KANBAN_CLASSES = [
    'kanban-bg-primary',
    'kanban-bg-success',
    'kanban-bg-info',
    'kanban-bg-warning',
    'kanban-bg-secondary',
    'kanban-bg-dark',
];

export function escapeHtml(text) {
    if (text === null || text === undefined) return '';
    return String(text).replace(/[&<>"']/g, m => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    }[m]));
}

export function escapeXml(unsafe) {
    if (!unsafe) return '';
    return String(unsafe).replace(/[<>&'"]/g, c => ({
        '<': '&lt;', '>': '&gt;', '&': '&amp;', "'": '&apos;', '"': '&quot;',
    }[c]));
}

export function getFullTimestamp() {
    const now = new Date();
    const dateOptions = { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' };
    const timeOptions = { hour: '2-digit', minute: '2-digit' };
    return `${now.toLocaleDateString('en-GB', dateOptions)}, ${now.toLocaleTimeString([], timeOptions)}`;
}

export function downloadBlob(blob, filename) {
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    window.URL.revokeObjectURL(url);
}

export function scrollToBottom(force = false) {
    if (!force && state.userHasScrolledUp) return;
    const $c = $('#chat-container');
    if (!$c.length) return;
    $c.stop().animate({ scrollTop: $c[0].scrollHeight }, 180);
}
