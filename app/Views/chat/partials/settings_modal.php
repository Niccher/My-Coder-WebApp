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
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#sp-usage" type="button" role="tab" id="tab-usage-btn">
                            <i class="fa-solid fa-chart-line"></i> Usage &amp; Cost
                        </button>

                        <div class="nav-section-label mt-3">Interface</div>
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#sp-appearance" type="button" role="tab">
                            <i class="fa-solid fa-palette"></i> Appearance
                        </button>
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#sp-general" type="button" role="tab">
                            <i class="fa-solid fa-sliders"></i> General &amp; Search
                        </button>

                        <div class="nav-section-label mt-3">AI Engine</div>
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#sp-models" type="button" role="tab">
                            <i class="fa-solid fa-microchip"></i> Models &amp; Tokens
                        </button>
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#sp-personas" type="button" role="tab">
                            <i class="fa-solid fa-users-gear"></i> Personas
                        </button>
                        <button class="nav-link" data-bs-toggle="pill" data-bs-target="#sp-prompts" type="button" role="tab">
                            <i class="fa-solid fa-terminal"></i> Prompt Library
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
                                    <a href="#" class="small text-primary text-decoration-none" id="trigger-avatar-upload">Change avatar</a>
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

                        <!-- ── Usage & Cost Dashboard ───────────── -->
                        <div class="tab-pane fade" id="sp-usage">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                                <h6 class="settings-heading mb-0">Real Usage &amp; Cost Telemetry</h6>
                                <div class="d-flex align-items-center gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" id="sync-pricing-btn" title="Refresh 24h live model pricing from OpenRouter catalog">
                                        <i class="fa-solid fa-rotate me-1"></i>Sync Live Pricing
                                    </button>
                                    <select id="usage-days-select" class="form-select form-select-sm w-auto bg-themed">
                                        <option value="7">Last 7 days</option>
                                        <option value="30" selected>Last 30 days</option>
                                        <option value="90">Last 90 days</option>
                                    </select>
                                </div>
                            </div>
                            <p class="settings-desc mb-2">Tracked from actual provider token usage and response latency. <span id="pricing-sync-meta" class="text-primary"></span></p>
                            <div id="usage-dashboard-body">
                                <div class="text-center py-4 text-muted"><i class="fa-solid fa-circle-notch fa-spin me-2"></i>Loading usage telemetry...</div>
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
                                        <textarea id="edit-persona-instructions" class="form-control form-control-sm" rows="5" placeholder="You are an expert programmer..."></textarea>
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

                        <!-- ── Prompt Library ───────────────────── -->
                        <div class="tab-pane fade" id="sp-prompts">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <h6 class="settings-heading mb-0">Prompt Library &amp; Slash Templates</h6>
                                <button class="btn btn-sm btn-primary rounded-pill" id="add-prompt-btn">
                                    <i class="fa-solid fa-plus me-1"></i> New Template
                                </button>
                            </div>
                            <p class="settings-desc">Save reusable prompt snippets triggered via <code>/slug</code> in the composer or <code>Ctrl+K</code> Command Palette.</p>

                            <div id="prompts-list-container" class="mb-3">
                                <div class="text-center py-3 text-muted small">Loading templates...</div>
                            </div>

                            <div id="prompt-editor-card" class="card bg-themed border-themed d-none">
                                <div class="card-body p-3">
                                    <h6 class="fs-6 fw-bold mb-3" id="prompt-editor-title">Create Slash Template</h6>
                                    <input type="hidden" id="edit-prompt-id" value="0">
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold mb-1">Slash Trigger</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-themed">/</span>
                                                <input type="text" id="edit-prompt-slug" class="form-control" placeholder="e.g. sql-opt">
                                            </div>
                                        </div>
                                        <div class="col-md-8">
                                            <label class="form-label small fw-semibold mb-1">Title</label>
                                            <input type="text" id="edit-prompt-title" class="form-control form-control-sm" placeholder="Optimize MySQL Query">
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small fw-semibold mb-1">Prompt Template</label>
                                        <textarea id="edit-prompt-content" class="form-control form-control-sm" rows="4" placeholder="Analyze the execution plan and rewrite this query with optimal indexes:"></textarea>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <button class="btn btn-sm btn-primary flex-grow-1" id="save-prompt-btn">Save Template</button>
                                        <button class="btn btn-sm btn-outline-secondary" id="cancel-prompt-btn">Cancel</button>
                                    </div>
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
                        </div>

                        <!-- ── General & Web Search ─────────────── -->
                        <div class="tab-pane fade" id="sp-general">
                            <h6 class="settings-heading">General &amp; Web Search Grounding</h6>
                            <p class="settings-desc">Configure optional Tavily or Brave Search API keys for non-Gemini web grounding (Gemini uses native Google Search automatically when Web Search is toggled on).</p>

                            <div class="row g-3 mb-3">
                                <div class="col-md-5">
                                    <label class="form-label small fw-semibold mb-1">Web Search Provider</label>
                                    <select id="web-search-provider" class="form-select form-select-sm bg-themed">
                                        <option value="">Gemini Native Only</option>
                                        <option value="tavily">Tavily Search</option>
                                        <option value="brave">Brave Search</option>
                                    </select>
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label small fw-semibold mb-1">Search API Key (encrypted in MySQL)</label>
                                    <input type="password" id="web-search-apikey" class="form-control form-control-sm bg-themed" placeholder="tvly-... or BSA..." autocomplete="off">
                                    <small id="web-search-key-status" class="text-muted"></small>
                                </div>
                            </div>
                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" id="save-web-search-btn">
                                <i class="fa-solid fa-check me-1"></i>Save Search Config
                            </button>
                        </div>

                        <!-- ── Models & Tokens ───────────────────── -->
                        <div class="tab-pane fade" id="sp-models">
                            <h6 class="settings-heading">Simultaneous Models &amp; Discovery</h6>
                            <p class="settings-desc">Configure up to 6 AI worker models (cloud or local) to run side-by-side, plus a <strong>Master Model</strong> (slot 7). Click <i class="fa-solid fa-rotate"></i> to discover live models from each provider.</p>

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

                                <div class="card-body px-3 py-3">
                                    <div class="d-flex flex-column gap-2">
                                        <div class="custom-baseurl-wrap d-none" id="model_baseurl_wrap_<?= $s['slot'] ?>">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-themed border-end-0 text-muted"><i class="fa-solid fa-server"></i></span>
                                                <input type="url" class="form-control model-baseurl border-start-0 ps-0 bg-themed" data-slot="<?= $s['slot'] ?>" id="model_baseurl_<?= $s['slot'] ?>" placeholder="http://localhost:11434/v1">
                                            </div>
                                            <div class="d-flex gap-1 mt-1 flex-wrap">
                                                <button type="button" class="btn btn-outline-secondary py-0 px-2 baseurl-preset-btn" data-slot="<?= $s['slot'] ?>" data-url="http://localhost:11434/v1" style="font-size:0.68rem;">Ollama</button>
                                                <button type="button" class="btn btn-outline-secondary py-0 px-2 baseurl-preset-btn" data-slot="<?= $s['slot'] ?>" data-url="http://localhost:1234/v1" style="font-size:0.68rem;">LM Studio</button>
                                                <button type="button" class="btn btn-outline-secondary py-0 px-2 baseurl-preset-btn" data-slot="<?= $s['slot'] ?>" data-url="http://localhost:8000/v1" style="font-size:0.68rem;">vLLM</button>
                                            </div>
                                        </div>

                                        <div class="input-group input-group-sm">
                                            <select class="form-select form-select-sm model-name bg-themed" data-slot="<?= $s['slot'] ?>" id="model_name_<?= $s['slot'] ?>">
                                                <option value="">-- Select Model --</option>
                                            </select>
                                            <button type="button" class="btn btn-outline-primary discover-models-btn" data-slot="<?= $s['slot'] ?>" title="Fetch live models from provider /models endpoint">
                                                <i class="fa-solid fa-rotate"></i>
                                            </button>
                                        </div>

                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text bg-themed border-end-0 text-muted"><i class="fa-solid fa-tag"></i></span>
                                            <input type="text" class="form-control model-custom-id border-start-0 ps-0 bg-themed" data-slot="<?= $s['slot'] ?>" id="model_custom_id_<?= $s['slot'] ?>" placeholder="Or enter custom model ID (overrides list)" autocomplete="off">
                                        </div>

                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text bg-themed border-end-0 text-muted"><i class="fa-solid fa-key"></i></span>
                                            <input type="password" class="form-control model-apikey border-start-0 ps-0 bg-themed" data-slot="<?= $s['slot'] ?>" id="model_apikey_<?= $s['slot'] ?>" placeholder="API Key / Token" autocomplete="off">
                                        </div>

                                        <div class="mt-1">
                                            <button class="btn btn-link btn-sm p-0 text-decoration-none text-muted small d-flex align-items-center gap-1" type="button" data-bs-toggle="collapse" data-bs-target="#slot_tuning_<?= $s['slot'] ?>">
                                                <i class="fa-solid fa-sliders"></i>
                                                <span>Slot Tuning (Temp, Tokens, Reasoning, History)</span>
                                            </button>
                                            <div class="collapse mt-2" id="slot_tuning_<?= $s['slot'] ?>">
                                                <div class="row g-2 p-2 rounded-3 border border-themed bg-black bg-opacity-10">
                                                    <div class="col-6">
                                                        <label class="form-label mb-0 text-muted" style="font-size:0.7rem;">Temperature (0–2)</label>
                                                        <input type="number" step="0.1" min="0" max="2" class="form-control form-control-sm model-temperature bg-themed" data-slot="<?= $s['slot'] ?>" id="model_temperature_<?= $s['slot'] ?>" placeholder="Default">
                                                    </div>
                                                    <div class="col-6">
                                                        <label class="form-label mb-0 text-muted" style="font-size:0.7rem;">Max Tokens</label>
                                                        <input type="number" step="128" min="64" max="200000" class="form-control form-control-sm model-max-tokens bg-themed" data-slot="<?= $s['slot'] ?>" id="model_max_tokens_<?= $s['slot'] ?>" placeholder="Default">
                                                    </div>
                                                    <div class="col-6">
                                                        <label class="form-label mb-0 text-muted" style="font-size:0.7rem;">Reasoning Effort</label>
                                                        <select class="form-select form-select-sm model-reasoning-effort bg-themed" data-slot="<?= $s['slot'] ?>" id="model_reasoning_effort_<?= $s['slot'] ?>">
                                                            <option value="">Default</option>
                                                            <option value="low">Low</option>
                                                            <option value="medium">Medium</option>
                                                            <option value="high">High</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-6">
                                                        <label class="form-label mb-0 text-muted" style="font-size:0.7rem;">History Limit</label>
                                                        <input type="number" min="1" max="500" class="form-control form-control-sm model-history-limit bg-themed" data-slot="<?= $s['slot'] ?>" id="model_history_limit_<?= $s['slot'] ?>" placeholder="Unlimited">
                                                    </div>
                                                    <div class="col-6">
                                                        <label class="form-label mb-0 text-muted" style="font-size:0.7rem;">Input $/1M (optional)</label>
                                                        <input type="number" step="0.01" min="0" class="form-control form-control-sm bg-themed" data-slot="<?= $s['slot'] ?>" id="model_input_cost_<?= $s['slot'] ?>" placeholder="Auto (live)">
                                                    </div>
                                                    <div class="col-6">
                                                        <label class="form-label mb-0 text-muted" style="font-size:0.7rem;">Output $/1M (optional)</label>
                                                        <input type="number" step="0.01" min="0" class="form-control form-control-sm bg-themed" data-slot="<?= $s['slot'] ?>" id="model_output_cost_<?= $s['slot'] ?>" placeholder="Auto (live)">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        <small class="text-muted model-key-status" id="model_status_<?= $s['slot'] ?>"></small>
                                    </div>
                                </div>
                            </div>
                            </div>
                            <?php endforeach ?>
                            </div>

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
                    <i class="fa-solid fa-check me-1"></i> Save Models
                </button>
            </div>
        </div>
    </div>
</div>
