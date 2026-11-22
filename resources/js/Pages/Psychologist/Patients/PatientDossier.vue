<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import axios from 'axios'
import { useI18n } from 'vue-i18n'
import DossierField from './DossierField.vue'
import { sections, clinicalText, normalizeAnswers, populateFollowups } from './dossierSchema'

const { t, locale } = useI18n()
const text = value => clinicalText(t, value)
const ui = (key, params) => t(`patientRecord.ui.${key}`, params || {})
const direction = computed(() => locale.value === 'ar' ? 'rtl' : 'ltr')
const statusLabel = value => ui(value === 'signed' ? 'signed' : 'savedStatus')
const errorMessages = ref([])
const errorText = computed(() => error.value ? ui(error.value) : errorMessages.value.join(' '))
function formatDate(value) {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return value
  return new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar-TN' : locale.value === 'fr' ? 'fr-TN' : 'en-GB', { dateStyle: 'medium', timeStyle: 'short' }).format(date)
}

const props = defineProps({ patient: Object, followupsOnly: Boolean, forAppointment: Boolean })
const emit = defineEmits(['close'])
const active = ref(props.followupsOnly ? 13 : 1), loading = ref(true), saving = ref(false), error = ref(''), notice = ref('')
const dossier = ref(null), metadata = ref({}), history = ref([]), content = ref({ sections: {}, followups: [] })
const saved = ref(''), sessionIndex = ref(0), search = ref(''), amendment = ref(''), showHistory = ref(false), historical = ref(null), closePrompt = ref(false)
const dialog = ref(null), closeButton = ref(null), body = ref(null)
const pendingDeletion = ref(null), deleting = ref(false)
const selectedRevision = ref(null)
const confirmingRestore = ref(false)
const numberedHistory = computed(() => [...history.value]
  .sort((first, second) => first.version - second.version)
  .map((revision, index) => ({ ...revision, displayVersion: index + 1 })))
const currentRevision = computed(() => numberedHistory.value.find(revision => dossier.value?.current_revision_id != null
  ? revision.id === dossier.value.current_revision_id
  : revision.version === dossier.value?.version))
