<?= $this->extend('chat/layout')?>

<?= $this->section('content')?>

<div id="chat-container" class="d-flex flex-column">
    <div id="greeting-box" class="flex-grow-1 d-flex flex-column align-items-center justify-content-center text-center pb-5 animate__animated animate__fadeIn">
        <h1 class="display-4 fw-bold mb-3"
            style="background: linear-gradient(to right, #4285f4, #d96570); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">
            Hello, <?= esc(auth()->user()->username ?? 'User') ?></h1>
        <p class="lead text-muted">How can I help you today?</p>
    </div>
</div>

<div id="input-wrapper" class="file-upload-zone position-relative">
    <!-- Slash Command Autocomplete Popover -->
    <div id="slash-command-menu" class="slash-command-menu d-none text-start shadow-lg border border-themed rounded-4 overflow-hidden"></div>

    <div id="token-estimate-container" class="d-none w-100 px-3 py-1 bg-themed border-bottom border-themed text-end small shadow-sm text-themed" style="border-top-left-radius: 20px; border-top-right-radius: 20px; font-size: 0.75rem;">
        <i class="fa-solid fa-coins me-1 text-warning"></i>
        Est. Input Tokens: <strong id="token-count-val">0</strong> (<span id="token-cost-val">~$0.00</span>)
    </div>

    <div id="file-preview-area"></div>

    <div id="input-container">
        <input type="file" id="file-upload-input" multiple accept="image/*,.pdf,.txt,.md,.json,.csv,.js,.ts,.py,.php,.html,.css,.sql,.yaml,.yml,.xml" style="display: none;">
        <button id="upload-btn" class="action-btn" title="Attach files, images, or PDFs (or Ctrl+V screenshot)"><i class="fa-solid fa-paperclip"></i></button>
        <button id="attach-url-btn" class="action-btn" title="Attach URL or GitHub file/PR link as context"><i class="fa-solid fa-link"></i></button>
        <button id="web-search-toggle-btn" class="action-btn" title="Toggle Web Search Grounding (OFF)"><i class="fa-solid fa-globe"></i></button>
        <textarea id="chat-input" placeholder="Message models, paste screenshot (Ctrl+V), or type / for templates · Ctrl+K" rows="1"></textarea>

        <!-- Inline Persona Selector -->
        <div class="dropdown h-100 d-flex align-items-center">
            <button class="btn btn-link text-themed p-2 d-flex align-items-center gap-1 opacity-75 hover-opacity-100" type="button" id="personaDropdown" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 0.9rem; text-decoration: none;">
                <i class="fa-solid fa-user-ninja text-primary anim-pulse" style="font-size: 0.8rem;"></i>
                <span id="current-persona-name" class="d-none d-sm-inline opacity-75" style="font-size: 0.75rem;">Default</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-lg border-themed" id="persona-list-dropdown" style="min-width: 250px; border-radius: 12px;">
                <li><h6 class="dropdown-header">Choose AI Persona</h6></li>
                <li><hr class="dropdown-divider"></li>
            </ul>
        </div>

        <button id="send-btn" class="action-btn text-primary" title="Send (Enter)"><i class="fa-solid fa-paper-plane"></i></button>
        <button id="stop-btn" class="action-btn text-danger d-none" title="Stop Streaming"><i class="fa-solid fa-circle-stop"></i></button>
    </div>

    <!-- Quick Slot Toggles & Active Models Bar -->
    <div class="active-models-container mt-3 d-flex flex-column align-items-center gap-2">
        <div class="d-flex flex-wrap gap-2 justify-content-center align-items-center" id="active-primary-models">
            <button class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-semibold active-model-btn" data-bs-toggle="modal" data-bs-target="#settingsModal">
                <i class="fa-solid fa-gear me-1 pe-none"></i> Configure Models
            </button>
        </div>
        <div id="active-master-model" class="d-flex flex-wrap gap-2 justify-content-center align-items-center"></div>
    </div>
</div>

<?= $this->include('chat/partials/settings_modal') ?>
<?= $this->include('chat/partials/modals_common') ?>

<?= $this->endSection()?>

<?= $this->section('scripts') ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/js-yaml/4.1.0/js-yaml.min.js"></script>
<?php $currentUser = auth()->user(); ?>
<script>
window.serverData = {
    chatUuid: '<?= esc($chatUuid ?? '', 'js') ?>',
    userName: '<?= esc($currentUser?->username ?? 'User', 'js') ?>',
    userInitials: '<?= strtoupper(substr($currentUser?->username ?? 'U', 0, 2)) ?>',
    userAvatar: '<?= $currentUser?->avatar ? esc(base_url('uploads/avatars/' . $currentUser->avatar), 'js') : '' ?>'
};
</script>
<?= $this->endSection() ?>
