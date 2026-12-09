// Browser checks for Plan 11 (wizard UX + data-processing consent).
//
// Run: see scripts/qa/cdp.mjs for starting Chrome, then
//   node scripts/qa/wizard-ux.mjs      → exit 0 when every check passes.
// Clears localStorage for the app origin at the start and the end.
import { BASE, connect, checker, sleep } from './cdp.mjs';

const PHONE = '5550007777';
const { evaluate, load, consoleErrors, close } = await connect();
const { check, failed } = checker();

const wizard = (step) => `${BASE}/new-form?phone=${PHONE}&step=${step}`;
const goStep = (n) => evaluate(`(async () => { document.querySelectorAll('#stepProgress .circle')[${n - 1}].click(); await new Promise(r => setTimeout(r, 700)); })()`);
const draft = () => evaluate(`(() => { const raw = localStorage.getItem('pl_checkin_data'); return raw ? JSON.parse(raw).data : null; })()`);
const visible = (id) => evaluate(`(() => { const el = document.getElementById('${id}'); return !!el && !el.classList.contains('hidden') && el.style.display !== 'none'; })()`);
const disabled = (id) => evaluate(`document.getElementById('${id}')?.disabled`);
const addPet = (name) => evaluate(`(async () => {
    const f = document.getElementById('petInfoForm');
    const set = (n, v) => { const el = f.querySelector('[name=' + n + ']'); el.value = v; el.dispatchEvent(new Event('change', {bubbles:true})); };
    set('petName', '${name}'); set('petColor', 'Brown'); set('petType', 'dog'); set('petBreed', 'Beagle'); set('petWeight', '10');
    f.querySelector('#petGenderMale').checked = true; f.querySelector('#petSpayedNo').checked = true;
    f.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
    await new Promise(r => setTimeout(r, 600));
})()`);

await load(wizard(1));
await evaluate('localStorage.clear()');
await load(wizard(1));

// B4: State is a select defaulting to Florida.
check('state is a select', await evaluate(`document.querySelector('#ownerInfoForm [name=state]').tagName`), 'SELECT');
check('state defaults to Florida', await evaluate(`document.querySelector('#ownerInfoForm [name=state]').value`), 'Florida');
check('state lists 50 states + DC', await evaluate(`document.querySelector('#ownerInfoForm [name=state]').options.length`), 51);

// Step-specific tabbar buttons
check('step 1: Add Pet hidden', await visible('addPetBtn'), false);
check('step 1: Submit hidden', await visible('finalSubmit'), false);

// B5: Next disabled on step 2 while there are no pets; Add Pet beside it.
await load(wizard(2));
check('step 2: Add Pet on the tabbar row', await evaluate(`document.getElementById('addPetBtn').parentElement.id`), 'stepNavigation');
check('step 2: Add Pet visible', await visible('addPetBtn'), true);
check('step 2, no pets: Next disabled', await disabled('nextStep'), true);
await addPet('Alpha');
check('step 2, one pet: Next enabled (reactive)', await disabled('nextStep'), false);
await addPet('Bravo');
check('two pets saved', (await draft())?.pets?.map((p) => p.info.petName), ['Alpha', 'Bravo']);

// B3: scrolling to the top after a step change.
await evaluate(`window.scrollTo(0, document.body.scrollHeight)`);
await goStep(3);
await sleep(800);
check('step change scrolls to top', await evaluate('Math.round(window.scrollY)'), 0);

// B7: three-column table.
check('step 3: Add Pet hidden', await visible('addPetBtn'), false);
check('step 3: three columns', await evaluate(`[...document.querySelectorAll('#feedingTable .container-day')].map(c => c.dataset.timeSlot)`), ['morning', 'afternoon', 'night']);

// B6: inline error, no alert().
await evaluate(`window.__alerts = []; window.alert = (m) => window.__alerts.push(m);`);
await evaluate(`(async () => {
    document.querySelector('.btn-add-feeding-med[data-period="morning"]').click();
    await new Promise(r => setTimeout(r, 300));
    document.querySelectorAll('#feedingPopupForm input[name="day_time[]"]').forEach(cb => { cb.checked = false; });
    document.querySelector('#feedingMedicationPopup button[type=submit]').click();
    await new Promise(r => setTimeout(r, 200));
})()`);
check('feeding: no alert()', await evaluate('window.__alerts.length'), 0);
check('feeding: inline error shown', await visible('feedingPopupError'), true);
check('feeding: error has role=alert', await evaluate(`document.getElementById('feedingPopupError').getAttribute('role')`), 'alert');
await evaluate(`(async () => { const cb = document.getElementById('day_time_morning'); cb.checked = true; cb.dispatchEvent(new Event('change', {bubbles:true})); await new Promise(r => setTimeout(r, 100)); })()`);
check('feeding: error cleared when a time is picked', await visible('feedingPopupError'), false);
await evaluate(`(async () => {
    const t = document.getElementById('type_food'); t.checked = true; t.dispatchEvent(new Event('change', {bubbles:true}));
    document.getElementById('feeding-med-input').value = '1 cup';
    document.getElementById('feedingApplyTo').value = '1';
    document.querySelector('#feedingMedicationPopup button[type=submit]').click();
    await new Promise(r => setTimeout(r, 500));
})()`);
check('feeding saved to Bravo', (await draft())?.pets?.[1]?.feeding?.map((f) => f.day_time), ['morning']);
check('morning column groups it under Bravo', await evaluate(`[...document.querySelectorAll('#morning-pets [data-pet-group]')].map(g => g.firstElementChild.textContent.trim())`), ['Bravo']);

