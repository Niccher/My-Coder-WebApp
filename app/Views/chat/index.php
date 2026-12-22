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
        Tokens: <strong id="token-count-val">0</strong> (<span id="token-cost-val">~$0.00</span>)
    </div>
    <div id="file-preview-area"></div>
    <div id="input-container">
        <input type="file" id="file-upload-input" multiple style="display: none;">
        <button id="upload-btn" class="action-btn" title="Upload files"><i class="fa-solid fa-paperclip"></i></button>
        <textarea id="chat-input" placeholder="Type a message or / for slash commands · Ctrl+K to switch..." rows="1"></textarea>
        
        <!-- Inline Persona Selector -->
        <div class="dropdown h-100 d-flex align-items-center">
            <button class="btn btn-link text-themed p-2 d-flex align-items-center gap-1 opacity-75 hover-opacity-100" type="button" id="personaDropdown" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 0.9rem; text-decoration: none;">
                <i class="fa-solid fa-user-ninja text-primary anim-pulse" style="font-size: 0.8rem;"></i>
                <span id="current-persona-name" class="d-none d-sm-inline opacity-75" style="font-size: 0.75rem;">Default</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-lg border-themed" id="persona-list-dropdown" style="min-width: 250px; border-radius: 12px;">
                <li><h6 class="dropdown-header">Choose AI Persona</h6></li>
                <li><hr class="dropdown-divider"></li>
                <!-- Loaded dynamically -->
            </ul>
        </div>

        <button id="send-btn" class="action-btn text-primary"><i class="fa-solid fa-paper-plane"></i></button>
        <button id="stop-btn" class="action-btn text-danger d-none" title="Stop Generation"><i class="fa-solid fa-circle-stop"></i></button>
    </div>

    <!-- Quick Slot Toggles & Active Models Bar -->
    <div class="active-models-container mt-3 d-flex flex-column align-items-center gap-2">
        <div class="d-flex flex-wrap gap-2 justify-content-center align-items-center" id="active-primary-models">
            <button class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-semibold active-model-btn" data-bs-toggle="modal" data-bs-target="#settingsModal"><i class="fa-solid fa-gear me-1 pe-none"></i>
                Configure Models
            </button>
        </div>
        <div id="active-master-model" class="d-flex flex-wrap gap-2 justify-content-center align-items-center"></div>
    </div>
</div>

