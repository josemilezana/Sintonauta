/* Shared pure matching logic, also exercised by the local checks. */
(function(root){
 const normalize = value => String(value).normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();
 const matches = (station, category, query) => {
  if(category !== 'Todas' && station.category !== category) return false;
  const text = normalize([station.name,station.short,station.aliases,station.region,station.tag,station.category].join(' '));
  return normalize(query).split(/\s+/).filter(Boolean).every(word => text.includes(word));
 };
 root.RadioFilters = {normalize,matches};
})(typeof window === 'undefined' ? globalThis : window);
