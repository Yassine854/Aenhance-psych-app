import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { sections, rowFields, toggleChoice, clinicalText, populateFollowups } from '../resources/js/Pages/Psychologist/Patients/dossierSchema.js'
import { parse, compileScript } from '@vue/compiler-sfc'
import { JSDOM } from 'jsdom'
const messages = Object.fromEntries(['en','fr','ar'].map(locale => [locale, JSON.parse(readFileSync(new URL(`../resources/js/i18n/${locale}.json`, import.meta.url), 'utf8'))]))

test('English, French and Arabic cover every clinical label and choice', () => {
  const texts = new Set()
  for (const section of sections) {
    texts.add(section.title); texts.add(section.hint)
    for (const field of section.fields) { texts.add(field.label); field.options.forEach(value => texts.add(value)) }
  }
  for (const fields of Object.values(rowFields)) for (const [, label, type] of fields) {
    texts.add(label); if (type?.includes('|')) type.split('|').forEach(value => texts.add(value))
  }
  assert.equal(texts.size, 564)
  for (const locale of ['en','fr','ar']) {
    assert.deepEqual(Object.keys(messages[locale].patientRecord.terms), Object.keys(messages.en.patientRecord.terms))
    assert.deepEqual(Object.keys(messages[locale].patientRecord.ui), Object.keys(messages.en.patientRecord.ui))
    const t = key => key.split('.').reduce((value, segment) => value?.[segment], messages[locale])
    for (const text of texts) {
      assert([...Object.values(messages.en.patientRecord.terms)].includes(text))
      const translated = clinicalText(t, text)
      assert.equal(typeof translated, 'string')
      assert(translated.length > 0)
      if (locale === 'ar') assert(/[\u0600-\u06ff]/.test(translated), `Missing Arabic: ${text}`)
    }
    for (const [key, value] of Object.entries(messages.en.patientRecord.ui)) {
      assert.deepEqual(messages[locale].patientRecord.ui[key].match(/\{\w+\}/g)?.sort(), value.match(/\{\w+\}/g)?.sort(), `Interpolation mismatch: ${locale}.${key}`)
    }
  }
})

test('all 13 clinical parts and repeated record types are represented', () => {
  assert.deepEqual(sections.map(s => s.id), Array.from({ length: 13 }, (_, i) => i + 1))
  for (const section of sections) {
    assert.equal(new Set(section.fields.map(f => f.id)).size, section.fields.length)
    for (const field of section.fields) {
      if (field.when) assert(section.fields.some(f => f.id === field.when[0] && f.options.includes(field.when[1])))
    }
  }
  for (const type of ['medications','substances','diagnoses','goals','measures']) assert(sections.some(s => s.fields.some(f => f.type === type)))
})
test('exclusive responses cannot coexist with positive responses', () => {
  assert.deepEqual(toggleChoice(['Alcohol'], 'No use reported'), ['No use reported'])
  assert.deepEqual(toggleChoice(['Unknown'], 'Alcohol'), ['Alcohol'])
  assert.deepEqual(toggleChoice(['Living alone'], 'Living with children'), ['Living with children'])
  assert.deepEqual(toggleChoice(['Alcohol'], 'Alcohol'), [])
  assert.deepEqual(toggleChoice(['Alcohol'], 'Cannabis'), ['Alcohol','Cannabis'])
})
test('dossier components compile with the actual Vue compiler', () => {
  for (const name of ['DossierField','PatientDossier','NotesBook','Index']) {
    const source = readFileSync(new URL(`../resources/js/Pages/Psychologist/Patients/${name}.vue`, import.meta.url), 'utf8')
    const parsed = parse(source)
    assert.equal(parsed.errors.length, 0)
    assert(compileScript(parsed.descriptor, { id: name, inlineTemplate: true }).content)
  }
})

test('automatic follow-ups reuse matching entries and preserve earlier notes', () => {
  const session = { id: 22, started_at: '2026-11-15 14:30:00', duration_minutes: 45 }
  const existing = [
    { session_date: '2026-11-15T14:30', session_notes: 'Existing appointment note' },
    { session_notes: 'Earlier manual note' },
    { author: 'Dr Test', session_number: 3, session_date: '' },
  ]
  const result = populateFollowups(existing, [session], 'Dr Test')
  assert.deepEqual(result, [{ ...existing[0], appointment_session_id: 22 }, existing[1]])
  assert.deepEqual(populateFollowups(result, [session], 'Dr Test'), result)
})

