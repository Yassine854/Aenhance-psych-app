import schema from '../../../../dossier-schema.json' with { type: 'json' }
import english from '../../../i18n/en.json' with { type: 'json' }

export const sections = schema

// Translate labels only. Canonical response values remain stable in saved records.
const clinicalKeys = new Map(Object.entries(english.patientRecord.terms).map(([key, text]) => [text, key]))
export function clinicalText(t, text) {
  const key = clinicalKeys.get(text)
  return key ? t(`patientRecord.terms.${key}`) : text
}

export const rowFields = {
  medications: [['name','Medication'],['dose','Dose + frequency'],['effects','Adverse effects'],['prescriber','Prescriber role / reference']],
  substances: [['substance','Substance'],['pattern','Pattern','Past use only|Occasional use|Regular use|Daily / Almost daily use|Unknown'],['quantity','Quantity / frequency'],['last_use','Last use'],['withdrawal','Withdrawal / care needs']],
  diagnoses: [['priority','Priority','Primary|Secondary'],['diagnosis','Diagnosis'],['code','Verified code'],['status','Status','Provisional|Established|Historical|In remission'],['date','Established / reviewed','date']],
  goals: [['goal','Goal'],['baseline','Baseline'],['indicator','Measurable indicator'],['status','Status','Not started|In progress|Partially achieved|Achieved|Discontinued']],
  measures: [['instrument','Instrument'],['date','Date','date'],['score','Score'],['version','Tool version / language'],['interpretation','Interpretation / trend']],
}

export function isExclusive(value) {
  return /^(No |None|Unknown$|Not assessed$|Not disclosed$|Not explored$|Not identified$|Not yet determined$|Unable to assess reliably$|Not observable$|Uncertain$|Reason for consultation not yet clear$|Living alone$)/.test(value)
}

export function toggleChoice(current, choice) {
  const values = Array.isArray(current) ? current : []
  if (values.includes(choice)) return values.filter(value => value !== choice)
  return isExclusive(choice) ? [choice] : [...values.filter(value => !isExclusive(value)), choice]
}

// Compare answers after the request middleware has trimmed text and converted empty strings to null.
export function normalizeAnswers(value) {
  if (typeof value === 'string') {
    return value.replace(/^[\p{White_Space}\uFEFF\u200B]+|[\p{White_Space}\uFEFF\u200B]+$/gu, '') || null
  }
  if (value === null || typeof value !== 'object') return value

  const entries = Object.keys(value).sort()
    .map(key => [key, normalizeAnswers(value[key])])
    .filter(([, answer]) => answer != null)
  return entries.length ? Object.fromEntries(entries) : null
}

export function populateFollowups(followups, completedSessions, author) {
  const entries = followups.map(entry => ({ ...entry })).filter(entry =>
    Object.entries(entry).some(([key, value]) => !['author', 'session_number'].includes(key) && normalizeAnswers(value) != null)
  )
  const localTime = value => value?.replace(' ', 'T').slice(0, 16) ?? ''
  const linkedIds = new Set(entries.map(entry => entry.appointment_session_id))
  const missingSessions = completedSessions.filter(session => !linkedIds.has(session.id))
  for (const session of missingSessions) {
    const date = localTime(session.started_at)
    const matchingEntries = entries.filter(entry => entry.appointment_session_id == null && localTime(entry.session_date) === date)
    const existing = date && matchingEntries.length === 1
      && missingSessions.filter(candidate => localTime(candidate.started_at) === date).length === 1
      ? matchingEntries[0] : null
    if (existing) {
      existing.appointment_session_id = session.id
    } else {
      entries.push({
        appointment_session_id: session.id,
        session_date: date,
        duration: session.duration_minutes == null ? '' : String(session.duration_minutes),
        mode: 'Online',
        author,
        session_number: entries.length + 1,
      })
    }
  }
  return entries
}
