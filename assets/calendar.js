// Adding, moving and removing rows while setting up a calendar. Without this file, the empty rows at the end are used.
(() => {
  let next = 1000; // new rows only need numbers that are not taken
  document.querySelectorAll('[data-rows]').forEach(table => {
    const body = table.tBodies[0];
    const isEmpty = row => [...row.querySelectorAll('[name$="[name]"], [name$="[days]"], [name$="[cycle]"]')].every(i => i.value === '');
    const blank = body.lastElementChild.cloneNode(true);
    [...body.rows].filter(isEmpty).forEach(r => r.remove());
    const what = table.dataset.rows === 'months' ? 'month' : 'moon';

    const button = (text, label, action) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'second';
      b.textContent = text;
      if (label) b.setAttribute('aria-label', label);
      b.addEventListener('click', action);
      return b;
    };
    const fresh = () => {
      const row = blank.cloneNode(true);
      next += 1;
      row.querySelectorAll('[name]').forEach(i => { i.name = i.name.replace(/\[\d+\]/, `[${next}]`); });
      equip(row);
      return row;
    };
    const equip = row => {
      row.querySelector('.row-tools').replaceChildren(
        button('↑', 'Move up', e => { row.previousElementSibling?.before(row); e.currentTarget.focus(); }),
        button('↓', 'Move down', e => { row.nextElementSibling?.after(row); e.currentTarget.focus(); }),
        button('Insert below', '', () => { const r = fresh(); row.after(r); r.querySelector('[name$="[name]"]').focus(); }),
        button('Remove', '', () => { const near = row.nextElementSibling ?? row.previousElementSibling; row.remove(); near?.querySelector('[name$="[name]"]').focus(); }),
      );
    };
    [...body.rows].forEach(equip);
    table.closest('.scroll').after(button(`Add a ${what}`, '', () => {
      const r = fresh();
      body.append(r);
      r.querySelector('[name$="[name]"]').focus();
    }));
  });
  // The order of the fields in the page is the order of the months, whatever their numbers are.
  const form = document.querySelector('.calendar-form');
  let dirty = false;
  form.addEventListener('input', () => { dirty = true; });
  form.addEventListener('click', e => { if (e.target.closest('[data-rows], .scroll + button')) dirty = true; });
  form.addEventListener('submit', () => { dirty = false; });
  window.addEventListener('beforeunload', e => { if (dirty) e.preventDefault(); });
})();
