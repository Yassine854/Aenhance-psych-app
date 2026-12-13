import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import cityChunks from '../scripts/cityChunks.js'

test('city chunks preserve all city names and their country assignments', () => {
  const read = name => JSON.parse(readFileSync(new URL('../resources/json/' + name + '.json', import.meta.url)))
  const countries = new Map(read('country').map(country => [String(country.id), country.name]))
  const states = new Map(read('state').map(state => [String(state.id), countries.get(String(state.country_id))]))
  const expected = {}
  for (const city of read('city')) {
    const country = states.get(String(city.state_id))
    if (country) {
      expected[country] ??= []
      expected[country].push(city.name)
    }
  }
  const plugin = cityChunks()
  plugin.buildStart()
  const actual = {}
  for (let i = 0; i < 16; i++) {
    const module = plugin.load(plugin.resolveId('virtual:profile-cities-' + i))
    Object.assign(actual, JSON.parse(module.slice('export default '.length)))
  }
  assert.deepEqual(actual, expected)
  assert.ok(actual.Tunisia.includes('Tunis'))
})
