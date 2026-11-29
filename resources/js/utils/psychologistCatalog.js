export function catalogLabel(item, locale) {
  return item?.translations?.[locale] || item?.name || ''
}

export function catalogSelection(items, options, proposal) {
  const ids = (items || []).filter(item => item.catalog_key !== 'other').map(item => item.id)
  const other = options.find(item => item.catalog_key === 'other')
  if (proposal && other) ids.push(other.id)
  return ids
}

export function catalogOtherSelected(ids, options) {
  return ids.includes(options.find(item => item.catalog_key === 'other')?.id)
}