// A2: grooming pet selector.
await goStep(5);
check('grooming: one checkbox per pet', await evaluate(`[...document.querySelectorAll('#groomingPetSelector label')].map(l => l.textContent.trim())`), ['Alpha', 'Bravo']);
check('grooming: all pets selected by default', (await draft())?.grooming?.pets, [0, 1]);
await evaluate(`(async () => { const cb = document.querySelectorAll('.grooming-pet-checkbox')[0]; cb.checked = false; cb.dispatchEvent(new Event('change', {bubbles:true})); await new Promise(r => setTimeout(r, 300)); })()`);
check('grooming: unticking Alpha leaves [1]', (await draft())?.grooming?.pets, [1]);
await evaluate(`(async () => { const cb = document.getElementById('groomingAcknowledged'); cb.checked = true; cb.dispatchEvent(new Event('change', {bubbles:true})); await new Promise(r => setTimeout(r, 300)); })()`);

// B8 + D13: submit on the Previous row, gated by T&C AND privacy.
await goStep(6);
check('step 6: Next hidden', await evaluate(`document.getElementById('nextStep').style.display`), 'none');
check('step 6: Submit visible on the tabbar row', [await visible('finalSubmit'), await evaluate(`document.getElementById('finalSubmit').parentElement.id`)], [true, 'stepNavigation']);
check('step 6: Submit disabled before consent', await disabled('finalSubmit'), true);
check('step 6 entry: T&C does not pop up by itself', await visible('termsConditionsPopup'), false);

// Consent gates: the first tick opens the document instead of ticking.
const readAndAccept = (contentId, boxId, continueId) => evaluate(`(async () => {
    const c = document.getElementById('${contentId}'); c.scrollTop = c.scrollHeight; c.dispatchEvent(new Event('scroll'));
    await new Promise(r => setTimeout(r, 100));
    const box = document.getElementById('${boxId}'); box.click();
    await new Promise(r => setTimeout(r, 300));
    document.getElementById('${continueId}').click();
    await new Promise(r => setTimeout(r, 300));
})()`);
const click = (id) => evaluate(`(async () => { document.getElementById('${id}').click(); await new Promise(r => setTimeout(r, 400)); })()`);

await click('finalTermsAccepted');
check('first T&C tick opens the T&C', await visible('termsConditionsPopup'), true);
check('first T&C tick is held back', [await evaluate(`document.getElementById('finalTermsAccepted').checked`), (await draft())?.termsAccepted], [false, false]);
await readAndAccept('termsContent', 'termsAccepted', 'continueButton');
check('after reading: T&C accepted and popup closed', [(await draft())?.termsAccepted, await evaluate(`document.getElementById('finalTermsAccepted').checked`), await visible('termsConditionsPopup')], [true, true, false]);
check('T&C only: Submit still disabled', await disabled('finalSubmit'), true);

await click('finalPrivacyAccepted');
check('first privacy tick opens the policy', await visible('privacyPolicyPopup'), true);
check('first privacy tick is held back', (await draft())?.privacyAccepted, false);
await readAndAccept('privacyContent', 'privacyPopupAccepted', 'privacyContinueButton');
check('privacyAccepted stored', (await draft())?.privacyAccepted, true);
check('T&C + privacy: Submit enabled', await disabled('finalSubmit'), false);

// Once read, the boxes toggle directly.
await click('finalPrivacyAccepted');
check('after reading: untick works directly', [(await draft())?.privacyAccepted, await visible('privacyPolicyPopup')], [false, false]);
await click('finalPrivacyAccepted');
check('after reading: re-tick works directly', [(await draft())?.privacyAccepted, await visible('privacyPolicyPopup')], [true, false]);

// A2 bundle: deleting a pet re-indexes grooming.pets ([1] → [0] after removing Alpha).
await goStep(2);
await evaluate(`(async () => { document.dispatchEvent(new CustomEvent('pet:delete-request', { detail: { index: 0, name: 'Alpha' } })); await new Promise(r => setTimeout(r, 200)); document.getElementById('confirmDeleteBtn').click(); await new Promise(r => setTimeout(r, 500)); })()`);
check('after deleting Alpha: grooming.pets re-indexed', (await draft())?.grooming?.pets, [0]);

console.log('\nConsole errors (' + consoleErrors.length + '):');
consoleErrors.forEach((e) => console.log('  ' + e));
await evaluate('localStorage.clear()');
close();
process.exit(failed() || consoleErrors.length ? 1 : 0);