<!-- Settings Modal -->
<div class="modal fade" id="settingsModal" tabindex="-1" aria-labelledby="settingsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content settings-modal border-0 shadow-lg">

            <!-- Header -->
            <div class="modal-header px-4 py-3 border-bottom border-themed">
                <h5 class="modal-title fw-bold" id="settingsModalLabel">
                    <i class="fa-solid fa-gear me-2"></i>Dashboard Settings
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <!-- Body: Sidebar + Content -->
            <div class="modal-body p-0 d-flex flex-column" style="min-height: 0;">
                <div class="d-flex settings-body flex-grow-1" style="min-height: 0; overflow: hidden;">

                    <!-- Sidebar Nav -->
                    <div class="nav nav-pills flex-column settings-nav border-end border-themed p-3" role="tablist" aria-orientation="vertical">
                        <div class="nav-section-label">Account</div>
                        <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#sp-profile" type="button" role="tab">
                            <i class="fa-solid fa-circle-user"></i> Profile
                        </button>
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#sp-notifications" type="button" role="tab">
                            <i class="fa-solid fa-bell"></i> Notifications
                        </button>

                        <div class="nav-section-label mt-3">Interface</div>
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#sp-appearance" type="button" role="tab">
                            <i class="fa-solid fa-palette"></i> Appearance
                        </button>
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#sp-general" type="button" role="tab">
                            <i class="fa-solid fa-sliders"></i> General
                        </button>

                        <div class="nav-section-label mt-3">AI Engine</div>
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#sp-models" type="button" role="tab">
                            <i class="fa-solid fa-microchip"></i> Models & Tokens
                        </button>
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#sp-personas" type="button" role="tab">
                            <i class="fa-solid fa-users-gear"></i> Personas
                        </button>
                    </div>

                    <!-- Tab Content -->
                    <div class="tab-content settings-content p-4 flex-grow-1" style="overflow-y: auto; min-height: 0;">

                        <!-- ── Profile ──────────────────────────── -->
                        <div class="tab-pane fade show active" id="sp-profile">
                            <h6 class="settings-heading">User Profile</h6>
                            <p class="settings-desc">Manage your display name and email address.</p>

                            <div class="d-flex align-items-center mb-3">
                                <div class="settings-avatar me-3" id="settings-avatar-preview">
                                    <?php if ($avatar = auth()->user()->avatar): ?>
                                        <img src="<?= base_url('uploads/avatars/' . $avatar) ?>" class="w-100 h-100 rounded-circle object-fit-cover">
                                    <?php else: ?>
                                        <?= strtoupper(substr(auth()->user()->username, 0, 2)) ?>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <div class="fw-semibold"><?= esc(auth()->user()->username) ?></div>
                                    <input type="file" id="avatar-input" class="d-none" accept="image/*">
                                    <a href="#" class="small text-primary text-decoration-none" onclick="$('#avatar-input').click(); return false;">Change avatar</a>
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold mb-1">Display Name</label>
                                    <input type="text" id="profile-username" class="form-control" value="<?= esc(auth()->user()->username) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold mb-1">Email Address</label>
                                    <input type="email" id="profile-email" class="form-control bg-themed opacity-75" value="<?= esc(auth()->user()->email) ?>" readonly title="Email cannot be changed">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-semibold mb-1">Bio / Status</label>
                                    <textarea id="profile-bio" class="form-control" rows="2" placeholder="Tell us about yourself..."><?= esc(auth()->user()->bio ?? '') ?></textarea>
                                </div>
                            </div>
                            <div class="d-flex justify-content-end">
                                <button class="btn btn-primary rounded-pill px-4" id="save-profile-btn">
                                    <i class="fa-solid fa-user-check me-2"></i> Save Profile
                                </button>
                            </div>
                        </div>

                        <!-- ── Personas ─────────────────────────── -->
                        <div class="tab-pane fade" id="sp-personas">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <h6 class="settings-heading mb-0">AI Personas</h6>
                                <button class="btn btn-sm btn-primary rounded-pill" id="add-persona-btn">
                                    <i class="fa-solid fa-plus me-1"></i> New
                                </button>
                            </div>
                            <p class="settings-desc">Define custom system instructions for different roles.</p>

                            <div id="personas-list-container" class="mb-4">
                                <!-- Dynamically populated list of personas -->
                                <div class="text-center py-3 text-muted">
                                    <i class="fa-solid fa-circle-notch fa-spin me-2"></i> Loading personas...
                                </div>
                            </div>

                            <div id="persona-editor-card" class="card bg-themed border-themed d-none">
                                <div class="card-body p-3">
                                    <h6 class="fs-6 fw-bold mb-3" id="persona-editor-title">Create New Persona</h6>
                                    <input type="hidden" id="edit-persona-id" value="0">
                                    <div class="mb-3">
                                        <label class="form-label small fw-semibold mb-1">Persona Name</label>
                                        <input type="text" id="edit-persona-name" class="form-control form-control-sm" placeholder="e.g. Code Reviewer">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small fw-semibold mb-1">System Instructions</label>
                                        <textarea id="edit-persona-instructions" class="form-control form-control-sm" rows="5" placeholder="You are an expert programmer who reviews code for security and performance..."></textarea>
                                    </div>
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="checkbox" id="edit-persona-default">
                                        <label class="form-check-label small" for="edit-persona-default">Set as default for new chats</label>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <button class="btn btn-sm btn-primary flex-grow-1" id="save-persona-btn">Save Persona</button>
                                        <button class="btn btn-sm btn-outline-secondary" id="cancel-persona-btn">Cancel</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- ── Notifications ────────────────────── -->
                        <div class="tab-pane fade" id="sp-notifications">
                            <h6 class="settings-heading">Notifications</h6>
                            <p class="settings-desc">Choose how you want to be alerted.</p>

                            <div class="settings-row">
                                <div>
                                    <div class="fw-semibold">Response Complete</div>
                                    <div class="text-muted small">Notify when AI finishes a long response</div>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" checked>
                                </div>
                            </div>
                            <div class="settings-row">
                                <div>
                                    <div class="fw-semibold">Error Alerts</div>
                                    <div class="text-muted small">Show alerts when a connection fails</div>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" checked>
                                </div>
                            </div>
                            <div class="settings-row border-0">
                                <div>
                                    <div class="fw-semibold">Sound Effects</div>
                                    <div class="text-muted small">Play sound on new messages</div>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox">
                                </div>
                            </div>
                        </div>

                        <!-- ── Appearance ────────────────────────── -->
                        <div class="tab-pane fade" id="sp-appearance">
                            <h6 class="settings-heading">Interface Appearance</h6>
                            <p class="settings-desc">Customize theme and typography.</p>

                            <label class="form-label small fw-semibold mb-2">Theme</label>
                            <div class="d-flex gap-2 mb-3 theme-selector-modal">
                                <div class="theme-card" data-theme="dark">
                                    <div class="theme-preview" style="background: linear-gradient(135deg, #131314 50%, #1e1f20 50%);"></div>
                                    <span>Dark</span>
                                </div>
                                <div class="theme-card" data-theme="solarized">
                                    <div class="theme-preview" style="background: linear-gradient(135deg, #fdf6e3 50%, #eee8d5 50%);"></div>
                                    <span>Solarized</span>
                                </div>
                                <div class="theme-card" data-theme="white">
                                    <div class="theme-preview" style="background: linear-gradient(135deg, #ffffff 50%, #f0f0f0 50%); border: 1px solid #ddd;"></div>
                                    <span>Light</span>
                                </div>
                            </div>

                            <label class="form-label small fw-semibold mb-2">Font Size</label>
                            <input type="range" class="form-range" min="14" max="22" step="1" value="16">
                            <div class="d-flex justify-content-between text-muted small mb-3"><span>Small</span><span>Large</span></div>

                            <div class="settings-row border-0">
                                <div>
                                    <div class="fw-semibold">Compact Mode</div>
                                    <div class="text-muted small">Tighter spacing in chat bubbles</div>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox">
                                </div>
                            </div>
                        </div>

                        <!-- ── General ───────────────────────────── -->
                        <div class="tab-pane fade" id="sp-general">
                            <h6 class="settings-heading">General</h6>
                            <p class="settings-desc">Configure basic app behavior.</p>

                            <div class="mb-4">
                                <label class="form-label small fw-semibold mb-1">Interface Language</label>
                                <select class="form-select">
                                    <option>English</option>
                                    <option>Swahili</option>
                                    <option>French</option>
                                </select>
                            </div>

                            <div class="settings-row">
                                <div>
                                    <div class="fw-semibold">Auto-scroll</div>
                                    <div class="text-muted small">Scroll to latest message automatically</div>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" checked>
                                </div>
                            </div>
                            <div class="settings-row border-0">
                                <div>
                                    <div class="fw-semibold">Send on Enter</div>
                                    <div class="text-muted small">Press Enter to send · Shift+Enter for newline</div>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" checked>
                                </div>
                            </div>
                        </div>

                        <!-- ── Models & Tokens ───────────────────── -->
                        <div class="tab-pane fade" id="sp-models">
                            <h6 class="settings-heading">Simultaneous Models &amp; Discovery</h6>
                            <p class="settings-desc">Configure up to 6 AI worker models (cloud or local) to run side-by-side, plus a <strong>Master Model</strong> (slot 7) to evaluate and synthesize answers. Click <i class="fa-solid fa-rotate"></i> to discover live models from each provider.</p>

                            <div id="model-save-status" class="mb-3" style="display:none;"></div>

                            <?php
                            $slots = [
                                ['slot' => 1, 'badge' => 'bg-primary',         'label' => 'Model 1'],
                                ['slot' => 2, 'badge' => 'bg-success',         'label' => 'Model 2'],
                                ['slot' => 3, 'badge' => 'bg-warning text-dark','label' => 'Model 3'],
                                ['slot' => 4, 'badge' => 'bg-info',            'label' => 'Model 4'],
                                ['slot' => 5, 'badge' => 'bg-secondary',       'label' => 'Model 5'],
                                ['slot' => 6, 'badge' => 'bg-dark text-white', 'label' => 'Model 6'],
                                ['slot' => 7, 'badge' => 'bg-danger',          'label' => 'Master ★'],
                            ];
                            $providerCatalog = \App\Libraries\ProviderRegistry::providers();
                            $providerOptions = \App\Libraries\ProviderRegistry::providerOptions();
                            $modelOptions    = \App\Libraries\ProviderRegistry::curatedModels();
                            $providerMetaJs  = [];
                            foreach ($providerCatalog as $pKey => $pMeta) {
                                $providerMetaJs[$pKey] = [
                                    'label'            => $pMeta['label'],
                                    'initials'         => $pMeta['initials'],
                                    'bg'               => $pMeta['bg'],
                                    'icon'             => $pMeta['icon'],
                                    'requires_key'     => $pMeta['requires_key'],
                                    'supports_base_url'=> $pMeta['supports_base_url'],
                                    'default_base_url' => $pMeta['default_base_url'],
                                ];
                            }
                            ?>

                            <div class="row g-3">
                            <?php foreach ($slots as $s) : ?>
                            <div class="col-md-6">
                                <div class="card bg-themed border-themed shadow-sm h-100 rounded-4">
                                <!-- Top Row: Icon + Provider -->
                                <div class="card-header bg-transparent border-bottom border-themed py-2 px-3 d-flex align-items-center gap-3">
                                    <div class="provider-icon-badge d-flex align-items-center justify-content-center rounded-circle shadow-sm fw-bold text-white" id="provider_icon_<?= $s['slot'] ?>" style="width:36px;height:36px;font-size:0.75rem;flex-shrink:0;background:#6c757d;transition:background 0.3s;">
                                        <?= $s['slot'] == 7 ? '<i class="fa-solid fa-star"></i>' : $s['slot'] ?>
                                    </div>
                                    <select class="form-select border-0 bg-transparent fw-semibold shadow-none model-provider p-0 text-body fs-6" data-slot="<?= $s['slot'] ?>" id="model_provider_<?= $s['slot'] ?>" style="cursor:pointer;">
                                        <option value="">-- Select Provider --</option>
                                        <?php foreach ($providerOptions as $val => $label) : ?>
                                            <option value="<?= esc($val, 'attr') ?>"><?= esc($label) ?></option>
                                        <?php endforeach ?>
                                    </select>
                                    <span class="badge <?= $s['badge'] ?> rounded-pill flex-shrink-0" style="font-size:0.65rem;"><?= $s['label'] ?></span>
                                </div>

                                <!-- Body: Endpoint, Model Discovery, API Key & Tuning -->
                                <div class="card-body px-3 py-3">
                                    <div class="d-flex flex-column gap-2">
                                        <!-- Custom / Local Base URL (shown for custom provider) -->
                                        <div class="custom-baseurl-wrap d-none" id="model_baseurl_wrap_<?= $s['slot'] ?>">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-themed border-end-0 text-muted" title="OpenAI-compatible Base URL"><i class="fa-solid fa-server"></i></span>
                                                <input type="url"
                                                    class="form-control model-baseurl border-start-0 ps-0 bg-themed"
                                                    data-slot="<?= $s['slot'] ?>"
                                                    id="model_baseurl_<?= $s['slot'] ?>"
                                                    placeholder="http://localhost:11434/v1">
                                            </div>
                                            <div class="d-flex gap-1 mt-1 flex-wrap">
                                                <button type="button" class="btn btn-outline-secondary py-0 px-2 baseurl-preset-btn" data-slot="<?= $s['slot'] ?>" data-url="http://localhost:11434/v1" style="font-size:0.68rem;">Ollama</button>
                                                <button type="button" class="btn btn-outline-secondary py-0 px-2 baseurl-preset-btn" data-slot="<?= $s['slot'] ?>" data-url="http://localhost:1234/v1" style="font-size:0.68rem;">LM Studio</button>
                                                <button type="button" class="btn btn-outline-secondary py-0 px-2 baseurl-preset-btn" data-slot="<?= $s['slot'] ?>" data-url="http://localhost:8000/v1" style="font-size:0.68rem;">vLLM</button>
                                            </div>
                                        </div>

                                        <!-- Model Select + Live Fetch Button -->
                                        <div class="input-group input-group-sm">
                                            <select class="form-select form-select-sm model-name bg-themed" data-slot="<?= $s['slot'] ?>" id="model_name_<?= $s['slot'] ?>">
                                                <option value="">-- Select Model --</option>
                                            </select>
                                            <button type="button"
                                                    class="btn btn-outline-primary discover-models-btn"
                                                    data-slot="<?= $s['slot'] ?>"
                                                    title="Fetch live models from provider /models endpoint">
                                                <i class="fa-solid fa-rotate"></i>
                                            </button>
                                        </div>

                                        <!-- Custom Model ID Fallback Input -->
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text bg-themed border-end-0 text-muted" title="Custom Model ID override"><i class="fa-solid fa-tag"></i></span>
                                            <input type="text"
                                                class="form-control model-custom-id border-start-0 ps-0 bg-themed"
                                                data-slot="<?= $s['slot'] ?>"
                                                id="model_custom_id_<?= $s['slot'] ?>"
                                                placeholder="Or enter custom model ID (overrides list)"
                                                autocomplete="off">
                                        </div>

                                        <!-- API Key Input -->
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text bg-themed border-end-0 text-muted"><i class="fa-solid fa-key"></i></span>
                                            <input type="password"
                                                class="form-control model-apikey border-start-0 ps-0 bg-themed"
                                                data-slot="<?= $s['slot'] ?>"
                                                id="model_apikey_<?= $s['slot'] ?>"
                                                placeholder="API Key / Token"
                                                autocomplete="off">
                                        </div>

                                        <!-- Per-Slot Tuning Toggle -->
                                        <div class="mt-1">
                                            <button class="btn btn-link btn-sm p-0 text-decoration-none text-muted small d-flex align-items-center gap-1"
                                                    type="button"
                                                    data-bs-toggle="collapse"
                                                    data-bs-target="#slot_tuning_<?= $s['slot'] ?>"
                                                    aria-expanded="false">
                                                <i class="fa-solid fa-sliders"></i>
                                                <span>Slot Tuning (Temp, Tokens, Reasoning, History)</span>
                                            </button>
                                            <div class="collapse mt-2" id="slot_tuning_<?= $s['slot'] ?>">
                                                <div class="row g-2 p-2 rounded-3 border border-themed bg-black bg-opacity-10">
                                                    <div class="col-6">
                                                        <label class="form-label mb-0 text-muted" style="font-size:0.7rem;">Temperature (0–2)</label>
                                                        <input type="number" step="0.1" min="0" max="2"
                                                            class="form-control form-control-sm model-temperature bg-themed"
                                                            data-slot="<?= $s['slot'] ?>"
                                                            id="model_temperature_<?= $s['slot'] ?>"
                                                            placeholder="Default">
                                                    </div>
                                                    <div class="col-6">
                                                        <label class="form-label mb-0 text-muted" style="font-size:0.7rem;">Max Tokens</label>
                                                        <input type="number" step="128" min="64" max="200000"
                                                            class="form-control form-control-sm model-max-tokens bg-themed"
                                                            data-slot="<?= $s['slot'] ?>"
                                                            id="model_max_tokens_<?= $s['slot'] ?>"
                                                            placeholder="Default">
                                                    </div>
                                                    <div class="col-6">
                                                        <label class="form-label mb-0 text-muted" style="font-size:0.7rem;">Reasoning Effort</label>
                                                        <select class="form-select form-select-sm model-reasoning-effort bg-themed"
                                                                data-slot="<?= $s['slot'] ?>"
                                                                id="model_reasoning_effort_<?= $s['slot'] ?>">
                                                            <option value="">Default</option>
                                                            <option value="low">Low</option>
                                                            <option value="medium">Medium</option>
                                                            <option value="high">High</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-6">
                                                        <label class="form-label mb-0 text-muted" style="font-size:0.7rem;">History Limit</label>
                                                        <input type="number" min="1" max="500"
                                                            class="form-control form-control-sm model-history-limit bg-themed"
                                                            data-slot="<?= $s['slot'] ?>"
                                                            id="model_history_limit_<?= $s['slot'] ?>"
                                                            placeholder="Unlimited">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Status Message -->
                                    <div class="mt-2">
                                        <small class="text-muted model-key-status" id="model_status_<?= $s['slot'] ?>"></small>
                                    </div>
                                </div>
                            </div>
                            </div>
                            <?php endforeach ?>
                            </div>

                            <!-- Inline JS: canonical provider meta + model options -->
                            <script>
                            window.mcModelOptions = <?= json_encode($modelOptions) ?>;
                            window.mcProviderMeta = <?= json_encode($providerMetaJs) ?>;
                            </script>
                        </div>

                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="modal-footer px-4 py-3 border-top border-themed">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary rounded-pill px-4" id="settings-save-btn">
                    <i class="fa-solid fa-check me-1"></i> Save
                </button>
            </div>

        </div>
    </div>
