import { readFileSync } from 'node:fs'

// Forms only need city names. Group countries into small lazy chunks instead
// of sending IDs and the complete city and state tables to each visitor.
export default function cityChunks() {
  const prefix = 'virtual:profile-cities'
  const modules = new Map()
  return {
    name: 'profile-cities',
    buildStart() {
      const read = name => {
        const file = new URL('../resources/json/' + name + '.json', import.meta.url)
        return JSON.parse(readFileSync(file, 'utf8'))
      }
      const countries = new Map(read('country').map(c => [String(c.id), c.name]))
      const states = new Map(read('state').map(s => [String(s.id), String(s.country_id)]))
      const groups = new Map()
      for (const city of read('city')) {
        const id = states.get(String(city.state_id))
        if (!countries.has(id)) continue
        const group = prefix + '-' + (Number(id) % 16)
        if (!groups.has(group)) groups.set(group, Object.create(null))
        const byCountry = groups.get(group)
        const country = countries.get(id)
        byCountry[country] ??= []
        byCountry[country].push(city.name)
      }
      const loaders = []
      for (const [group, data] of groups) {
        modules.set(group, 'export default ' + JSON.stringify(data))
        for (const country of Object.keys(data)) {
          loaders.push(JSON.stringify(country) + ': () => import(' + JSON.stringify(group) + ')')
        }
      }
      modules.set(prefix, 'export default {' + loaders.join(',') + '}')
    },
    resolveId(id) {
      if (modules.has(id)) return '\0' + id
    },
    load(id) {
      if (id.startsWith('\0' + prefix)) return modules.get(id.slice(1))
    },
  }
}
