(() => {
  'use strict';
  const dialog = document.querySelector('#topic-search');
  const query = document.querySelector('#topic-query');
  const results = [...document.querySelectorAll('[data-search-result]')];
  let selected = 0;
  const visible = () => results.filter(item => !item.hidden);
  const select = () => {
    const items = visible();
    selected = Math.max(0, Math.min(selected, items.length - 1));
    results.forEach(item => item.classList.remove('is-selected'));
    items[selected]?.classList.add('is-selected');
  };
  const filter = () => {
    const words = query.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
    results.forEach(item => {
      const text = (item.dataset.keywords + ' ' + item.textContent).toLowerCase();
      item.hidden = !words.every(word => text.includes(word));
    });
    selected = 0;
    const empty = dialog.querySelector('.command-empty');
    empty.hidden = visible().length > 0;
    select();
  };
  const open = () => {
    if (!dialog || dialog.open) return;
    query.value = '';
    filter();
    dialog.showModal();
    query.focus();
  };
  document.querySelectorAll('[data-search-open]').forEach(button => button.addEventListener('click', open));
  dialog?.querySelector('[data-search-close]')?.addEventListener('click', () => dialog.close());
  dialog?.addEventListener('click', event => {
    const rect = dialog.getBoundingClientRect();
    if (event.target === dialog && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom)) dialog.close();
  });
  query?.addEventListener('input', filter);
  query?.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
      event.preventDefault();
      dialog.close();
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      const count = visible().length;
      selected = count ? (selected + (event.key === 'ArrowDown' ? 1 : -1) + count) % count : 0;
      select();
      visible()[selected]?.scrollIntoView({block: 'nearest'});
    } else if (event.key === 'Enter' && visible()[selected]) {
      event.preventDefault();
      visible()[selected].click();
    }
  });
  document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
      event.preventDefault();
      dialog?.open ? dialog.close() : open();
    }
  });
  const bankSearch = document.querySelector('[data-bank-search]');
  const bankPicks = [...document.querySelectorAll('[data-bank-pick]')];
  bankPicks.forEach(button => button.addEventListener('click', () => {
    bankSearch.value = button.dataset.bankPick;
    if (!button.dataset.bankPick) document.querySelector('[data-bank-type]').value = '';
    bankSearch.dispatchEvent(new Event('input', {bubbles:true}));
  }));
  bankSearch?.addEventListener('input', () => bankPicks.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.bankPick === bankSearch.value))));
  const sectionLinks = [...document.querySelectorAll('.section-nav a[href^="#"]')];
  if (sectionLinks.length && 'IntersectionObserver' in window) {
    const observer = new IntersectionObserver(entries => {
      entries.filter(entry => entry.isIntersecting).forEach(entry => {
        sectionLinks.forEach(link => {
          const active = link.hash === '#' + entry.target.id;
          link.classList.toggle('is-active', active);
          active ? link.setAttribute('aria-current', 'location') : link.removeAttribute('aria-current');
        });
      });
    }, {rootMargin:'-20% 0px -60% 0px'});
    sectionLinks.forEach(link => { const target = document.getElementById(link.hash.slice(1)); if (target) observer.observe(target); });
  }
})();
