// Minimal Chrome DevTools Protocol client shared by the scripts/qa checks.
// No dependencies: Node 22+ ships fetch and WebSocket.
//
// Expects a Chrome started with --remote-debugging-port (default 9333):
//   "C:/Program Files/Google/Chrome/Application/chrome.exe" --headless=new \
//     --remote-debugging-port=9333 --user-data-dir="$TMP/pl-qa-profile" about:blank

export const BASE = process.env.QA_BASE_URL || 'http://localhost:8080';
const DEBUG_PORT = process.env.QA_CHROME_PORT || '9333';

export const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

export async function connect() {
    const target = await (await fetch(`http://127.0.0.1:${DEBUG_PORT}/json/new?about:blank`, { method: 'PUT' })).json();
    const ws = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((r) => ws.addEventListener('open', r, { once: true }));

    let id = 0;
    const pending = new Map();
    const consoleErrors = [];
    const consoleWarnings = [];

    ws.addEventListener('message', (ev) => {
        const msg = JSON.parse(ev.data);
        if (msg.id && pending.has(msg.id)) {
            pending.get(msg.id)(msg);
            pending.delete(msg.id);
        } else if (msg.method === 'Runtime.exceptionThrown') {
            consoleErrors.push('EXCEPTION ' + (msg.params.exceptionDetails.exception?.description || msg.params.exceptionDetails.text));
        } else if (msg.method === 'Runtime.consoleAPICalled') {
            const text = msg.params.args.map((a) => a.value ?? a.description).join(' ');
            if (msg.params.type === 'error') consoleErrors.push('console.error ' + text);
            if (msg.params.type === 'warning') consoleWarnings.push(text);
        } else if (msg.method === 'Log.entryAdded' && msg.params.entry.level === 'error') {
            consoleErrors.push('log ' + msg.params.entry.text + ' ' + (msg.params.entry.url || ''));
        }
    });

    const send = (method, params = {}) => new Promise((resolve) => {
        const mid = ++id;
        pending.set(mid, resolve);
        ws.send(JSON.stringify({ id: mid, method, params }));
    });

    const evaluate = async (expression) => {
        const res = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (res.result?.exceptionDetails) {
            throw new Error(res.result.exceptionDetails.exception?.description || 'eval error');
        }
        return res.result?.result?.value;
    };

    /** Navigate and wait for the wizard (deferred module + init) to settle. */
    const load = async (url) => {
        await send('Page.navigate', { url });
        for (let i = 0; i < 60; i++) {
            await sleep(250);
            if ((await evaluate('document.readyState')) === 'complete' && (await evaluate('!!document.querySelector("#petInfoForm")'))) break;
        }
        await sleep(1500);
    };

    await send('Page.enable');
    await send('Runtime.enable');
    await send('Log.enable');

    return { ws, send, evaluate, load, consoleErrors, consoleWarnings, close: () => ws.close() };
}

/** PASS/FAIL recorder that prints as it goes. */
export function checker() {
    const results = [];
    const check = (label, actual, expected) => {
        const ok = JSON.stringify(actual) === JSON.stringify(expected);
        const line = `${ok ? 'PASS' : 'FAIL'}  ${label}: ${JSON.stringify(actual)}${ok ? '' : '  (expected ' + JSON.stringify(expected) + ')'}`;
        results.push(line);
        console.log(line);
    };
    const failed = () => results.some((r) => r.startsWith('FAIL'));
    return { check, failed };
}
