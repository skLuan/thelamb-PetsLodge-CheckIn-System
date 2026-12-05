// Browser regression check for Plan 05 Bug 1 ("add pet stays in edit mode").
//
// There is no JS test runner in this repo, so this drives the real wizard in
// headless Chrome over the DevTools protocol (no npm dependencies; Node 22+).
//
// 1. App running at http://localhost:8080 with a fresh `npm run build`
//    (and no leftover public/hot).
// 2. Start Chrome with a throwaway profile:
//      "C:/Program Files/Google/Chrome/Application/chrome.exe" --headless=new \
//        --remote-debugging-port=9333 --user-data-dir="$TMP/pl-qa-profile" about:blank
// 3. node scripts/qa/pet-selection.mjs     → exit 0 when every check passes.
// 4. Close that Chrome (only the one started with --remote-debugging-port=9333).
//
// It clears localStorage for localhost:8080 at the start and the end.
// Against the pre-fix code it fails with ["Charlie","Bravo"]: "Add Pet" after
// step 3's "Same feeding for all" overwrote the first pet.
import { BASE, connect, checker } from './cdp.mjs';

const { evaluate, load, consoleErrors, close } = await connect();
const { check, failed } = checker();

const goStep = (n) => evaluate(`(async () => { document.querySelectorAll('#stepProgress .circle')[${n - 1}].click(); await new Promise(r => setTimeout(r, 600)); })()`);
const pets = () => evaluate(`(() => { const raw = localStorage.getItem('pl_checkin_data'); if (!raw) return []; const env = JSON.parse(raw); const d = env.data ?? env; return (d.pets || []).map(p => p.info?.petName); })()`);
const selectedPills = () => evaluate(`[...document.querySelectorAll('#petPillsContainer .pill.selected')].map(p => p.textContent.trim())`);
const buttonLabel = () => evaluate(`document.getElementById('addPetBtn')?.textContent.trim()`);
const formName = () => evaluate(`document.querySelector('#petInfoForm [name=petName]').value`);
const fillAndSubmit = (name, type, breed, color) => evaluate(`(async () => {
    const f = document.getElementById('petInfoForm');
    const set = (n, v) => { const el = f.querySelector('[name=' + n + ']'); el.value = v; el.dispatchEvent(new Event('input', {bubbles:true})); el.dispatchEvent(new Event('change', {bubbles:true})); };
    set('petName', '${name}'); set('petColor', '${color}'); set('petType', '${type}'); set('petBreed', '${breed}'); set('petWeight', '10');
    f.querySelector('#petGenderMale').checked = true; f.querySelector('#petSpayedNo').checked = true;
    f.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
    await new Promise(r => setTimeout(r, 600));
})()`);
const clickPill = (name) => evaluate(`(async () => { [...document.querySelectorAll('#petPillsContainer .pill')].find(p => p.textContent.trim() === '${name}')?.click(); await new Promise(r => setTimeout(r, 400)); })()`);



// Fresh draft on step 2
await load(`${BASE}/new-form?phone=5550009999`);
await evaluate('localStorage.clear()');
// Step 1 first, like a real client: it (re)creates the draft with the URL's phone.
await load(`${BASE}/new-form?phone=5550009999&step=1`);
await evaluate(`(async () => {
    const f = document.querySelectorAll('form')[0];
    const vals = { phone: '5550009999', name: 'QA Owner', email: 'qa@example.com', address: '1 Main', city: 'Town', state: 'ST', zip: '12345', emergencyContactName: 'EC', emergencyContactPhone: '5550001234' };
    for (const [n, v] of Object.entries(vals)) { const el = document.querySelector('[name=' + n + ']'); if (el) el.value = v; }
    document.getElementById('nextStep').click();
    await new Promise(r => setTimeout(r, 1000));
})()`);
await load(`${BASE}/new-form?phone=5550009999&step=2`);
check('draft owns the URL phone', await evaluate(`JSON.parse(localStorage.getItem('pl_checkin_data') || '{}').data?.user?.info?.phone`), '5550009999');

await fillAndSubmit('Alpha', 'dog', 'Beagle', 'Brown');
await fillAndSubmit('Bravo', 'cat', 'Siamese', 'Cream');
check('two pets added', await pets(), ['Alpha', 'Bravo']);

// Scenario 1: "Same feeding for all" on step 3 selects every pill.
await goStep(3);
await evaluate(`(async () => { const cb = document.getElementById('sameFeedingForAll'); cb.checked = true; cb.dispatchEvent(new Event('change', {bubbles:true})); await new Promise(r => setTimeout(r, 400)); })()`);
check('step 3: all pills selected by same-feeding', await selectedPills(), ['Alpha', 'Bravo']);
await goStep(2);
check('step 2 entry: no stale selection', await selectedPills(), []);
check('step 2 entry: button says Add Pet', await buttonLabel(), 'Add Pet');
await fillAndSubmit('Charlie', 'dog', 'Poodle', 'White');
check('Add Pet after step 3 appends (did not overwrite Alpha)', await pets(), ['Alpha', 'Bravo', 'Charlie']);
await goStep(3);
check('back on step 3: same-feeding selection restored', await selectedPills(), ['Alpha', 'Bravo', 'Charlie']);
await evaluate(`(async () => { const cb = document.getElementById('sameFeedingForAll'); cb.checked = false; cb.dispatchEvent(new Event('change', {bubbles:true})); await new Promise(r => setTimeout(r, 300)); })()`);

// Scenario 2: a pill clicked on step 3 (feeding target) must not put step 2 in edit mode.
await clickPill('Alpha');
await goStep(2);
check('step 2 after picking a feeding target: no selection', await selectedPills(), []);
await fillAndSubmit('Delta', 'cat', 'Persian', 'Grey');
check('Add Pet appends Delta', await pets(), ['Alpha', 'Bravo', 'Charlie', 'Delta']);

// Scenario 3: edit a pet, then a delete rebuilds the pills mid-edit.
await clickPill('Charlie');
check('editing Charlie: button says Save Pet', await buttonLabel(), 'Save Pet');
check('editing Charlie: form loaded', await formName(), 'Charlie');
await evaluate(`(async () => { document.dispatchEvent(new CustomEvent('pet:delete-request', { detail: { index: 0, name: 'Alpha' } })); document.getElementById('confirmDeleteBtn').click(); await new Promise(r => setTimeout(r, 700)); })()`);
check('after deleting Alpha: Charlie still selected', await selectedPills(), ['Charlie']);
await evaluate(`(async () => { const el = document.querySelector('#petInfoForm [name=petName]'); el.value = 'Charlie2'; })()`);
await evaluate(`(async () => { document.getElementById('petInfoForm').dispatchEvent(new Event('submit', { cancelable: true, bubbles: true })); await new Promise(r => setTimeout(r, 600)); })()`);
check('Save Pet updated Charlie in place (no duplicate)', await pets(), ['Bravo', 'Charlie2', 'Delta']);
check('after save: back to Add Pet', await buttonLabel(), 'Add Pet');

// Scenario 4: reload on step 2 opens an empty form, not pet 0's data.
await load(`${BASE}/new-form?phone=5550009999&step=2`);
check('reload on step 2: empty form', await formName(), '');
check('reload on step 2: button says Add Pet', await buttonLabel(), 'Add Pet');
check('reload keeps pets', await pets(), ['Bravo', 'Charlie2', 'Delta']);

console.log('\nConsole errors (' + consoleErrors.length + '):');
consoleErrors.forEach((e) => console.log('  ' + e));
await evaluate('localStorage.clear()');
close();
process.exit(failed() || consoleErrors.length ? 1 : 0);
