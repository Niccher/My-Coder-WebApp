// Main ES Module Entrypoint for My Coder WebApp Chat Workspace

import { state } from './state.js';
import { initMarkdownRenderer } from './markdown.js';
import { initArtifactDrawer } from './artifacts.js';
import { initAttachments, calculateTokens } from './attachments.js';
import { initWorkspaceHandlers, sendMessage } from './workspace.js';
import { initCommandPalette } from './palette.js';
import { initSettings } from './settings.js';
import { initSidebar, loadConversation, loadConversations } from './sidebar.js';

function applyTheme(theme) {
    $('body').attr('data-theme', theme);
    $('.theme-card').removeClass('active');
    $(`.theme-card[data-theme="${theme}"]`).addClass('active');
    if (theme === 'white') $('.dropdown-menu').removeClass('dropdown-menu-dark');
    else $('.dropdown-menu').addClass('dropdown-menu-dark');
}

$(document).ready(() => {
    // 1. Theme initialization
    const savedTheme = localStorage.getItem('chat-theme') || 'dark';
    applyTheme(savedTheme);
    $('.theme-menu .dropdown-item, .theme-selector-modal .theme-card').on('click', function (e) {
        e.preventDefault();
        const theme = $(this).data('theme');
        applyTheme(theme);
        localStorage.setItem('chat-theme', theme);
    });

    // 2. Scroll tracking
    $('#chat-container').on('scroll', function () {
        state.userHasScrolledUp = !(this.scrollTop + this.clientHeight >= this.scrollHeight - 50);
    });

    // 3. Settings modal trigger
    $('#openSettings, #openSettingsDropdown').on('click', () => $('#settingsModal').modal('show'));

    // 4. Composer auto-resize & Enter key
    $('#chat-input').on('input', function () {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 200) + 'px';
        calculateTokens();
    });

    $('#send-btn').on('click', () => sendMessage({ onConversationsUpdated: loadConversations }));
    $('#chat-input').on('keydown', e => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage({ onConversationsUpdated: loadConversations });
        }
    });

    // 5. Initialize modular subsystems
    initMarkdownRenderer();
    initArtifactDrawer();
    initAttachments();
    initWorkspaceHandlers({ onConversationsUpdated: loadConversations });
    initSettings();
    initSidebar();
    initCommandPalette({ loadConversation, applyTheme });

    // 6. Deep-link conversation load (/c/{uuid})
    if (window.serverData?.chatUuid) {
        loadConversation(window.serverData.chatUuid);
    }
});