</div>

<!-- Model Selection Modal -->
<div class="modal fade" id="modelSelectionModal" tabindex="-1" aria-labelledby="modelSelectionModalLabel" aria-hidden="true" role="dialog">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content settings-modal border-0 shadow-lg" style="max-height: 85vh;">
            <div class="modal-header px-4 py-3 border-bottom border-themed">
                <h5 class="modal-title fw-bold" id="modelSelectionModalLabel">
                    <i class="fa-solid fa-layer-group me-2 opacity-50"></i>Active Models
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-4" style="overflow-y: auto;">
                <p class="text-muted small mb-4">Showing the models currently configured in Settings. To change them, open <strong>Settings → Models</strong>.</p>

                <?php
                $quickSlots = [
                    ['slot' => 1, 'label' => 'Primary Model 1', 'badge_class' => 'bg-primary'],
                    ['slot' => 2, 'label' => 'Primary Model 2', 'badge_class' => 'bg-success'],
                    ['slot' => 3, 'label' => 'Primary Model 3', 'badge_class' => 'bg-warning text-dark'],
                    ['slot' => 4, 'label' => 'Primary Model 4', 'badge_class' => 'bg-info'],
                    ['slot' => 5, 'label' => 'Primary Model 5', 'badge_class' => 'bg-secondary'],
                    ['slot' => 6, 'label' => 'Primary Model 6', 'badge_class' => 'bg-dark text-white'],
                    ['slot' => 7, 'label' => 'Master Model ★',  'badge_class' => 'bg-danger'],
                ];
                foreach ($quickSlots as $qs): ?>
                <div class="d-flex align-items-center gap-3 mb-3 p-3 rounded-3 bg-themed border border-themed">
                    <!-- Provider Icon -->
                    <div class="provider-icon-badge d-flex align-items-center justify-content-center rounded-circle shadow-sm fw-bold text-white flex-shrink-0"
                         id="quick_icon_<?= $qs['slot'] ?>"
                         style="width:38px;height:38px;font-size:0.75rem;background:#6c757d;transition:background 0.3s;">
                        <?= $qs['slot'] == 7 ? '<i class="fa-solid fa-star"></i>' : $qs['slot'] ?>
                    </div>
                    <!-- Labels + Selects -->
                    <div class="flex-grow-1">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="badge <?= $qs['badge_class'] ?> rounded-pill" style="font-size:0.65rem;"><?= $qs['label'] ?></span>
                        </div>
                        <select class="form-select form-select-sm bg-themed border-themed quick-provider-select mb-1"
                                data-slot="<?= $qs['slot'] ?>" id="quick_provider_<?= $qs['slot'] ?>">
                            <option value="">-- Provider --</option>
                            <?php foreach ($providerOptions as $val => $lbl): ?>
                            <option value="<?= $val ?>"><?= $lbl ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select class="form-select form-select-sm bg-themed border-themed quick-model-select"
                                data-slot="<?= $qs['slot'] ?>" id="quick_model_<?= $qs['slot'] ?>">
                            <option value="">-- Model --</option>
                        </select>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="modal-footer px-4 py-3 border-top border-themed bg-themed">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary rounded-pill px-4" id="quick-model-save-btn" data-bs-dismiss="modal" onclick="$('#settingsModal').modal('show')">
                    <i class="fa-solid fa-gear me-1"></i> Advanced Settings
                </button>
            </div>
        </div>
    </div>
