import { computed, watch, ref, shallowRef } from 'vue'
import cityLoaders from 'virtual:profile-cities'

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
  const cityNames = shallowRef([])
  const geographyLoading = ref(false)
  const country = computed(() => form[countryField])
  const cityOverride = computed(() => Object.hasOwn(cityOverrides, country.value) ? cityOverrides[country.value] : undefined)
  const citiesLoading = computed(() => !cityOverride.value && geographyLoading.value)

  watch([country, cityOverride], async ([name, override], previous, onCleanup) => {
    let active = true
    onCleanup(() => { active = false })
    cityNames.value = []
    geographyLoading.value = false
    if (!name || override || !Object.hasOwn(cityLoaders, name)) return
    geographyLoading.value = true
    try {
      const { default: group } = await cityLoaders[name]()
      if (active) cityNames.value = [...group[name]].sort((a, b) => a.localeCompare(b))
    } catch (error) {
      console.warn('Unable to load city options:', error)
    } finally {
      if (active) geographyLoading.value = false
    }
  }, { immediate: true })

  const cities = computed(() => {
    const names = cityOverride.value ?? cityNames.value
    // Preserve saved values while loading, and cities absent from the dataset.
    const selectedCity = form[cityField]
    return selectedCity && !names.includes(selectedCity) ? [selectedCity, ...names] : names
  })

  return { cities, citiesLoading }
}
