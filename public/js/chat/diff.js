// Zero-dependency line-based LCS diff engine for comparing two model responses

import { escapeHtml } from './state.js';

export function computeLineDiff(leftText, rightText) {
    const a = (leftText || '').split('\n');
    const b = (rightText || '').split('\n');
    const MAX_LINES = 600;
    const aSlice = a.slice(0, MAX_LINES);
    const bSlice = b.slice(0, MAX_LINES);
    const m = aSlice.length;
    const n = bSlice.length;

    const dp = Array.from({ length: m + 1 }, () => new Uint16Array(n + 1));
    for (let i = m - 1; i >= 0; i--) {
        for (let j = n - 1; j >= 0; j--) {
            dp[i][j] = aSlice[i] === bSlice[j]
                ? dp[i + 1][j + 1] + 1
                : (dp[i + 1][j] >= dp[i][j + 1] ? dp[i + 1][j] : dp[i][j + 1]);
        }
    }

    const ops = [];
    let i = 0, j = 0, added = 0, removed = 0;
    while (i < m && j < n) {
        if (aSlice[i] === bSlice[j]) {
            ops.push({ type: 'eq', leftNum: i + 1, rightNum: j + 1, text: aSlice[i] });
            i++; j++;
        } else if (dp[i + 1][j] >= dp[i][j + 1]) {
            ops.push({ type: 'del', leftNum: i + 1, rightNum: '', text: aSlice[i] });
            removed++; i++;
        } else {
            ops.push({ type: 'add', leftNum: '', rightNum: j + 1, text: bSlice[j] });
            added++; j++;
        }
    }
    while (i < m) { ops.push({ type: 'del', leftNum: i + 1, rightNum: '', text: aSlice[i] }); removed++; i++; }
    while (j < n) { ops.push({ type: 'add', leftNum: '', rightNum: j + 1, text: bSlice[j] }); added++; j++; }

    return { ops, added, removed, truncated: a.length > MAX_LINES || b.length > MAX_LINES };
}

export function renderDiffHtml(leftEntry, rightEntry) {
    const { ops, added, removed, truncated } = computeLineDiff(leftEntry?.content || '', rightEntry?.content || '');
    const linesHtml = ops.map(op => {
        const cls  = op.type === 'add' ? 'diff-add' : (op.type === 'del' ? 'diff-del' : '');
        const sign = op.type === 'add' ? '+' : (op.type === 'del' ? '-' : ' ');
        const num  = op.type === 'add' ? op.rightNum : op.leftNum;
        return `<div class="diff-line ${cls}"><span class="diff-line-num">${num}</span><span class="diff-line-sign">${sign}</span><span class="diff-line-text">${escapeHtml(op.text)}</span></div>`;
    }).join('');

    return {
        statsHtml: `<span class="badge bg-success bg-opacity-25 text-success">+${added}</span> <span class="badge bg-danger bg-opacity-25 text-danger">-${removed}</span>${truncated ? ' <span class="badge bg-warning text-dark">Truncated at 600 lines</span>' : ''}`,
        bodyHtml: `<div class="diff-output">${linesHtml || '<div class="p-3 text-muted small">No differences.</div>'}</div>`,
    };
}
