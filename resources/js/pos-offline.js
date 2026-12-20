/**
 * PredictChain POS offline tolerance (Slice 3).
 *
 * The counter keeps working through brief internet drops:
 *  - `PredictChainPosOffline.enqueue(order)` stores an order in localStorage
 *    (key: predictchain-pos-queue-v1) instead of POSTing it.
 *  - On `online` (and every 30s while online) `sync()` replays the queue
 *    against POST /pos/sync. Each entry carries `client_uuid`, which the
 *    server uses as the order's idempotency key — a retried sync can
 *    never create the same order twice.
 *  - Entries the server rejects (e.g. an item went unavailable while
 *    offline) stay in a `failed` list the cashier can review and fix;
 *    entries that succeed are removed from the queue.
 *  - The sync badge in the staff header shows queued / failed counts.
 *
 * Wire-up: the POS posts through this module instead of fetch directly:
 *
 *   const result = await PredictChainPosOffline.submitOrder(orderPayload);
 *   // result = { queued: true } when offline, or the server response.
 *
 * Nothing here touches money: totals are recomputed server-side on sync.
 */
(function () {
    'use strict';

    const QUEUE_KEY = 'predictchain-pos-queue-v1';
    const FAILED_KEY = 'predictchain-pos-failed-v1';
    const SYNC_URL = '/pos/sync';
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    function read(key) {
        try {
            return JSON.parse(localStorage.getItem(key) ?? '[]');
        } catch {
            return [];
        }
    }

    function write(key, value) {
        localStorage.setItem(key, JSON.stringify(value));
    }

    function uuid() {
        return (crypto.randomUUID ? crypto.randomUUID() : 'pos-' + Date.now() + '-' + Math.random().toString(36).slice(2));
    }

    function badge() {
        const queued = read(QUEUE_KEY).length;
        const failed = read(FAILED_KEY).length;
        document.dispatchEvent(new CustomEvent('pos-queue-changed', { detail: { queued, failed } }));
        const el = document.getElementById('pos-offline-badge');
        if (el) {
            el.textContent = queued > 0 ? `Offline queue: ${queued} order${queued === 1 ? '' : 's'}` : '';
            el.hidden = queued === 0 && failed === 0;
        }
    }

    async function sync() {
        const queued = read(QUEUE_KEY);
        if (queued.length === 0 || !navigator.onLine) {
            badge();
            return { synced: 0, failed: read(FAILED_KEY).length };
        }

        let response;
        try {
            response = await fetch(SYNC_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' },
                body: JSON.stringify({ queued }),
            });
        } catch {
            // Still offline (or the server is unreachable): keep the queue.
            badge();
            return { synced: 0, failed: queued.length };
        }

        if (!response.ok) {
            badge();
            return { synced: 0, failed: queued.length };
        }

        const { results = [] } = await response.json();
        const failed = read(FAILED_KEY);
        const remaining = [];
        for (const result of results) {
            if (result.status === 'created') continue;
            const entry = queued.find((q) => q.client_uuid === result.client_uuid);
            if (entry) failed.push({ ...entry, reason: result.reason ?? 'Rejected by the server.' });
        }
        // Entries the server never answered for stay queued for the next attempt.
        const answered = new Set(results.map((r) => r.client_uuid));
        for (const entry of queued) {
            if (!answered.has(entry.client_uuid)) remaining.push(entry);
        }
        write(QUEUE_KEY, remaining);
        write(FAILED_KEY, failed);
        badge();
        return { synced: results.filter((r) => r.status === 'created').length, failed: failed.length };
    }

    async function submitOrder(payload) {
        const entry = { client_uuid: uuid(), created_at_client: new Date().toISOString(), ...payload };
        if (!navigator.onLine) {
            const queued = read(QUEUE_KEY);
            queued.push(entry);
            write(QUEUE_KEY, queued);
            badge();
            return { queued: true, client_uuid: entry.client_uuid };
        }
        const result = await sync();
        if (result.synced === 0 && read(QUEUE_KEY).length > 0) {
            // Sync endpoint unreachable — fall back to queueing.
            const queued = read(QUEUE_KEY);
            queued.push(entry);
            write(QUEUE_KEY, queued);
            badge();
            return { queued: true, client_uuid: entry.client_uuid };
        }
        return { queued: false, client_uuid: entry.client_uuid };
    }

    window.PredictChainPosOffline = {
        enqueue(payload) {
            const entry = { client_uuid: uuid(), created_at_client: new Date().toISOString(), ...payload };
            const queued = read(QUEUE_KEY);
            queued.push(entry);
            write(QUEUE_KEY, queued);
            badge();
            return entry.client_uuid;
        },
        submitOrder,
        sync,
        queued() { return read(QUEUE_KEY); },
        failed() { return read(FAILED_KEY); },
        clearFailed() { write(FAILED_KEY, []); badge(); },
    };

    window.addEventListener('online', () => { sync(); });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) sync(); });
    setInterval(() => { if (navigator.onLine) sync(); }, 30000);
    badge();
})();