</div>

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
                    
                    <!-- Chat URL display + copy -->
                    <div class="px-4 py-3 border-bottom border-themed">
                        <small class="section-label d-block mb-2">Share Link</small>
                        <div class="d-flex align-items-center gap-2">
                            <input type="text" id="action-url-display" class="form-control form-control-sm bg-transparent border-themed text-themed rounded-pill" readonly style="font-size: 0.8rem;">
                            <button class="btn btn-sm btn-gradient-primary rounded-pill flex-shrink-0" id="action-copy-url">
                                <i class="fa-solid fa-copy"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Folder Section -->
                    <div class="px-4 pt-3 pb-1">
                        <small class="section-label">Organize</small>
                    </div>
                    <a href="#" class="list-group-item list-group-item-themed list-group-item-action d-flex align-items-center gap-2 px-4 py-2 modal-move-folder-none" data-folder-id="">
                        <i class="fa-regular fa-folder text-muted"></i> <span>Recent Conversations</span>
                    </a>
                    <div id="modal-folder-list" style="max-height: 180px; overflow-y: auto;">
                        <!-- Folder options injected here -->
                    </div>

                    <!-- Create new folder inline -->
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
                <div id="allHistoryList" class="d-flex flex-column gap-2" style="min-height: 200px;">
                    <!-- Loaded via JS -->
                </div>
                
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
<div class="modal fade" id="commandPaletteModal" tabindex="-1" aria-labelledby="commandPaletteLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-content-themed border-0 shadow-lg rounded-4 overflow-hidden command-palette-content">
            <div class="p-3 border-bottom border-themed d-flex align-items-center gap-2">
                <i class="fa-solid fa-magnifying-glass text-primary ms-1"></i>
                <input type="text"
                       id="command-palette-input"
                       class="form-control border-0 bg-transparent shadow-none text-themed fs-6"
                       placeholder="Search chats, personas, models, or /slash prompts..."
                       autocomplete="off"
                       aria-label="Command palette search">
                <kbd class="cmd-kbd flex-shrink-0">ESC</kbd>
            </div>
            <div class="modal-body p-2 command-palette-results" id="command-palette-results" style="max-height: 60vh; overflow-y: auto;">
                <!-- Populated dynamically -->
            </div>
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
<script>
// ────────────────────────────────────────────────────────────
// Settings Modal — Model Configuration, Live Discovery & Quick Slot Toggles
// ────────────────────────────────────────────────────────────

