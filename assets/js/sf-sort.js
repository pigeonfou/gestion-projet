(() => {
  const control = document.querySelector('[data-sf-sort]');
  if (!control) return;
  const form = document.getElementById('cdcForm');
  const list = document.getElementById('sfBody') || document.getElementById('studyFunctions');
  const ranks = {Obligatoire:0, Facultative:1, Optionnel:2};
  function sort() {
    const cards = [...list.children];
    const value = (card, key) => form
      ? card.querySelector('[name="sf_' + key + '[]"]').value
      : card.dataset[key === 'domaine' ? 'domain' : 'level'];
    const sorted = [...cards];
    if (control.value) sorted.sort((a,b) => control.value === 'domain'
      ? value(a,'domaine').localeCompare(value(b,'domaine'),'fr',{sensitivity:'base'})
      : (ranks[value(a,'indicateur')] ?? 0) - (ranks[value(b,'indicateur')] ?? 0));
    sorted.forEach((card,i) => {card.style.order=i;});
  }
  control.addEventListener('change', sort);
  list.addEventListener('input', sort);
  list.addEventListener('change', sort);
  new MutationObserver(sort).observe(list,{childList:true});
})();
