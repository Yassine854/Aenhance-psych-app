import { getCountries, getCountryCallingCode, parsePhoneNumberFromString } from 'libphonenumber-js'
import { computed, ref } from 'vue'
import { getCountries as getAddressCountries, splitInternationalPhoneNumber } from '@/utils/countries'

const countriesWithCallingCodes = getCountries()
export const phoneCountries = countriesWithCallingCodes.filter(country => country !== 'IL')

const legacyCountryCodes = { TP: 'TL', XA: 'AU', XU: 'GG', XJ: 'JE', XM: 'IM', XG: 'GB' }

function defaultPhoneCountry(country) {
    const code = legacyCountryCodes[country] ?? country
    return phoneCountries.includes(code) ? code : ''
}

export function callingCode(country) {
    return country ? `+${getCountryCallingCode(country)}` : ''
}

export function usePhoneCountry(addressCountry) {
    const selectedCountry = ref('')

    return computed({
        get: () => selectedCountry.value || defaultPhoneCountry(addressCountry.value),
        set: country => { selectedCountry.value = country },
    })
}

const legacyDialCodes = new Map(getAddressCountries().map(country => [
    defaultPhoneCountry(country.isoCode), country.dialCode,
]))
const savedDialCodes = [...new Set([
    ...countriesWithCallingCodes.map(callingCode),
    ...getAddressCountries().map(country => country.dialCode),
])].filter(code => /^\+[1-9]\d*$/.test(code))

export function useProfilePhone(addressCountry) {
    const selectedCountry = ref('')
    const savedCode = ref('')
    const savedCountry = ref('')
    const nationalNumber = ref('')

    const phoneCountry = computed({
        get: () => selectedCountry.value || (savedCode.value ? savedCountry.value : defaultPhoneCountry(addressCountry.value)),
        set: country => { selectedCountry.value = country },
    })
    const dialCode = computed(() => selectedCountry.value
        ? callingCode(selectedCountry.value)
        : savedCode.value || callingCode(phoneCountry.value))

    function loadPhone(phone, countryCode, storedCountry) {
        const code = String(countryCode ?? '').trim().replace(/^\+?([1-9]\d*)$/, '+$1')
        const explicit = code && splitInternationalPhoneNumber(phone, [code])
        const parts = explicit?.dialCode ? explicit : splitInternationalPhoneNumber(phone, savedDialCodes)
        savedCode.value = parts.dialCode || code
        nationalNumber.value = parts.nationalNumber
        selectedCountry.value = ''

        const inferred = parsePhoneNumberFromString(`${savedCode.value}${parts.nationalNumber}`)?.country
        const matches = country => phoneCountries.includes(country)
            && (callingCode(country) === savedCode.value || legacyDialCodes.get(country) === savedCode.value)
        const candidates = phoneCountries.filter(matches)
        savedCountry.value = [storedCountry, inferred].find(matches)
            || (candidates.length === 1 ? candidates[0] : '')
    }

    return { phoneCountry, dialCode, nationalNumber, loadPhone }
}