$(document).ready(function () {

    function populateModelSelect($select, models, selectedValue) {
        $select.empty().append('<option value="">-- Select Model --</option>');
        const list = Array.isArray(models) ? models : [];
        const seen = new Set();
        list.forEach(function (name) {
            if (!name || seen.has(name)) return;
            seen.add(name);
            $select.append($('<option>').val(name).text(name));
        });
        if (selectedValue && !seen.has(selectedValue)) {
            $select.append($('<option>').val(selectedValue).text(selectedValue + ' (custom)'));
        }
        if (selectedValue) {
            $select.val(selectedValue);
        }
    }

    // Populate model-name dropdown, icon, and custom base_url visibility when provider changes
    $(document).on('change', '.model-provider', function () {
        const slot     = $(this).data('slot');
        const provider = $(this).val();
        const meta     = window.mcProviderMeta && window.mcProviderMeta[provider];

        const $nameEl  = $(`#model_name_${slot}`);
        const prevVal  = $nameEl.val();
        const models   = (provider && window.mcModelOptions && window.mcModelOptions[provider]) ? window.mcModelOptions[provider] : [];
        populateModelSelect($nameEl, models, prevVal);

        // Toggle Custom / Local Base URL field
        const $baseUrlWrap = $(`#model_baseurl_wrap_${slot}`);
        const $apiKeyInput = $(`#model_apikey_${slot}`);
        if (meta && meta.supports_base_url) {
            $baseUrlWrap.removeClass('d-none');
            const $baseUrlInput = $(`#model_baseurl_${slot}`);
            if (!$baseUrlInput.val() && meta.default_base_url) {
                $baseUrlInput.val(meta.default_base_url);
            }
            $apiKeyInput.attr('placeholder', 'API Key (optional for local servers)');
        } else {
            $baseUrlWrap.addClass('d-none');
            $apiKeyInput.attr('placeholder', 'API Key / Token');
        }

        // Update provider icon badge
        const $icon = $(`#provider_icon_${slot}`);
        if (meta) {
            $icon.css('background', meta.bg).html(`<span>${escapeHtml(meta.initials)}</span>`);
        } else {
            $icon.css('background', '#6c757d').html(slot == 7 ? '<i class="fa-solid fa-star"></i>' : slot);
        }
    });

    // Base URL quick presets (Ollama / LM Studio / vLLM)
    $(document).on('click', '.baseurl-preset-btn', function () {
        const slot = $(this).data('slot');
        const url  = $(this).data('url');
        $(`#model_baseurl_${slot}`).val(url);
    });

    // Live Model Discovery from provider /models endpoint
    $(document).on('click', '.discover-models-btn', function () {
        const $btn     = $(this);
        const slot     = $btn.data('slot');
        const provider = $(`#model_provider_${slot}`).val();
        const apiKey   = $(`#model_apikey_${slot}`).val() || '';
        const baseUrl  = $(`#model_baseurl_${slot}`).val() || '';
        const $status  = $(`#model_status_${slot}`);

        if (!provider) {
            $status.html('<span class="text-warning"><i class="fa-solid fa-circle-info me-1"></i>Select a provider first.</span>');
            return;
        }

        const origHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa-solid fa-circle-notch fa-spin"></i>');

        $.ajax({
            url: '/api/v1/models/discover',
            method: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({
                provider: provider,
                api_key:  apiKey,
                base_url: baseUrl,
                slot:     slot,
            }),
            success: function (res) {
                const $nameEl = $(`#model_name_${slot}`);
                const currentModel = $(`#model_custom_id_${slot}`).val().trim() || $nameEl.val();
                const list = res.models || [];
                if (list.length > 0) {
                    populateModelSelect($nameEl, list, currentModel);
                }
                if (res.source === 'live') {
                    $status.html(`<span class="text-success"><i class="fa-solid fa-cloud-arrow-down me-1"></i>Fetched ${list.length} live models</span>`);
                } else {
                    $status.html(`<span class="text-warning"><i class="fa-solid fa-triangle-exclamation me-1"></i>${escapeHtml(res.warning || 'Showing curated list.')}</span>`);
                }
            },
            error: function (xhr) {
                const msg = xhr.responseJSON?.messages?.error || xhr.responseJSON?.message || 'Discovery failed.';
                $status.html(`<span class="text-danger"><i class="fa-solid fa-circle-exclamation me-1"></i>${escapeHtml(msg)}</span>`);
            },
            complete: function () {
                $btn.prop('disabled', false).html(origHtml);
            }
        });
    });

    // Clear custom ID input if user selects a model from dropdown
    $(document).on('change', '.model-name', function () {
        const slot = $(this).data('slot');
        if ($(this).val()) {
            $(`#model_custom_id_${slot}`).val('');
        }
    });

    // Load saved settings when Settings modal opens
    $('#settingsModal').on('shown.bs.modal.settings', function () {
        window.loadModelSettings();
    });

    window.loadModelSettings = function loadModelSettings() {
        $.getJSON('/api/v1/settings', function (data) {
            $.each(data, function (slot, s) {
                slot = parseInt(slot, 10);
                // -- Settings modal --
                $(`#model_provider_${slot}`).val(s.provider || '').trigger('change');
                const $nameEl = $(`#model_name_${slot}`);
                const curated = (s.provider && window.mcModelOptions && window.mcModelOptions[s.provider]) ? window.mcModelOptions[s.provider] : [];
                populateModelSelect($nameEl, curated, s.model_name || '');
                $(`#model_custom_id_${slot}`).val('');

                $(`#model_baseurl_${slot}`).val(s.base_url || (s.provider === 'custom' ? 'http://localhost:11434/v1' : ''));
                $(`#model_history_limit_${slot}`).val(s.history_limit != null ? s.history_limit : '');
                $(`#model_temperature_${slot}`).val(s.temperature != null ? s.temperature : '');
                $(`#model_max_tokens_${slot}`).val(s.max_tokens != null ? s.max_tokens : '');
                $(`#model_reasoning_effort_${slot}`).val(s.reasoning_effort || '');

                const $status = $(`#model_status_${slot}`);
                if (s.has_key) {
                    $status.html('<i class="fa-solid fa-key me-1 text-success"></i>Key saved <span class="text-muted">' + escapeHtml(s.api_key || '') + '</span>');
                } else if (s.provider === 'custom' && s.model_name) {
                    $status.html('<i class="fa-solid fa-server me-1 text-info"></i>Local / Custom endpoint ready');
                } else {
                    $status.text('');
                }

                // -- Quick modal (mirrored) --
                $(`#quick_provider_${slot}`).val(s.provider || '').trigger('change.quick');
                setTimeout(function () {
                    populateModelSelect($(`#quick_model_${slot}`), curated, s.model_name || '');
                }, 40);
            });

            window.activeChatModels = data;
            window.renderActiveModelsUI();
        });
    };

    // Initial load
    window.loadModelSettings();

    window.renderActiveModelsUI = function renderActiveModelsUI() {
        const data = window.activeChatModels;
        const $primary = $('#active-primary-models');
        const $master  = $('#active-master-model');
        $primary.empty();
        $master.empty();

        if (!data) return;

        let hasReadyModel = false;
        const pillColors = ['#3b82f6', '#10b981', '#f59e0b', '#06b6d4', '#8b5cf6', '#ec4899'];

        for (let i = 1; i <= 6; i++) {
            const s = data[i];
            const configured = s && (s.is_configured || (s.model_name && (s.has_key || s.provider === 'custom')));
            if (configured) {
                hasReadyModel = true;
                const enabled = s.is_enabled !== false;
                const color   = (window.mcProviderMeta && window.mcProviderMeta[s.provider]?.bg) || pillColors[i - 1];
                const stateClass = enabled ? 'slot-pill-active' : 'slot-pill-muted';
                const stateIcon  = enabled ? 'fa-solid fa-circle-check text-success' : 'fa-solid fa-volume-xmark text-muted';
                const titleText  = enabled ? 'Click to mute this worker slot' : 'Muted — click to enable this worker slot';

                $primary.append(`
                    <button type="button"
                            class="btn btn-sm rounded-pill px-3 fw-semibold slot-toggle-pill ${stateClass}"
                            data-slot="${i}"
                            title="${titleText}"
                            style="--slot-accent:${color};">
                        <span class="slot-dot me-1" style="background:${color};"></span>
                        <span class="slot-pill-name">${escapeHtml(s.model_name)}</span>
                        <i class="${stateIcon} ms-1 small"></i>
                    </button>
                `);
            }
        }

        if (!hasReadyModel) {
            $primary.append(`<button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold active-model-btn" data-bs-toggle="modal" data-bs-target="#settingsModal"><i class="fa-solid fa-triangle-exclamation me-1 pe-none"></i> Configure Models to Start</button>`);
        } else {
            $primary.append(`<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 active-model-btn" data-bs-toggle="modal" data-bs-target="#settingsModal" title="Configure Models & Tuning"><i class="fa-solid fa-sliders pe-none"></i></button>`);
        }

        const m = data[7];
        const masterConfigured = m && (m.is_configured || (m.model_name && (m.has_key || m.provider === 'custom')));
        if (masterConfigured) {
            const masterEnabled = m.is_enabled !== false;
            const masterClass   = masterEnabled ? 'slot-pill-master-active' : 'slot-pill-muted';
            const masterIcon    = masterEnabled ? 'fa-solid fa-star text-warning' : 'fa-regular fa-star text-muted';
            const masterTitle   = masterEnabled ? 'Master Evaluator ON — click to pause' : 'Master Evaluator OFF — click to enable';

            $master.append(`
                <button type="button"
                        class="btn btn-sm rounded-pill px-3 fw-semibold slot-toggle-pill ${masterClass}"
                        data-slot="7"
                        title="${masterTitle}"
                        style="font-size: 0.76rem;">
                    <i class="${masterIcon} me-1"></i>
                    <span>Master: ${escapeHtml(m.model_name)}</span>
                    <span class="badge ${masterEnabled ? 'bg-warning text-dark' : 'bg-secondary'} ms-1" style="font-size:0.62rem;">${masterEnabled ? 'ON' : 'OFF'}</span>
                </button>
            `);
        }
    };

    // Quick Slot Mute / Unmute Toggle right from the Composer
    $(document).on('click', '.slot-toggle-pill', function () {
        const slot = parseInt($(this).data('slot'), 10);
        if (!window.activeChatModels || !window.activeChatModels[slot]) return;

        const prevState = window.activeChatModels[slot].is_enabled !== false;
        const nextState = !prevState;

        // Optimistic UI update
        window.activeChatModels[slot].is_enabled = nextState;
        window.renderActiveModelsUI();

        $.ajax({
            url: `/api/v1/settings/slot/${slot}/toggle`,
            method: 'PATCH',
            contentType: 'application/json',
            data: JSON.stringify({ is_enabled: nextState }),
            error: function () {
                // Revert on failure
                window.activeChatModels[slot].is_enabled = prevState;
                window.renderActiveModelsUI();
            }
        });
    });

    function escapeHtml(text) {
        if (!text) return '';
        return text.toString().replace(/[&<>"']/g, function(m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
        });
    }

    // Quick modal: cascade provider → model
    $(document).on('change.quick', '.quick-provider-select', function () {
        const slot     = $(this).data('slot');
        const provider = $(this).val();
        const models   = (provider && window.mcModelOptions && window.mcModelOptions[provider]) ? window.mcModelOptions[provider] : [];
        populateModelSelect($(`#quick_model_${slot}`), models, '');

        const $icon = $(`#quick_icon_${slot}`);
        const meta  = window.mcProviderMeta && window.mcProviderMeta[provider];
        if (meta) {
            $icon.css('background', meta.bg).html(`<span>${escapeHtml(meta.initials)}</span>`);
        } else {
            $icon.css('background', '#6c757d').html(slot == 7 ? '<i class="fa-solid fa-star"></i>' : slot);
        }
    });

    // Save settings (including base_url, custom model ID fallback, and per-slot tuning)
    $('#settings-save-btn').on('click', function () {
        const $btn = $(this);
        $btn.prop('disabled', true).html('<i class="fa-solid fa-circle-notch fa-spin me-1"></i> Saving…');

        const slots = [];
        for (let i = 1; i <= 7; i++) {
            const rawLimit   = $(`#model_history_limit_${i}`).val();
            const rawTemp    = $(`#model_temperature_${i}`).val();
            const rawMaxTok  = $(`#model_max_tokens_${i}`).val();
            const customId   = ($(`#model_custom_id_${i}`).val() || '').trim();
            const selectedId = ($(`#model_name_${i}`).val() || '').trim();

            slots.push({
                slot:             i,
                provider:         $(`#model_provider_${i}`).val() || '',
                model_name:       customId !== '' ? customId : selectedId,
                base_url:         ($(`#model_baseurl_${i}`).val() || '').trim(),
                api_key:          $(`#model_apikey_${i}`).val() || '',
                history_limit:    rawLimit !== '' ? parseInt(rawLimit, 10) : null,
                temperature:      rawTemp !== '' ? parseFloat(rawTemp) : null,
                max_tokens:       rawMaxTok !== '' ? parseInt(rawMaxTok, 10) : null,
                reasoning_effort: $(`#model_reasoning_effort_${i}`).val() || null,
            });
        }

        $.ajax({
            url:         '/api/v1/settings',
            method:      'POST',
            contentType: 'application/json',
            data:        JSON.stringify({ slots }),
            success: function () {
                for (let i = 1; i <= 7; i++) {
                    $(`#model_apikey_${i}`).val('');
                    $(`#model_custom_id_${i}`).val('');
                }
                window.loadModelSettings();
                const $status = $('#model-save-status');
                $status.show().html('<div class="alert alert-success py-2 mb-0"><i class="fa-solid fa-check-circle me-1"></i> Settings saved successfully.</div>');
                setTimeout(() => $status.fadeOut(), 3500);
            },
            error: function (xhr) {
                const msg = xhr.responseJSON?.message || 'Failed to save settings.';
                $('#model-save-status').show().html(`<div class="alert alert-danger py-2 mb-0">${escapeHtml(msg)}</div>`);
            },
            complete: function () {
                $btn.prop('disabled', false).html('<i class="fa-solid fa-check me-1"></i> Save');
            }
        });
    });
});
</script>
<?= $this->endSection() ?>
