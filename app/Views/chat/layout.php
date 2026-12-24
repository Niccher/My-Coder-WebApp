<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $title ?? 'myCoder Chat'?>
    </title>

    <?= csrf_meta() ?>

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="<?= base_url('favicon.png')?>">

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!-- Animate.css for smooth transitions -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" />

    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

    <!-- Prism.js for code highlighting -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-okaidia.min.css" rel="stylesheet" />

    <!-- KaTeX for math rendering -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css">

    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?= base_url('css/chat.css') ?>?v=<?= file_exists(FCPATH . 'css/chat.css') ? filemtime(FCPATH . 'css/chat.css') : '1.0' ?>">
</head>

<body data-theme="dark">
    <script>
        (function() {
            var theme = localStorage.getItem('chat-theme');
            if (theme) document.body.setAttribute('data-theme', theme);
        })();
    </script>

    <div class="d-flex" id="app-layout">
        <!-- Sidebar Backdrop -->
        <div class="sidebar-backdrop" id="sidebar-backdrop"></div>

        <!-- Sidebar -->
        <?= $this->include('chat/sidebar')?>

        <!-- Main Content -->
        <main id="main-content" class="position-relative">
            <!-- Mobile Sidebar Toggle -->
            <button class="btn btn-link d-md-none position-absolute top-0 start-0 mt-3 ms-3 text-themed" id="mobile-sidebar-toggle" style="z-index: 100;">
                <i class="fa-solid fa-bars fs-4"></i>
            </button>

            <?= $this->renderSection('content')?>
        </main>

        <!-- Slide-out Live Artifact / Preview Drawer -->
        <aside id="artifact-drawer" class="artifact-drawer" aria-hidden="true">
            <div class="artifact-drawer-header d-flex align-items-center justify-content-between px-3 py-2 border-bottom border-themed">
                <div class="d-flex align-items-center gap-2 min-width-0">
                    <span class="badge bg-primary bg-opacity-25 text-primary" id="artifact-lang-badge">HTML</span>
                    <span class="fw-semibold small text-truncate" id="artifact-title">Live Preview</span>
                </div>
                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                    <div class="btn-group btn-group-sm me-1" role="group" aria-label="Artifact view mode">
                        <button type="button" class="btn btn-outline-secondary active" id="artifact-tab-preview" title="Rendered Preview">
                            <i class="fa-solid fa-eye me-1"></i>Preview
                        </button>
                        <button type="button" class="btn btn-outline-secondary" id="artifact-tab-code" title="Source Code">
                            <i class="fa-solid fa-code me-1"></i>Code
                        </button>
                    </div>
                    <button type="button" class="btn btn-sm btn-link text-themed p-1" id="artifact-refresh-btn" title="Reload Preview">
                        <i class="fa-solid fa-rotate-right"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-link text-themed p-1" id="artifact-copy-btn" title="Copy Code">
                        <i class="fa-regular fa-copy"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-link text-themed p-1" id="artifact-download-btn" title="Download File">
                        <i class="fa-solid fa-download"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-link text-themed p-1" id="artifact-expand-btn" title="Toggle Wide Mode">
                        <i class="fa-solid fa-up-right-and-down-left-from-center"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-link text-themed p-1" id="artifact-close-btn" title="Close Preview">
                        <i class="fa-solid fa-xmark fs-6"></i>
                    </button>
                </div>
            </div>
            <div class="artifact-drawer-body flex-grow-1 position-relative">
                <div id="artifact-preview-pane" class="w-100 h-100">
                    <iframe id="artifact-sandbox-frame"
                            class="w-100 h-100 border-0"
                            sandbox="allow-scripts"
                            referrerpolicy="no-referrer"
                            title="Sandboxed Artifact Preview"></iframe>
                    <div id="artifact-rich-stage" class="w-100 h-100 overflow-auto p-4 d-none"></div>
                </div>
                <div id="artifact-code-pane" class="w-100 h-100 overflow-auto p-3 d-none">
                    <pre class="m-0 p-3 rounded-3" style="background: #212529;"><code id="artifact-code-content"></code></pre>
                </div>
            </div>
        </aside>
    </div>

    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

    <!-- Bootstrap Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <!-- DOMPurify, Marked.js, Prism.js -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/dompurify/3.0.9/purify.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/marked/9.1.5/marked.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-markup-templating.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-python.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-javascript.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-php.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-css.min.js"></script>

    <!-- KaTeX & Auto-Render -->
    <script defer src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/contrib/auto-render.min.js"></script>

    <!-- Mermaid.js for diagrams -->
    <script src="https://cdn.jsdelivr.net/npm/mermaid@10.9.1/dist/mermaid.min.js"></script>

    <!-- Modular ES Module Chat Workspace -->
    <script type="module" src="<?= base_url('js/chat/app.js') ?>?v=<?= file_exists(FCPATH . 'js/chat/app.js') ? filemtime(FCPATH . 'js/chat/app.js') : '2.0' ?>"></script>

    <!-- Custom Scripts from Views -->
    <?= $this->renderSection('scripts') ?>
</body>

</html>
