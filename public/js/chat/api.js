// CSRF-aware JSON, FormData, and Server-Sent Events (SSE) fetch helpers

export function getCsrfToken() {
    return document.querySelector('meta[name="X-CSRF-TOKEN"]')?.getAttribute('content') || '';
}

function handleSessionExpiry(res) {
    if (res.status === 401 || (res.redirected && res.url && res.url.includes('/login'))) {
        window.location.href = '/login';
        throw new Error('Your session has expired. Redirecting to login...');
    }
}

export async function apiJson(url, { method = 'GET', body = null, signal = undefined } = {}) {
    const headers = { 'X-CSRF-TOKEN': getCsrfToken(), 'Accept': 'application/json' };
    const init = { method, headers, signal };
    if (body !== null) {
        headers['Content-Type'] = 'application/json';
        init.body = JSON.stringify(body);
    }
    const res = await fetch(url, init);
    handleSessionExpiry(res);
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const msg = data?.messages?.error || data?.message || `Request failed (${res.status})`;
        const err = new Error(msg);
        err.status = res.status;
        err.payload = data;
        throw err;
    }
    return data;
}

export async function apiForm(url, formData) {
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': getCsrfToken() },
        body: formData,
    });
    handleSessionExpiry(res);
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const msg = typeof data?.messages === 'object'
            ? Object.values(data.messages).join(' ')
            : (data?.message || `Request failed (${res.status})`);
        throw new Error(msg);
    }
    return data;
}

/**
 * POST JSON to an SSE endpoint and invoke `onEvent(eventName, data)` in real time.
 */
export async function streamSse(url, body, { signal, onEvent }) {
    const res = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'text/event-stream',
            'X-CSRF-TOKEN': getCsrfToken(),
        },
        body: JSON.stringify(body),
        signal,
    });

    handleSessionExpiry(res);

    if (!res.ok) {
        const data = await res.json().catch(() => ({}));
        throw new Error(data?.messages?.error || data?.message || `Streaming error (${res.status})`);
    }

    const reader = res.body.getReader();
    const decoder = new TextDecoder('utf-8');
    let buffer = '';

    while (true) {
        const { done, value } = await reader.read();
        if (done) break;
        buffer += decoder.decode(value, { stream: true });

        let boundary;
        while ((boundary = buffer.indexOf('\n\n')) !== -1) {
            const rawBlock = buffer.slice(0, boundary);
            buffer = buffer.slice(boundary + 2);

            let eventName = 'message';
            const dataLines = [];
            rawBlock.split('\n').forEach(line => {
                if (line.startsWith('event:')) {
                    eventName = line.slice(6).trim();
                } else if (line.startsWith('data:')) {
                    dataLines.push(line.slice(5).trim());
                }
            });

            if (dataLines.length > 0) {
                const rawData = dataLines.join('\n');
                let parsed = rawData;
                try { parsed = JSON.parse(rawData); } catch { /* plain text */ }
                onEvent(eventName, parsed);
            }
        }
    }
}
