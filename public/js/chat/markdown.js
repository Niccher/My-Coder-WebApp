// Markdown, Prism, DOMPurify, KaTeX, inline Mermaid, and Collapsible Reasoning Traces

import { state, escapeHtml } from './state.js';

const PREVIEWABLE_LANGS = new Set(['html', 'htm', 'svg', 'mermaid', 'css', 'js', 'javascript', 'latex', 'tex', 'math']);
let artifactSeq = 0;
let mermaidSeq = 0;

export function initMarkdownRenderer() {
    if (typeof mermaid !== 'undefined') {
        mermaid.initialize({
            startOnLoad: false,
            theme: (localStorage.getItem('chat-theme') === 'white' || localStorage.getItem('chat-theme') === 'solarized') ? 'default' : 'dark',
            securityLevel: 'strict',
        });
    }

    const renderer = new marked.Renderer();
    renderer.code = function (code, language) {
        const lang = (language || '').trim().toLowerCase();
        const validLang = !!(lang && Prism.languages[lang]);
        const highlighted = validLang ? Prism.highlight(code, Prism.languages[lang], lang) : escapeHtml(code);
        const langClass = validLang ? `language-${lang}` : '';
        const langLabel = lang ? lang.toUpperCase() : 'CODE';
        const langIcons = {
            js: 'fa-brands fa-js', javascript: 'fa-brands fa-js', ts: 'fa-solid fa-code', typescript: 'fa-solid fa-code',
            py: 'fa-brands fa-python', python: 'fa-brands fa-python', php: 'fa-brands fa-php',
            html: 'fa-brands fa-html5', htm: 'fa-brands fa-html5', css: 'fa-brands fa-css3-alt',
            svg: 'fa-solid fa-bezier-curve', mermaid: 'fa-solid fa-diagram-project',
            latex: 'fa-solid fa-square-root-variable', tex: 'fa-solid fa-square-root-variable', math: 'fa-solid fa-square-root-variable',
            json: 'fa-solid fa-brackets-curly', md: 'fa-brands fa-markdown',
        };
        const iconClass = langIcons[lang] || 'fa-solid fa-code';

        const artId = 'art_' + (++artifactSeq);
        state.artifacts[artId] = { code, language: lang || 'text' };

        const previewBtn = PREVIEWABLE_LANGS.has(lang)
            ? `<button type="button" class="btn btn-sm btn-primary preview-artifact-btn py-0 px-2 d-flex align-items-center gap-1" data-artifact-id="${artId}" style="font-size: 0.75rem;"><i class="fa-solid fa-play"></i> Preview</button>`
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
                        <button type="button" class="btn btn-sm btn-outline-light copy-code-btn py-0 px-2 d-flex align-items-center gap-1" style="font-size: 0.75rem;"><i class="fa-regular fa-copy"></i> Copy</button>
                    </div>
                </div>
                ${inlineMermaid}
                <div class="card-body p-0">
                    <pre class="${langClass} m-0 p-3" style="background-color: #212529 !important;"><code>${highlighted}</code></pre>
                </div>
            </div>
        `;
    };

    marked.setOptions({ renderer, breaks: true, gfm: true });

    $(document).on('click', '.copy-code-btn', function () {
        const $btn = $(this);
        const code = $btn.closest('.code-block-card, .card').find('pre code').text();
        navigator.clipboard.writeText(code).then(() => {
            const orig = $btn.html();
            $btn.html('<i class="fa-solid fa-check"></i> Copied!').addClass('text-success');
            setTimeout(() => $btn.html(orig).removeClass('text-success'), 2000);
        });
    });
}

export function renderSafeMarkdown(content) {
    if (!content) return '';
    // Fail-closed: if DOMPurify failed to load, render escaped plain text instead of raw HTML
    if (typeof DOMPurify === 'undefined') {
        return escapeHtml(content);
    }
    const raw = marked.parse(content);
    return DOMPurify.sanitize(raw, { ADD_ATTR: ['data-artifact-id', 'data-rendered'] });
}

export function enhanceRichContent($root) {
    if (!$root || !$root.length) return;
    if (typeof renderMathInElement === 'function') {
        try {
            renderMathInElement($root[0], {
                delimiters: [
                    { left: '$$', right: '$$', display: true },
                    { left: '\\[', right: '\\]', display: true },
                    { left: '$', right: '$', display: false },
                    { left: '\\(', right: '\\)', display: false },
                ],
                throwOnError: false,
                ignoredTags: ['script', 'noscript', 'style', 'textarea', 'pre', 'code'],
            });
        } catch { /* ignore malformed LaTeX */ }
    }
    if (typeof mermaid !== 'undefined') {
        $root.find('.mermaid-inline-target[data-rendered="false"]').each(function () {
            const $el = $(this);
            const art = state.artifacts[$el.data('artifact-id')];
            $el.attr('data-rendered', 'true');
            if (!art?.code) return;
            mermaid.render('mmd_inline_' + (++mermaidSeq), art.code)
                .then(res => {
                    const safeSvg = typeof DOMPurify !== 'undefined'
                        ? DOMPurify.sanitize(res.svg, { USE_PROFILES: { svg: true, svgFilters: true } })
                        : '';
                    $el.html(safeSvg);
                })
                .catch(() => $el.html('<span class="text-warning small"><i class="fa-solid fa-triangle-exclamation me-1"></i>Diagram syntax error — click Preview or inspect code below.</span>'));
        });
    }
}

export function extractInlineReasoning(text) {
    if (!text) return { content: '', reasoning: '' };
    const captured = [];
    let cleaned = text;
    [/<think>([\s\S]*?)<\/think>/gi, /<thought>([\s\S]*?)<\/thought>/gi, /\[THOUGHT\]([\s\S]*?)\[\/THOUGHT\]/gi].forEach(rx => {
        cleaned = cleaned.replace(rx, (_, inner) => {
            if (inner && inner.trim()) captured.push(inner.trim());
            return '';
        });
    });
    return { content: cleaned.trim(), reasoning: captured.join('\n\n').trim() };
}

export function formatReasoningDuration(ms) {
    if (!ms || ms <= 0) return 'Reasoning Trace';
    const sec = ms / 1000;
    return sec < 10 ? `Thought for ${sec.toFixed(1)}s` : `Thought for ${Math.round(sec)}s`;
}

export function buildReasoningAccordionHtml(reasoning, reasoningMs, isOpen = false) {
    if (!reasoning || !reasoning.trim()) return '';
    return `
        <details class="reasoning-accordion" ${isOpen ? 'open' : ''}>
            <summary>
                <i class="fa-solid fa-brain text-primary"></i>
                <span>${escapeHtml(formatReasoningDuration(reasoningMs))}</span>
                <i class="fa-solid fa-chevron-down reasoning-chevron"></i>
            </summary>
            <div class="reasoning-accordion-body markdown-body">${renderSafeMarkdown(reasoning)}</div>
        </details>
    `;
}
