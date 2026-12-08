// Browser regression check for Plan 05 Bug 2 (draft storage stabilization).
//
// Covers: schema-versioned drafts, quarantine of an unusable draft into
// pl_checkin_data_backup, and the phone rule (a draft is only discarded when it
// belongs to ANOTHER client, and a fresh one is created in its place).
//
// Run: see scripts/qa/cdp.mjs for starting Chrome, then
//   node scripts/qa/draft-storage.mjs      → exit 0 when every check passes.
// Clears localStorage for the app origin at the start and the end.
import { BASE, connect, checker } from './cdp.mjs';

const PHONE = '5550008888';
// FORM_CONFIG.DRAFT_SCHEMA_VERSION (resources/js/cookies-and-form/config.js). Plan 11 bumped it to 2.
const SCHEMA = 2;
const { evaluate, load, consoleErrors, consoleWarnings, close } = await connect();
const { check, failed } = checker();

const wizard = (step = 2) => `${BASE}/new-form?phone=${PHONE}&step=${step}`;

const seedDraft = (data) => evaluate(`(() => {
    localStorage.clear();
    localStorage.setItem('pl_checkin_data', JSON.stringify({ v: 1, expiresAt: Date.now() + 864e5, data: ${JSON.stringify(data)} }));
})()`);
const draft = () => evaluate(`(() => { const raw = localStorage.getItem('pl_checkin_data'); return raw ? JSON.parse(raw).data : null; })()`);
const backup = () => evaluate(`(() => { const raw = localStorage.getItem('pl_checkin_data_backup'); return raw ? JSON.parse(raw).data : null; })()`);
const petNames = async () => ((await draft())?.pets || []).map((p) => p.info?.petName);
const addPet = (name) => evaluate(`(async () => {
    const f = document.getElementById('petInfoForm');
    const set = (n, v) => { f.querySelector('[name=' + n + ']').value = v; };
    set('petName', '${name}'); set('petColor', 'Brown'); set('petType', 'dog'); set('petBreed', 'Beagle'); set('petWeight', '10');
    f.querySelector('#petGenderMale').checked = true; f.querySelector('#petSpayedNo').checked = true;
    f.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
    await new Promise(r => setTimeout(r, 600));
})()`);
const owner = (phone) => ({ info: { phone, name: 'QA', email: 'qa@example.com' } });

// Get onto the app origin so localStorage can be seeded.
await load(wizard());

// 1. A draft whose `pets` is not an array used to throw inside the UI.
await seedDraft({ user: owner(PHONE), pets: { broken: true } });
await load(wizard());
check('corrupt draft quarantined with a reason', (await backup()) !== null && /pets is not an array/.test(await evaluate(`JSON.parse(localStorage.getItem('pl_checkin_data_backup')).data.reason`)), true);
check('corrupt draft: original kept in the backup', (await backup())?.data?.pets, { broken: true });
check('corrupt draft: a clean draft replaces it', { pets: (await draft())?.pets, schemaVersion: (await draft())?.schemaVersion }, { pets: [], schemaVersion: SCHEMA });
await addPet('AfterCorrupt');
check('corrupt draft: wizard still works', await petNames(), ['AfterCorrupt']);

// 2. A draft from before versioning keeps its data and gets stamped.
await seedDraft({ user: owner(PHONE), pets: [{ info: { petName: 'Legacy', petType: 'dog' }, health: {}, feeding: [], medication: [] }], inventory: [], grooming: {} });
await load(wizard());
check('legacy draft kept', await petNames(), ['Legacy']);
check('legacy draft stamped the current schemaVersion', (await draft())?.schemaVersion, SCHEMA);
check('legacy draft not quarantined', await backup(), null);

// 3. A draft from a NEWER build (e.g. after a rollback) is not half-loaded.
await seedDraft({ schemaVersion: 99, user: owner(PHONE), pets: [] });
await load(wizard());
check('newer-schema draft quarantined', /newer/.test((await backup())?.reason || ''), true);
check('newer-schema draft replaced', (await draft())?.schemaVersion, SCHEMA);

// 4. Fresh browser straight onto step 2: the draft has no phone yet and must survive.
await evaluate('localStorage.clear()');
await load(wizard());
await addPet('Solo');
check('fresh browser on step 2: Add Pet is saved', await petNames(), ['Solo']);

// 5. A draft that belongs to another client is replaced by a fresh, writable one.
await seedDraft({ schemaVersion: SCHEMA, user: owner('5551112222'), pets: [{ info: { petName: 'OtherClientsPet', petType: 'cat' }, health: {}, feeding: [], medication: [] }] });
await load(wizard());
check("another client's draft discarded", await petNames(), []);
check('a fresh draft exists afterwards', (await draft())?.schemaVersion, SCHEMA);
await addPet('Mine');
check('fresh draft is writable', await petNames(), ['Mine']);

// 6. Shared front-desk tablet: the next client must not see the previous one's details.
await seedDraft({ schemaVersion: SCHEMA, user: { info: { phone: '5551112222', name: 'Previous Client', email: 'previous@example.com' } }, pets: [] });
await load(wizard(1));
check('step 1 does not show the previous client', await evaluate(`({ name: document.querySelector('[name=name]').value, email: document.querySelector('[name=email]').value })`), { name: '', email: '' });
check('step 1 phone is not the previous client\'s', (await evaluate(`document.querySelector('[name=phone]').value`)) !== '5551112222', true);

const quarantineWarnings =consoleWarnings.filter((w) => w.includes('quarantined'));
check('one console warning per quarantine', quarantineWarnings.length, 2);

console.log('\nConsole errors (' + consoleErrors.length + '):');
consoleErrors.forEach((e) => console.log('  ' + e));
await evaluate('localStorage.clear()');
close();
process.exit(failed() || consoleErrors.length ? 1 : 0);
