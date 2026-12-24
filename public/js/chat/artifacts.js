// Slide-out Sandboxed Live Artifact / Preview Drawer

import { state, escapeHtml, downloadBlob } from './state.js';
import { showToast } from './dialogs.js';

let activeArtifact = null;
let drawerMermaidSeq = 0;

// Security invariant: sandboxed iframe runs with `sandbox="allow-scripts"` (opaque origin,
// no parent DOM/cookie access) plus a restrictive CSP meta tag that blocks outbound network
// requests (`connect-src 'none'`) to prevent data exfiltration from AI-generated artifacts.
const SANDBOX_CSP = `<meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data: blob:; font-src data:;">`;

function buildSandboxSrcDoc(code, language) {
    const lang = (language || 'html').toLowerCase();
    if (lang === 'html' || lang === 'htm') {
        if (/<html[\s>]/i.test(code)) {
            return /<head[\s>]/i.test(code)
                ? code.replace(/<head([^>]*)>/i, `<head$1>${SANDBOX_CSP}`)
                : `${SANDBOX_CSP}${code}`;
        }
        return `<!DOCTYPE html><html><head><meta charset="utf-8">${SANDBOX_CSP}<meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font-family:Inter,system-ui,sans-serif;padding:20px;margin:0;color:#111827;background:#fff;}</style></head><body>${code}</body></html>`;
    }
    if (lang === 'svg') {
        return `<!DOCTYPE html><html><head><meta charset="utf-8">${SANDBOX_CSP}<style>html,body{height:100%;margin:0;display:flex;align-items:center;justify-content:center;background:#fff;}svg{max-width:95vw;max-height:95vh;height:auto;}</style></head><body>${code}</body></html>`;
    }
    if (lang === 'css') {
        const safeCss = code.replace(/<\/style>/gi, '<\\/style>');
        return `<!DOCTYPE html><html><head><meta charset="utf-8">${SANDBOX_CSP}<style>${safeCss}</style></head><body style="font-family:Inter,system-ui,sans-serif;padding:24px;"><div class="preview-demo"><h2>CSS Preview</h2><p>Styled sample content.</p><button>Button</button></div></body></html>`;
    }
    const safeCode = code.replace(/<\/script>/gi, '<\\/script>');
    return `<!DOCTYPE html><html><head><meta charset="utf-8">${SANDBOX_CSP}<style>body{font-family:monospace;background:#0f172a;color:#e2e8f0;padding:16px;margin:0;}pre{white-space:pre-wrap;margin:4px 0;padding:6px 10px;border-radius:6px;background:rgba(255,255,255,0.06);}.err{color:#f87171;}</style></head><body><div id="app"></div><div id="console-out"></div><script>(function(){const out=document.getElementById('console-out');const log=(cls,args)=>{const p=document.createElement('pre');if(cls)p.className=cls;p.textContent=args.map(a=>typeof a==='object'?JSON.stringify(a,null,2):String(a)).join(' ');out.appendChild(p);};console.log=(...a)=>log('',a);console.error=(...a)=>log('err',a);console.warn=(...a)=>log('err',a);try{${safeCode}}catch(e){log('err',[e.stack||e.message]);}})();<\/script></body></html>`;
}

function renderArtifact(art) {
    if (!art) return;
    activeArtifact = art;
    const lang = (art.language || 'html').toLowerCase();
    $('#artifact-lang-badge').text(lang.toUpperCase());
    $('#artifact-title').text(art.title || `${lang.toUpperCase()} Live Preview`);

    const validLang = !!(lang && Prism.languages[lang]);
    $('#artifact-code-content')
        .attr('class', validLang ? `language-${lang}` : '')
        .html(validLang ? Prism.highlight(art.code, Prism.languages[lang], lang) : escapeHtml(art.code));

    const $frame = $('#artifact-sandbox-frame');
    const $stage = $('#artifact-rich-stage');

    if (lang === 'mermaid') {
        $frame.addClass('d-none').attr('srcdoc', '');
        $stage.removeClass('d-none').html('<div class="text-center text-muted py-4"><i class="fa-solid fa-circle-notch fa-spin me-2"></i>Rendering diagram...</div>');
        if (typeof mermaid !== 'undefined') {
            mermaid.render('mmd_drawer_' + (++drawerMermaidSeq), art.code)
                .then(res => {
                    const safeSvg = typeof DOMPurify !== 'undefined'
                        ? DOMPurify.sanitize(res.svg, { USE_PROFILES: { svg: true, svgFilters: true } })
                        : '';
                    $stage.html(`<div class="d-flex justify-content-center">${safeSvg}</div>`);
                })
                .catch(err => $stage.html(`<div class="alert alert-danger small">Mermaid error: ${escapeHtml(err.message || String(err))}</div>`));
        }
    } else if (lang === 'latex' || lang === 'tex' || lang === 'math') {
        $frame.addClass('d-none').attr('srcdoc', '');
        $stage.removeClass('d-none').empty();
        if (typeof katex !== 'undefined') {
            try { katex.render(art.code.replace(/^\$\$|\$\$$/g, '').trim(), $stage[0], { displayMode: true, throwOnError: false }); }
            catch { $stage.text(art.code); }
        } else {
            $stage.text(art.code);
        }
    } else {
        $stage.addClass('d-none').empty();
        $frame.removeClass('d-none').attr('srcdoc', buildSandboxSrcDoc(art.code, lang));
    }
}

export function openArtifactDrawer(artifactId) {
    const art = state.artifacts[artifactId];
    if (!art) return;
    renderArtifact(art);
    $('#artifact-tab-preview').click();
    $('#artifact-drawer').addClass('open').attr('aria-hidden', 'false');
}

export function initArtifactDrawer() {
    $(document).on('click', '.preview-artifact-btn', function (e) {
        e.preventDefault();
        openArtifactDrawer($(this).data('artifact-id'));
    });
    $('#artifact-tab-preview').on('click', function () {
        $(this).addClass('active'); $('#artifact-tab-code').removeClass('active');
        $('#artifact-preview-pane').removeClass('d-none'); $('#artifact-code-pane').addClass('d-none');
    });
    $('#artifact-tab-code').on('click', function () {
        $(this).addClass('active'); $('#artifact-tab-preview').removeClass('active');
        $('#artifact-preview-pane').addClass('d-none'); $('#artifact-code-pane').removeClass('d-none');
    });
    $('#artifact-refresh-btn').on('click', () => { if (activeArtifact) renderArtifact(activeArtifact); });
    $('#artifact-copy-btn').on('click', () => {
        if (activeArtifact) navigator.clipboard.writeText(activeArtifact.code).then(() => showToast('Artifact code copied.', 'success'));
    });
    $('#artifact-download-btn').on('click', () => {
        if (!activeArtifact) return;
        const extMap = { html: 'html', htm: 'html', svg: 'svg', mermaid: 'mmd', css: 'css', js: 'js', javascript: 'js', latex: 'tex', tex: 'tex', math: 'tex' };
        downloadBlob(new Blob([activeArtifact.code], { type: 'text/plain;charset=utf-8' }), `artifact_${Date.now()}.${extMap[activeArtifact.language] || 'txt'}`);
    });
    $('#artifact-expand-btn').on('click', () => $('#artifact-drawer').toggleClass('wide'));
    $('#artifact-close-btn').on('click', () => {
        $('#artifact-drawer').removeClass('open wide').attr('aria-hidden', 'true');
        $('#artifact-sandbox-frame').attr('srcdoc', '');
    });
}
