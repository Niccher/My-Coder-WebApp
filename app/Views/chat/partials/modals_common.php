<!-- Chat Actions Modal -->
<div class="modal fade" id="chatActionsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content modal-content-themed border-0 shadow-lg rounded-4">
            <div class="modal-header px-4 py-3">
                <h6 class="modal-title fw-bold text-truncate" id="chatActionsTitle">
                    <i class="fa-solid fa-wand-magic-sparkles me-2"></i>Chat Actions
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="list-group list-group-flush">
                    <div class="px-4 py-3 border-bottom border-themed">
                        <small class="section-label d-block mb-2">Share Link</small>
                        <div class="d-flex align-items-center gap-2">
                            <input type="text" id="action-url-display" class="form-control form-control-sm bg-transparent border-themed text-themed rounded-pill" readonly style="font-size: 0.8rem;">
                            <button class="btn btn-sm btn-gradient-primary rounded-pill flex-shrink-0" id="action-copy-url">
                                <i class="fa-solid fa-copy"></i>
                            </button>
                        </div>
                    </div>
                    <div class="px-4 pt-3 pb-1"><small class="section-label">Organize</small></div>
                    <a href="#" class="list-group-item list-group-item-themed list-group-item-action d-flex align-items-center gap-2 px-4 py-2 modal-move-folder-none" data-folder-id="">
                        <i class="fa-regular fa-folder text-muted"></i> <span>Recent Conversations</span>
                    </a>
                    <div id="modal-folder-list" style="max-height: 180px; overflow-y: auto;"></div>
                    <div class="px-4 py-2 border-top border-themed">
                        <small class="section-label d-block mb-2">New Category</small>
                        <div class="d-flex align-items-center gap-2">
                            <input type="text" id="modal-new-folder-name" class="form-control form-control-sm bg-transparent border-themed text-themed rounded-pill" placeholder="Folder name..." style="font-size: 0.85rem;">
                            <button class="btn btn-sm btn-gradient-primary rounded-pill flex-shrink-0" id="modal-create-folder-btn">
                                <i class="fa-solid fa-plus"></i>
                            </button>
                        </div>
                    </div>
                    <div class="border-top border-themed">
                        <a href="#" class="list-group-item list-group-item-themed list-group-item-action d-flex align-items-center gap-2 px-4 py-3 text-danger fw-semibold" id="action-delete-chat">
                            <i class="fa-solid fa-trash-can"></i> <span>Delete Chat Permanently</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- All History Modal -->
<div class="modal fade" id="allHistoryModal" tabindex="-1" aria-labelledby="allHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content modal-content-themed border-0 shadow-lg rounded-4">
            <div class="modal-header px-4 py-3">
                <h5 class="modal-title fw-bold" id="allHistoryModalLabel">
                    <i class="fa-solid fa-clock-rotate-left me-2"></i>Global History Explorer
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="input-group mb-4 shadow-sm rounded-pill overflow-hidden border border-themed bg-transparent">
                    <span class="input-group-text bg-transparent border-0 ps-3 text-muted"><i class="fa-solid fa-search"></i></span>
                    <input type="text" id="historySearchInput" class="form-control border-0 bg-transparent shadow-none text-themed" placeholder="Search conversations...">
                </div>
                <div id="allHistoryList" class="d-flex flex-column gap-2" style="min-height: 200px;"></div>
                <div class="d-flex justify-content-between align-items-center mt-4">
                    <button id="historyPrevBtn" class="btn btn-outline-secondary btn-sm rounded-pill px-3"><i class="fa-solid fa-chevron-left me-1"></i> Prev</button>
                    <span id="historyPageInfo" class="text-muted small">Page 1 of 1</span>
                    <button id="historyNextBtn" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Next <i class="fa-solid fa-chevron-right ms-1"></i></button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Command Palette Modal (Ctrl+K) -->
<div class="modal fade" id="commandPaletteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-content-themed border-0 shadow-lg rounded-4 overflow-hidden command-palette-content">
            <div class="p-3 border-bottom border-themed d-flex align-items-center gap-2">
                <i class="fa-solid fa-magnifying-glass text-primary ms-1"></i>
                <input type="text" id="command-palette-input" class="form-control border-0 bg-transparent shadow-none text-themed fs-6" placeholder="Search chats, personas, models, or /slash prompts..." autocomplete="off">
                <kbd class="cmd-kbd flex-shrink-0">ESC</kbd>
            </div>
            <div class="modal-body p-2 command-palette-results" id="command-palette-results" style="max-height: 60vh; overflow-y: auto;"></div>
            <div class="px-3 py-2 border-top border-themed d-flex justify-content-between align-items-center small text-muted">
                <span><kbd class="cmd-kbd">↑</kbd> <kbd class="cmd-kbd">↓</kbd> navigate · <kbd class="cmd-kbd">↵</kbd> select</span>
                <span><kbd class="cmd-kbd">Ctrl</kbd>+<kbd class="cmd-kbd">K</kbd> quick switch</span>
            </div>
        </div>
    </div>
</div>

<!-- Modern App Dialog Modal (replaces native prompt/confirm) -->
<div class="modal fade" id="appDialogModal" tabindex="-1" aria-labelledby="appDialogTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-content-themed border-0 shadow-lg rounded-4">
            <div class="modal-header px-4 py-3 border-bottom border-themed">
                <h6 class="modal-title fw-bold mb-0" id="appDialogTitle">Confirm</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4 py-3">
                <p id="appDialogMessage" class="mb-0 text-themed"></p>
                <div id="appDialogInputWrap" class="mt-3 d-none">
                    <label for="appDialogInput" id="appDialogInputLabel" class="form-label small fw-semibold text-muted mb-1"></label>
                    <input type="text" id="appDialogInput" class="form-control bg-themed text-themed border-themed rounded-3" autocomplete="off">
                </div>
            </div>
            <div class="modal-footer px-4 py-2 border-top border-themed">
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" id="appDialogCancelBtn" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary rounded-pill px-4" id="appDialogConfirmBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>
