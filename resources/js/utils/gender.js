const translationKeys = new Map([
  ['MALE', 'profile.genderOptions.male'],
  ['FEMALE', 'profile.genderOptions.female'],
  ['OTHER', 'profile.genderOptions.nonSpecific'],
])

export function genderLabel(value, translate, fallback = '—') {
  const gender = value?.trim()
  const key = translationKeys.get(gender?.toUpperCase())

  return key ? translate(key) : gender || fallback
}

export function genderOptionValue(value, lowercase = false) {
  const gender = value ?? ''
  const code = gender.trim().toUpperCase()

  if (!translationKeys.has(code)) return gender

  return lowercase ? code.toLowerCase() : code
}
