import { computed, onMounted, ref, shallowRef } from 'vue'

export const registrationCities = {
  Tunisia: [
    'Ariana', 'Béja', 'Ben Arous', 'Bizerte', 'Gabès', 'Gafsa', 'Jendouba', 'Kairouan',
    'Kasserine', 'Kébili', 'Le Kef', 'Mahdia', 'Manouba', 'Médenine', 'Monastir',
    'Nabeul', 'Sfax', 'Sidi Bouzid', 'Siliana', 'Sousse', 'Tataouine', 'Tozeur',
    'Tunis', 'Zaghouan',
  ],
}

// Keep the large geography dataset out of the form's initial render path.
export function useProfileCities(form, countryField = 'country', cityField = 'city', cityOverrides = {}) {
  const geography = shallowRef(null)
  const geographyLoading = ref(true)
  const country = computed(() => form[countryField])
  const cityOverride = computed(() => Object.hasOwn(cityOverrides, country.value) ? cityOverrides[country.value] : undefined)
  const citiesLoading = computed(() => !cityOverride.value && geographyLoading.value)

  onMounted(async () => {
    try {
      geography.value = await import('../utils/geoData')
    } catch (error) {
      console.warn('Unable to load city options:', error)
    } finally {
      geographyLoading.value = false
    }
  })

  const cities = computed(() => {
    const names = cityOverride.value ?? geography.value?.getCitiesByCountryName(country.value).map(city => city.name) ?? []
    // Preserve saved values while loading, and cities absent from the dataset.
    const selectedCity = form[cityField]
    return selectedCity && !names.includes(selectedCity) ? [selectedCity, ...names] : names
  })

  return { cities, citiesLoading }
}