const selectedVersionNumber = computed(() =>
  numberedHistory.value.find(revision => revision.id === selectedRevision.value)?.displayVersion
)
const historicalSections = computed(() => {
  if (!historical.value) return []
  const snapshot = historical.value.content
  return sections.map(part => {
    const answers = part.id === 13 ? snapshot.followups : [snapshot.sections[part.id]]
    const entries = answers.map((entry, index) => ({
      index,
      answers: entry,
      fields: part.fields.filter(field => {
        const value = entry?.[field.id]
        return (Array.isArray(value) ? value.length > 0 : value != null && value !== '') || entry?.[field.id + '_other']
      }),
    })).filter(entry => entry.fields.length)
    return { part, entries }
  }).filter(section => section.entries.length)
})
let previousFocus, previousOverflow
const endpoint = () => route('psychologist.patients.dossier', props.patient.id)
const recipientParams = () => ({ recipient_appointment_id: props.patient.recipient_appointment_id || undefined })
const patientName = computed(() => metadata.value.name || [props.patient.first_name, props.patient.last_name].filter(Boolean).join(' ') || props.patient.name)
const dirty = computed(() => JSON.stringify(content.value) !== saved.value)
watch(dirty, changed => {
  if (changed && ['savedNotice', 'signedNotice'].includes(notice.value)) notice.value = ''
})
const currentSection = computed(() => sections.find(s => s.id === active.value))
const currentData = computed(() => active.value === 13 ? content.value.followups[sessionIndex.value] : (content.value.sections[active.value] ||= {}))
const fields = computed(() => currentSection.value.fields.filter(field => {
  if (field.id === 'medication_details' && !(content.value.sections[4]?.medications || []).some(v => !['No current medication','Unknown'].includes(v))) return false
  if (!field.when) return true
  const [key, choice] = field.when
  return [].concat(currentData.value?.[key] || []).includes(choice)
}))
const navigation = computed(() => sections.filter(s => `${text(s.title)} ${s.fields.map(f => text(f.label)).join(' ')}`.toLocaleLowerCase(locale.value).includes(search.value.toLocaleLowerCase(locale.value))))
const documented = computed(() => sections.slice(0, 12).filter(s => Object.values(content.value.sections[s.id] || {}).some(v => v && (!Array.isArray(v) || v.length))).length)
const safetyConcern = computed(() => {
  const sessionConcern = ['Existing safety concerns reassessed','New / Increased safety concern identified'].includes(currentData.value?.safety)
  if (props.followupsOnly) return sessionConcern
  const risk = content.value.sections[8] || {}
  return ['Current passive thoughts of death','Current suicidal thoughts','Unable to determine'].includes(risk.suicidal_ideation)
    || ['Current aggressive thoughts','Current threats / Intent to harm','Unable to determine'].includes(risk.harm_others)
    || (risk.self_harm || []).some(v => !/^(No |Unknown$|Not assessed$)/.test(v))
    || (risk.vulnerability || []).some(v => !/^(No |Not assessed$|Not disclosed$)/.test(v))
    || sessionConcern
})
const goals = computed(() => content.value.sections[12]?.goals || [])
function apply(payload) {
  dossier.value = payload.dossier; metadata.value = payload.metadata; history.value = payload.history
  setEditorContent(payload.dossier?.content || { sections: {}, followups: [] })
  saved.value = JSON.stringify(content.value)
}
function setEditorContent(snapshot) {
  const editor = JSON.parse(JSON.stringify(snapshot))
  // PHP serializes an empty answer map as []. Named answers need a JavaScript object to survive JSON serialization.
  editor.sections = { ...editor.sections }
  for (let part = 1; part <= 12; part++) editor.sections[part] = { ...editor.sections[part] }
  editor.followups = populateFollowups(editor.followups, metadata.value.completed_sessions ?? [], metadata.value.psychologist)
  content.value = editor
  sessionIndex.value = Math.min(sessionIndex.value, Math.max(0, content.value.followups.length - 1))
}
async function load() {
  loading.value = true; error.value = ''; errorMessages.value = []
  try {
    apply((await axios.get(endpoint(), { params: recipientParams() })).data)
    if (props.followupsOnly) {
      sessionIndex.value = Math.max(0, content.value.followups.length - 1)
      if (props.forAppointment && metadata.value.appointment_session) {
        const index = content.value.followups.findIndex(entry => entry.appointment_session_id === metadata.value.appointment_session.id)
        if (index >= 0) sessionIndex.value = index
      }
    }
  }
  catch { error.value = 'loadError' }
  finally { loading.value = false }
}
function clearRevision() { selectedRevision.value = null; historical.value = null; confirmingRestore.value = false }
function changePart(id) { active.value = id; clearRevision(); showHistory.value = false; nextTick(() => body.value?.scrollTo(0, 0)) }
function selectSession(index) {
  sessionIndex.value = index
  body.value?.scrollTo(0, 0)
}
async function save(status = 'saved', { revisionId = null, newVersion = false } = {}) {
  if (deleting.value || saving.value) return
  saving.value = true; error.value = ''; errorMessages.value = []; notice.value = ''
  try {
    const params = { ...recipientParams(), version: dossier.value?.version || 0, amendment_reason: amendment.value || null, locale: locale.value }
    const submittedContent = content.value
    const response = revisionId === null
      ? await axios.put(endpoint(), { ...params, content: submittedContent, status, update_current: !newVersion })
      : await axios.put(route('psychologist.patients.dossier.revision.activate', [props.patient.id, revisionId]), params)
    const payload = response.data
    if (!payload?.dossier?.content || !Array.isArray(payload.history) || (
      revisionId === null
        ? JSON.stringify(normalizeAnswers(payload.dossier.content)) !== JSON.stringify(normalizeAnswers(submittedContent))
        : payload.dossier.current_revision_id !== revisionId
    )) {
      error.value = 'saveMismatch'
      return
    }
    apply(payload); clearRevision(); amendment.value = ''; notice.value = status === 'signed' ? 'signedNotice' : 'savedNotice'
    if (revisionId !== null) { closePrompt.value = false; changePart(1) }
    else if (closePrompt.value) emit('close')
  } catch (e) {
    const errors = e.response?.data?.errors || {}
    errorMessages.value = Object.values(errors).flat()
    error.value = e.response?.status === 409 ? 'conflictError' : errorMessages.value.length ? '' : 'saveError'
  } finally { saving.value = false }
}
async function viewRevision(revision) {
  clearRevision()
  selectedRevision.value = revision.id
  error.value = ''; errorMessages.value = []
  try {
    const result = (await axios.get(route('psychologist.patients.dossier.revision', [props.patient.id, revision.id]), { params: recipientParams() })).data
    if (selectedRevision.value === revision.id && history.value.some(item => item.id === revision.id)) historical.value = result
  }
  catch { if (selectedRevision.value === revision.id) error.value = 'revisionError' }
}
function restoreRevision() {
  if (confirmingRestore.value && historical.value) save('saved', { revisionId: selectedRevision.value })
}
async function deleteRevision(revision) {
  if (saving.value || deleting.value) return
  deleting.value = true; error.value = ''; errorMessages.value = []; notice.value = ''
  try {
    const result = await axios.delete(route('psychologist.patients.dossier.revision.delete', [props.patient.id, revision.id]), { data: { ...recipientParams(), locale: locale.value } })
    history.value = result.data.history
    if (selectedRevision.value === revision.id) clearRevision()
    pendingDeletion.value = null; notice.value = 'revisionDeleted'
  } catch (e) {
    errorMessages.value = Object.values(e.response?.data?.errors || {}).flat()
    error.value = errorMessages.value.length ? '' : 'deleteRevisionError'
  } finally { deleting.value = false }
}
function close() { if (saving.value || deleting.value) return; if (confirmingRestore.value) { confirmingRestore.value = false; return }; if (pendingDeletion.value) { pendingDeletion.value = null; return }; if (dirty.value) closePrompt.value = true; else emit('close') }
function beforeUnload(event) { if (dirty.value) { event.preventDefault(); event.returnValue = '' } }
function keydown(event) {
  if (event.key === 'Escape') { event.preventDefault(); close() }
  if (event.key === 'Tab') {
    const items = [...dialog.value.querySelectorAll('button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex="0"]')].filter(e => e.getClientRects().length)
    const first = items[0], last = items.at(-1)
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus() }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus() }
  }
}
onMounted(() => {
  previousFocus = document.activeElement; previousOverflow = document.body.style.overflow; document.body.style.overflow = 'hidden'
  window.addEventListener('beforeunload', beforeUnload); document.addEventListener('keydown', keydown)
  closeButton.value?.focus(); load()
})
onUnmounted(() => { document.body.style.overflow = previousOverflow; window.removeEventListener('beforeunload', beforeUnload); document.removeEventListener('keydown', keydown); previousFocus?.focus() })
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-0 backdrop-blur-sm sm:p-4" :aria-busy="saving" @click.self="close">
      <section ref="dialog" role="dialog" aria-modal="true" aria-labelledby="dossier-title" :dir="direction" :lang="locale" class="patient-clinical-record flex h-[100dvh] w-full max-w-[1440px] flex-col overflow-hidden bg-white shadow-2xl sm:h-[94dvh] sm:rounded-2xl">
        <header class="flex shrink-0 items-center justify-between gap-3 border-b px-5 py-4 sm:px-7" :class="followupsOnly && 'bg-[#e7f2f5]'">
          <div><p class="text-xs font-semibold uppercase tracking-widest text-[#5997ac]">AEnhance · {{ ui('workspace') }}</p><h2 id="dossier-title" class="mt-1 text-xl font-semibold text-slate-900">{{ followupsOnly ? text(currentSection.title) : ui('title') }} <span class="font-normal text-slate-500">/ {{ patientName }}</span></h2><p v-if="metadata.age != null" data-testid="record-age" class="mt-1 text-xs text-slate-500">{{ ui('age', { age: metadata.age }) }}</p></div>
          <button ref="closeButton" type="button" class="rounded-lg p-3 text-slate-500 hover:bg-slate-100" :aria-label="ui('close')" @click="close">✕</button>
        </header>
        <div v-if="loading" class="flex flex-1 items-center justify-center text-slate-500" role="status">{{ ui('loading') }}</div>
        <template v-else>
          <div v-if="errorText" role="alert" class="shrink-0 border-b border-rose-200 bg-rose-50 px-6 py-3 text-sm text-rose-800">
            {{ errorText }}
            <button v-if="!saved" type="button" class="underline" @click="load">{{ ui('retry') }}</button>
          </div>
          <div v-if="notice" role="status" class="shrink-0 bg-emerald-50 px-6 py-2 text-sm text-emerald-800">{{ ui(notice) }}</div>
          <div class="flex min-h-0 flex-1 flex-col md:flex-row">
            <aside v-if="followupsOnly" class="shrink-0 border-b border-slate-200 bg-[#eff6f8] p-4 md:w-64 md:overflow-y-auto md:border-b-0 md:border-e">
              <nav v-if="content.followups.length" :aria-label="ui('selectSession')" class="flex gap-2 overflow-x-auto md:flex-col">
                <button v-for="(entry, index) in content.followups" :key="index" type="button"
                  :aria-current="sessionIndex === index ? 'true' : undefined"
                  class="min-w-36 shrink-0 rounded-xl border px-3 py-2.5 text-start hover:bg-white"
                  :class="sessionIndex === index ? 'border-[#5997ac] bg-white shadow-sm' : 'border-transparent'"
                  @click="selectSession(index)">
                  <span class="block text-sm font-semibold text-[#285363]">{{ ui('session', { number: index + 1 }) }}</span>
                  <span class="mt-0.5 block text-xs text-slate-600">{{ entry.session_date ? formatDate(entry.session_date) : ui('dateNotRecorded') }}</span>
                </button>
              </nav>
            </aside>
            <aside v-else class="shrink-0 border-b bg-slate-50 md:w-64 md:overflow-y-auto md:border-b-0 md:border-e">
              <div class="p-4"><div class="flex justify-between text-xs font-medium text-slate-500"><span>{{ ui('documented') }}</span><span>{{ documented }}/12</span></div><div class="mt-2 h-1 rounded bg-slate-200"><div class="h-1 rounded bg-[#5997ac]" :style="{width: `${documented / 12 * 100}%`}" /></div><input v-model="search" :aria-label="ui('findSection')" :placeholder="ui('findSection')" class="mt-4 hidden w-full rounded-lg border-slate-200 text-sm md:block" />
                <select :value="active" :aria-label="ui('section')" class="mt-3 w-full rounded-lg border-slate-200 text-sm md:hidden" @change="changePart(Number($event.target.value))"><option v-for="part in sections" :key="part.id" :value="part.id">{{ part.id }}. {{ text(part.title) }}</option></select>
              </div>
              <nav :aria-label="ui('sections')" class="hidden space-y-1 px-3 pb-4 md:block"><button v-for="part in navigation" :key="part.id" type="button" class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-start text-sm" :class="active === part.id && !showHistory ? 'bg-white font-semibold text-[#40778b] shadow-sm ring-1 ring-slate-200' : 'text-slate-600 hover:bg-slate-200/60'" :aria-current="active === part.id ? 'step' : undefined" @click="changePart(part.id)"><span class="text-xs tabular-nums opacity-60">{{ String(part.id).padStart(2, '0') }}</span>{{ text(part.title) }}</button></nav>
              <button class="mx-4 mb-4 text-sm font-medium text-[#40778b]" @click="showHistory = !showHistory; clearRevision()">{{ ui('history') }} ({{ history.length }})</button>
            </aside>
            <main ref="body" class="min-h-0 flex-1 overflow-y-auto bg-[#fafbfc] px-5 py-5 sm:px-8">
              <template v-if="showHistory">
                <h3 class="text-xl font-semibold text-slate-900">{{ ui('history') }}</h3><p class="mt-2 text-sm text-slate-500">{{ ui('historyHint') }}</p>
                <article v-for="revision in numberedHistory" :key="revision.id" class="mt-3 rounded-xl border bg-white p-4">
                  <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="text-sm"><p class="font-semibold">{{ ui('version', { version: revision.displayVersion }) }} · {{ statusLabel(revision.status) }}</p><p class="text-slate-500">{{ formatDate(revision.created_at) }} · {{ ui('author', { id: revision.author_id }) }}</p><p v-if="revision.amendment_reason" class="mt-1">{{ revision.amendment_reason }}</p></div>
                    <div class="flex items-center gap-4">
                      <button :disabled="deleting || saving" class="text-sm text-[#40778b] underline disabled:opacity-50" @click="viewRevision(revision)">{{ ui('view') }}</button>
                      <button v-if="historical && selectedRevision === revision.id && revision.id !== currentRevision?.id" :disabled="deleting || saving" class="rounded-lg bg-[#5997ac] px-3 py-2 text-sm font-semibold text-white disabled:opacity-50" @click="pendingDeletion = null; confirmingRestore = true">{{ ui('useRevision') }}</button>
                      <button v-if="revision.id !== currentRevision?.id" :disabled="deleting || saving" :aria-label="ui('deleteVersion', { version: revision.displayVersion })" class="rounded-lg px-3 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50 disabled:opacity-50" @click="confirmingRestore = false; pendingDeletion = revision.id">{{ ui('deleteRevision') }}</button>
                      <span v-else class="rounded-md bg-[#5997ac]/10 px-2 py-1 text-xs font-medium text-[#40778b]">{{ ui('currentVersion') }}</span>
                    </div>
                  </div>
                  <div v-if="confirmingRestore && selectedRevision === revision.id" class="mt-4 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm text-slate-800">
                    <p>{{ ui('restoreRevisionConfirm', { version: revision.displayVersion }) }}</p>
                    <p v-if="dirty" class="mt-1">{{ ui('replaceUnsavedRevision') }}</p>
                    <div class="mt-3 flex flex-wrap gap-3">
                      <button :disabled="saving" class="rounded-lg border bg-white px-3 py-2 font-medium disabled:opacity-50" @click="confirmingRestore = false">{{ ui('cancelDelete') }}</button>
                      <button :disabled="saving || deleting" class="rounded-lg bg-[#5997ac] px-3 py-2 font-semibold text-white disabled:opacity-50" @click="restoreRevision">{{ ui(saving ? 'saving' : 'confirmRestore') }}</button>
                    </div>
                  </div>
                  <div v-if="pendingDeletion === revision.id" role="alert" class="mt-4 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-900">
                    <p>{{ ui('deleteRevisionConfirm', { version: revision.displayVersion }) }}</p>
                    <div class="mt-3 flex flex-wrap gap-3"><button :disabled="deleting" class="rounded-lg border border-rose-200 bg-white px-3 py-2 font-medium disabled:opacity-50" @click="pendingDeletion = null">{{ ui('cancelDelete') }}</button><button :disabled="deleting || saving" class="rounded-lg bg-rose-700 px-3 py-2 font-semibold text-white disabled:opacity-50" @click="deleteRevision(revision)">{{ ui(deleting ? 'deletingRevision' : 'confirmDelete') }}</button></div>
                  </div>
                </article>
                <p v-if="!history.length" class="mt-6 text-sm text-slate-500">{{ ui('noRevisions') }}</p>
                <div v-if="historical" class="mt-5 rounded-xl border bg-white p-4">
                  <h4 class="mb-4 font-semibold">{{ ui('version', { version: selectedVersionNumber }) }} ? {{ ui('readOnly') }}</h4>
                  <section v-for="{ part, entries } in historicalSections" :key="part.id" class="my-5">
                    <h5 class="mb-3 font-semibold text-[#40778b]">{{ part.id }}. {{ text(part.title) }}</h5>
                    <div v-for="{ index, answers, fields: savedFields } in entries" :key="index" class="space-y-3">
                      <h6 v-if="part.id === 13" class="pt-2 font-medium">{{ ui('session', { number: index + 1 }) }}</h6>
                      <DossierField v-for="field in savedFields" :key="field.id" :field="field"
                        :model-value="answers[field.id]" :other-answer="answers[field.id + '_other']" review />
                    </div>
                  </section>
                </div>
              </template>
              <template v-else>
                <p v-if="!followupsOnly" class="text-xs font-semibold uppercase tracking-wider text-[#5997ac]">{{ ui('part', { number: active }) }}</p><h3 class="mt-1 text-2xl font-semibold text-slate-900">{{ followupsOnly && currentData ? ui('session', { number: sessionIndex + 1 }) : text(currentSection.title) }}</h3><p v-if="!followupsOnly || !currentData" class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">{{ active === 13 ? ui('followupHint') : text(currentSection.hint) }}</p>
                <div v-if="safetyConcern" role="status" class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">{{ ui('safetyConcern') }} <button v-if="!followupsOnly" class="font-semibold underline" @click="changePart(8)">{{ ui('openSafety') }}</button></div>
                <div v-if="active === 13" class="mt-5 space-y-3"><div v-if="!followupsOnly" class="flex flex-wrap items-center gap-3"><select v-if="content.followups.length" v-model="sessionIndex" :aria-label="ui('selectSession')" class="rounded-lg border-gray-300 text-sm"><option v-for="(entry, index) in content.followups" :key="index" :value="index">{{ ui('session', { number: index + 1 }) }} · {{ entry.session_date ? formatDate(entry.session_date) : ui('dateNotRecorded') }}</option></select></div><p v-if="!content.followups.length" class="rounded-xl border border-dashed p-8 text-center text-sm text-slate-500">{{ ui('noSessions') }}</p><div v-if="goals.length" class="rounded-lg bg-[#5997ac]/10 p-3 text-sm text-[#40778b]"><strong>{{ ui('activeGoals') }}</strong><p v-for="(goal, index) in goals" :key="index">{{ index + 1 }}. {{ goal.goal }} · {{ goal.status ? text(goal.status) : ui('statusUnknown') }}</p></div></div>
                <div v-if="currentData" class="mt-6" :class="followupsOnly ? 'grid gap-4 lg:grid-cols-2' : 'space-y-5'"><div v-for="field in fields" :key="`${active}-${sessionIndex}-${field.id}`" :class="followupsOnly && ['multi', 'textarea'].includes(field.type) ? 'lg:col-span-2' : undefined"><DossierField :field="field" :readonly="saving" :model-value="currentData[field.id]" @update:model-value="currentData[field.id] = $event" /><label v-if="[].concat(currentData[field.id] || []).includes('Other')" class="block text-sm text-slate-600">{{ ui('specifyOther', { field: text(field.label) }) }}<input v-model="currentData[field.id + '_other']" :disabled="saving" class="mt-1 w-full rounded-lg border-gray-300 text-sm" maxlength="2000" /></label></div></div>
                <div v-if="!followupsOnly" class="mt-8 flex justify-between border-t pt-5"><button :disabled="active === 1" class="rounded-lg border bg-white px-4 py-2 text-sm disabled:opacity-40" @click="changePart(active - 1)">{{ ui('previous') }}</button><button v-if="active < 13" class="rounded-lg border bg-white px-4 py-2 text-sm text-[#40778b]" @click="changePart(active + 1)">{{ ui('next') }} <span aria-hidden="true">{{ direction === 'rtl' ? '←' : '→' }}</span></button></div>
              </template>
            </main>
          </div>
          <footer class="shrink-0 border-t bg-white px-5 py-3 sm:px-7">
            <div v-if="dossier?.signed_at" class="mb-3"><label class="text-xs font-medium text-slate-600">{{ ui('amendmentReason') }}<input v-model="amendment" class="mt-1 w-full rounded-lg border-gray-300 text-sm" maxlength="2000" :placeholder="ui('amendmentPlaceholder')" /></label></div>
            <div v-if="closePrompt" role="alert" class="mb-3 flex flex-wrap items-center gap-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900"><span>{{ ui('unsavedPrompt') }}</span><button class="font-semibold underline" @click="closePrompt = false">{{ ui('keepEditing') }}</button><button :disabled="saving" class="underline" @click="emit('close')">{{ ui('discardClose') }}</button><button :disabled="saving" class="font-semibold underline" @click="save()">{{ ui('saveClose') }}</button></div>
            <div class="flex flex-wrap items-center justify-between gap-3"><div class="text-xs text-slate-500"><span class="font-semibold" :class="dirty ? 'text-amber-700' : 'text-emerald-700'">{{ ui(dirty ? 'unsaved' : dossier ? 'saved' : 'newRecord') }}</span> · {{ statusLabel(dossier?.status) }}<span v-if="currentRevision"> · {{ ui('version', { version: currentRevision.displayVersion }) }}</span><p v-if="!followupsOnly" class="mt-1">{{ ui('framework') }}</p></div><div class="flex flex-wrap gap-2">
              <button v-if="!followupsOnly && currentRevision && dossier.status === 'saved'" :disabled="saving || !dirty" class="rounded-lg border px-4 py-2.5 text-sm font-semibold text-slate-700 disabled:opacity-50" @click="save('saved', { newVersion: true })">{{ ui('saveNewVersion') }}</button>
              <button :disabled="saving || !saved || (followupsOnly && !dirty)" class="rounded-lg border px-4 py-2.5 text-sm font-semibold text-slate-700 disabled:opacity-50" @click="save()">{{ ui(saving ? 'saving' : 'save') }}</button><button v-if="!followupsOnly" :disabled="saving || !saved" class="rounded-lg bg-[#5997ac] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#477f92] disabled:opacity-50" @click="save('signed')">{{ ui('sign') }}</button></div></div>
          </footer>
        </template>
      </section>
    </div>
  </Teleport>
</template>

<style scoped>
.patient-clinical-record :deep(select) {
  color: #40778b;
  accent-color: #5997ac;
}

.patient-clinical-record :deep(select option) {
  color: #40778b;
  background-color: white;
}

.patient-clinical-record :deep(select option:checked) {
  color: white;
  background-color: #5997ac;
}

.patient-clinical-record :deep(input:focus),
.patient-clinical-record :deep(select:focus),
.patient-clinical-record :deep(textarea:focus) {
  border-color: #5997ac;
  --tw-ring-color: #5997ac;
}
</style>