test('modal loads, edits, saves, populates sessions and protects unsaved changes', async () => {
  const dom = new JSDOM('<!doctype html><html><body><button id="opener">Open</button></body></html>', { url: 'http://localhost' })
  for (const key of ['window','document','Element','SVGElement','HTMLElement','Node']) globalThis[key] = dom.window[key]
  dom.window.HTMLElement.prototype.scrollTo = function () {}
  const { createApp, h, nextTick, ref } = await import('vue')
  const { createI18n } = await import('vue-i18n')
  const calls = []
  const snapshots = new Map()
  const activations = []
  const deletions = []
  let rejectDelete = false
  let returnStaleSave = false
  let stored = { dossier: null, metadata: { name: 'Sara Ben Salah', first_name: 'Sara', last_name: 'Ben Salah', age: 30, psychologist: 'Dr Test', completed_sessions: [{ id: 21, started_at: '2026-11-10 10:00:00', duration_minutes: 30 }] }, history: [] }
  function encodeContent(content) {
    const encoded = JSON.parse(JSON.stringify(content))
    for (const [part, answers] of Object.entries(encoded.sections)) {
      if (!Object.keys(answers).length) encoded.sections[part] = []
    }
    return encoded
  }
  globalThis.dossierTestApi = {
    async get(url, config) {
      assert.equal(config.params.recipient_appointment_id, 42, 'Load requests identify the actual consultation recipient')
      if (url.includes('dossier.revision/')) {
        const version = Number(url.split(',').at(-1))
        return { data: { version, content: structuredClone(snapshots.get(version)) } }
      }
      return { data: structuredClone(stored) }
    },
    async put(url, payload) {
      if (returnStaleSave) return { data: structuredClone(stored) }
      if (url.includes('dossier.revision.activate/')) {
        const id = Number(url.split(',').at(-1))
        activations.push({ id, ...payload })
        const snapshot = stored.history.find(revision => revision.id === id)
        stored.dossier = { ...stored.dossier, version: payload.version + 1, current_revision_id: id, content: structuredClone(snapshots.get(id)), status: snapshot.status }
        return { data: structuredClone(stored) }
      }
      calls.push(JSON.parse(JSON.stringify(payload)))
      if (payload.update_current && stored.dossier?.status === 'saved' && payload.status === 'saved') {
        const id = stored.dossier.current_revision_id ?? stored.dossier.version
        const content = encodeContent(payload.content)
        snapshots.set(id, content)
        stored.dossier = { ...stored.dossier, current_revision_id: id, content, version: payload.version + 1 }
        return { data: structuredClone(stored) }
      }
      stored = { ...stored, dossier: { clinical_id: 'clinical-test', content: encodeContent(payload.content), version: payload.version + 1, status: payload.status }, history: [{id: payload.version + 1, version: payload.version + 1, status: 'saved', author_id: 1, created_at: '2026-11-13'}, ...stored.history] }
      snapshots.set(stored.dossier.version, stored.dossier.content)
      return { data: structuredClone(stored) }
    },
    async delete(url, config) {
      assert.equal(config.data.recipient_appointment_id, 42)
      assert.equal(config.data.locale, 'en')
      if (rejectDelete) throw new Error('Connection failed')
      deletions.push(url)
      stored.history = stored.history.filter(item => item.id !== 1)
      return { data: { history: structuredClone(stored.history) } }
    },
  }
  const uri = code => `data:text/javascript;base64,${Buffer.from(code).toString('base64')}`
  const api = uri('export default globalThis.dossierTestApi')
  function component(name, fieldUri) {
    const source = readFileSync(new URL(`../resources/js/Pages/Psychologist/Patients/${name}.vue`, import.meta.url), 'utf8')
    return uri(compileScript(parse(source).descriptor, { id: name, inlineTemplate: true }).content
      .replace(/from (["'])vue\1/g, `from '${import.meta.resolve('vue')}'`)
      .replace("'vue-i18n'", `'${import.meta.resolve('vue-i18n')}'`)
      .replace("'./dossierSchema'", `'${new URL('../resources/js/Pages/Psychologist/Patients/dossierSchema.js', import.meta.url).href}'`)
      .replace("'axios'", `'${api}'`)
      .replace("'./DossierField.vue'", `'${fieldUri}'`))
  }
  const fieldUri = component('DossierField')
  const { default: Modal } = await import(component('PatientDossier', fieldUri))
  globalThis.route = (name, id) => `/${name}/${id}`
  const host = document.createElement('div'); document.body.append(host)
  document.getElementById('opener').focus()
  let closed = false
  const view = ref('record')
  const app = createApp({ render: () => h(Modal, {
    key: view.value,
    patient: { id: 2, name: 'Account nickname', first_name: 'Sara', last_name: 'Ben Salah', recipient_appointment_id: 42 },
    followupsOnly: view.value !== 'record',
    forAppointment: view.value === 'appointment',
    onClose: () => { closed = true },
  }) })
  const i18n = createI18n({ legacy: false, locale: 'en', fallbackLocale: 'en', messages })
  app.use(i18n)
  app.mount(host)
  const flush = async () => { await new Promise(resolve => setImmediate(resolve)); await nextTick() }
  const button = text => [...document.querySelectorAll('button')].find(e => e.textContent.trim() === text)
  const versionLabels = () => [...document.querySelectorAll('main article p.font-semibold')]
    .map(element => element.textContent.split('·')[0].trim())
  try {
    await flush()
    assert(document.querySelector('[role="dialog"]'))
    assert.equal(document.body.style.overflow, 'hidden')
    assert(!document.body.textContent.includes('Unsaved changes'))
    assert.equal(document.querySelector('[data-testid="record-age"]').textContent, '30 years')
    assert(document.querySelector('h2').textContent.includes('Sara Ben Salah'))
    assert(!document.querySelector('h2').textContent.includes('Account nickname'))
    assert(!document.querySelector('header').textContent.includes('Dr Test'))
    // Locale changes must translate all 13 sections without mutating saved values.
    const mode = document.querySelector('select[aria-label="Consultation mode"]')
    mode.value = 'Online'; mode.dispatchEvent(new window.Event('change', { bubbles: true })); await flush()
    for (const locale of ['fr','ar','en']) {
      i18n.global.locale.value = locale; await flush()
      assert.equal(document.querySelector('[role="dialog"]').getAttribute('dir'), locale === 'ar' ? 'rtl' : 'ltr')
      assert(document.querySelector('h2').textContent.includes(messages[locale].patientRecord.ui.title))
      assert(!document.body.textContent.includes('Draft'))
      assert(!document.body.textContent.includes('Brouillon'))
      assert(!document.body.textContent.includes('مسودة'))
      assert(button(messages[locale].patientRecord.ui.save))
      const translatedMode = clinicalText(i18n.global.t, 'Consultation mode')
      const localizedMode = document.querySelector(`select[aria-label="${translatedMode}"]`)
      assert.equal(localizedMode.value, 'Online')
      assert.equal(localizedMode.selectedOptions[0].textContent, clinicalText(i18n.global.t, 'Online'))
      for (const [index, section] of sections.entries()) {
        document.querySelectorAll('nav button')[index].click(); await flush()
        assert.equal(document.querySelector('main h3').textContent, clinicalText(i18n.global.t, section.title))
        assert(document.querySelector('main').textContent.includes(section.id === 13
          ? i18n.global.t('patientRecord.ui.followupHint')
          : clinicalText(i18n.global.t, section.hint)))
      }
      document.querySelector('nav button').click(); await flush()
    }
    const nav = [...document.querySelectorAll('nav button')]
    nav[1].click(); await flush()
    const request = document.querySelector('textarea[aria-label="Patient’s request in their own words"]')
    request.value = 'Patient request'; request.dispatchEvent(new window.Event('input', { bubbles: true })); await flush()
    const reasonOption = label => [...document.querySelectorAll('fieldset label')]
      .find(option => option.textContent.trim() === label)?.querySelector('input[type="checkbox"]')
    reasonOption('Anxiety / Stress').click(); await flush()
    reasonOption('Family difficulties').click(); await flush()
    reasonOption('Other').click(); await flush()
    const otherReason = [...document.querySelectorAll('main label')]
      .find(label => label.textContent.includes('Specify') && label.querySelector('input[maxlength="2000"]'))
      .querySelector('input')
    otherReason.value = 'Additional consultation reason'
    otherReason.dispatchEvent(new window.Event('input', { bubbles: true })); await flush()
    assert(document.body.textContent.includes('Unsaved changes'))
    button('Save').click(); await flush()
    assert.equal(calls[0].content.sections[2].request, 'Patient request')
    assert.deepEqual(calls[0].content.sections[2].reasons, ['Anxiety / Stress', 'Family difficulties', 'Other'])
    assert(reasonOption('Anxiety / Stress').checked)
    assert.equal(calls[0].content.sections[1].mode, 'Online')
    assert.equal(calls[0].status, 'saved')
    assert.equal(calls[0].recipient_appointment_id, 42)
    assert(!document.querySelector('header').textContent.includes('clinical-test'))
    assert(document.body.textContent.includes('All changes saved'))
    assert.deepEqual(stored.dossier.content.sections[3], [], 'PHP returns empty answer maps as arrays')
    nav[2].click(); await flush()
    reasonOption('Previous psychotherapy').click(); await flush()
    nav[12].click(); await flush()
    assert(!button('+ Add follow-up session'))
    assert(!button('Remove session'))
    assert(document.querySelector('textarea[aria-label^="Session clinical narrative"]'))
    document.querySelector('button[aria-label="Close clinical record"]').click(); await flush()
    assert.equal(closed, false)
    assert(document.body.textContent.includes('You have unsaved changes.'))
    button('Keep editing').click(); await flush()
    button('Save as new version').click(); await flush()
    assert.equal(calls[1].content.followups.length, 1)
    assert.deepEqual(calls[1].content.sections[3].care, ['Previous psychotherapy'], 'Answers in previously empty sections survive JSON serialization')
    nav[2].click(); await flush()
    assert(reasonOption('Previous psychotherapy').checked)
    nav[12].click(); await flush()
    assert.equal(calls[1].version, 1)
    const note = document.querySelector('textarea[aria-label^="Session clinical narrative"]')
    note.value = 'Unsaved clinical narrative'; note.dispatchEvent(new window.Event('input', { bubbles: true })); await flush()
    button('Revision history (2)').click(); await flush()
    assert.deepEqual(versionLabels(), ['Version 1', 'Version 2'])
    assert(!document.querySelector('button[aria-label="Delete version 2"]'), 'Current version has no delete action')
    document.querySelector('button[aria-label="Delete version 1"]').click(); await flush()
    assert(document.body.textContent.includes('Permanently delete version 1?'))
    assert.equal(deletions.length, 0, 'Opening confirmation must not delete anything')
    button('Cancel').click(); await flush()
    assert.equal(deletions.length, 0)
    const oldRow = document.querySelector('button[aria-label="Delete version 1"]').closest('article')
    oldRow.querySelector('button').click(); await flush()
    assert(document.body.textContent.includes('Read only'))
    const savedReasons = [...document.querySelectorAll('main fieldset')]
      .find(fieldset => fieldset.querySelector('legend').textContent === 'Reasons for consultation')
    assert.deepEqual([...savedReasons.querySelectorAll('li')].map(item => item.textContent.trim()), ['Anxiety / Stress', 'Family difficulties', 'Other'])
    assert(savedReasons.textContent.includes('Additional consultation reason'))
    assert(!savedReasons.querySelector('input'))
    button('Use this version').click(); await flush()
    assert(document.querySelector('main').textContent.includes('Make version 1 the current clinical record?'))
    assert(document.querySelector('main').textContent.includes('This will replace your unsaved edits.'))
    button('Cancel').click(); await flush()
    assert(document.body.textContent.includes('Read only'), 'Canceling restoration keeps the preview open')
    assert.equal(calls.length, 2, 'Canceling restoration leaves the current record intact')
    document.querySelector('button[aria-label="Delete version 1"]').click(); await flush()
    rejectDelete = true
    button('Delete version').click(); await flush()
    assert(document.body.textContent.includes('Unable to delete this version. Please retry.'))
    assert.equal(document.querySelectorAll('main article').length, 2, 'A failed deletion leaves history intact')
    rejectDelete = false
    button('Delete version').click(); await flush()
    assert.equal(deletions.length, 1)
    assert.equal(document.querySelectorAll('main article').length, 1)
    assert.deepEqual(versionLabels(), ['Version 1'])
    assert(document.querySelector('footer').textContent.includes('Version 1'))
    assert(!document.body.textContent.includes('Read only'), 'The deleted snapshot must close')
    assert(document.body.textContent.includes('Version deleted.'))
    assert(document.body.textContent.includes('Unsaved changes'))
    nav[12].click(); await flush()
    assert.equal(document.querySelector('textarea[aria-label^="Session clinical narrative"]').value, 'Unsaved clinical narrative', 'Deleting history must not reset unsaved edits')
    button('Save as new version').click(); await flush()
    assert.equal(calls[2].version, 2)
    button('Revision history (2)').click(); await flush()
    assert.deepEqual(versionLabels(), ['Version 1', 'Version 2'])
    document.querySelector('button[aria-label="Delete version 1"]').closest('article').querySelector('button').click(); await flush()
    assert(document.querySelector('main h4').textContent.startsWith('Version 1'))
    button('Use this version').click(); await flush()
    assert.equal(calls.length, 3, 'Selecting a revision opens confirmation before saving')
    button('Save as current version').click(); await flush()
    assert.equal(calls.length, 3, 'Restoration leaves the number of saved revisions unchanged')
    assert.deepEqual(activations, [{ id: 2, version: 3, recipient_appointment_id: 42, locale: 'en', amendment_reason: null }])
    assert(document.querySelector('footer').textContent.includes('Version 1'))
    button('Revision history (2)').click(); await flush()
    const rows = [...document.querySelectorAll('main article')]
    assert(rows[0].textContent.includes('Current version'))
    assert(rows[1].querySelector('button[aria-label="Delete version 2"]'))
    assert(document.body.textContent.includes('All changes saved'))
    document.querySelector('button[aria-label="Close clinical record"]').click(); await flush()
    assert.equal(closed, true)

    stored.metadata.appointment_session = { id: 22, started_at: '2026-11-15 14:30:00', duration_minutes: 45 }
    stored.metadata.completed_sessions.push(stored.metadata.appointment_session)
    view.value = 'appointment'; await flush()
    assert(document.querySelector('h2').textContent.includes('Follow-up sessions'))
    assert.equal(document.querySelector('input[aria-label="Session date and time"]').value, '2026-11-15T14:30')
    assert.equal(document.querySelector('input[aria-label="Duration (minutes)"]').value, '45')
    assert(button('Save').disabled, 'Opening an appointment does not create a blank follow-up')
    const narrative = document.querySelector('textarea[aria-label^="Session clinical narrative"]')
    narrative.value = 'Shared appointment narrative'
    narrative.dispatchEvent(new window.Event('input', { bubbles: true })); await flush()
    button('Save').click(); await flush()
    assert.equal(calls.at(-1).content.followups.at(-1).appointment_session_id, 22)
    assert.equal(stored.dossier.current_revision_id, 2)
    assert.equal(stored.history.length, 2)

    view.value = 'patient'; await flush()
    assert.equal(document.querySelector('textarea[aria-label^="Session clinical narrative"]').value, 'Shared appointment narrative')
    view.value = 'appointment'; await flush()
    assert.equal(document.querySelector('textarea[aria-label^="Session clinical narrative"]').value, 'Shared appointment narrative')
    assert.equal(document.querySelectorAll('nav button').length, 2, 'Reopening a completed appointment selects its existing follow-up')
    view.value = 'record'; await flush()
    document.querySelectorAll('nav button')[12].click(); await flush()
    const selectSession = document.querySelector('main select')
    selectSession.value = '1'
    selectSession.dispatchEvent(new window.Event('change', { bubbles: true })); await flush()
    assert.equal(document.querySelector('textarea[aria-label^="Session clinical narrative"]').value, 'Shared appointment narrative')
    const requestField = document.querySelector('textarea[aria-label^="Session clinical narrative"]')
    requestField.value = 'Edited from the clinical record'
    requestField.dispatchEvent(new window.Event('input', { bubbles: true })); await flush()
    button('Save').click(); await flush()
    assert.equal(stored.dossier.current_revision_id, 2)
    assert.equal(snapshots.get(2).followups[1].session_notes, 'Edited from the clinical record')
    assert.equal(stored.history.length, 2)
    requestField.value = 'Keep this edit if the server returns stale data'
    requestField.dispatchEvent(new window.Event('input', { bubbles: true })); await flush()
    assert(!document.body.textContent.includes('Clinical record saved securely.'))
    returnStaleSave = true
    button('Save').click(); await flush()
    assert(document.querySelector('[role="alert"]').textContent.includes('The server did not confirm all your changes.'))
    assert.equal(requestField.value, 'Keep this edit if the server returns stale data')
    assert(document.body.textContent.includes('Unsaved changes'))
  } finally { app.unmount(); host.remove() }
  assert.equal(document.body.style.overflow, '')
  assert.equal(document.activeElement.id, 'opener')
})
