(() => {
  const root = document.documentElement;
  const theme = document.querySelector('[data-theme-toggle]');
  const mobile = document.querySelector('[data-menu-toggle]');
  const menu = mobile?.closest('header')?.querySelector('[data-site-menu]');
  const main = document.querySelector('main.travel-main');
  const dark = window.matchMedia('(prefers-color-scheme: dark)');

  // Use the same key as the pre-paint script in the bundled headers.
  let preference = root.dataset.theme;
  try {
    preference = localStorage.getItem('site-theme') || localStorage.getItem('vazin-theme') || preference;
  } catch {}
  const apply = () => {
    const automatic = preference !== 'light' && preference !== 'dark';
    const value = automatic ? (dark.matches ? 'dark' : 'light') : preference;
    root.dataset.theme = value;
    theme?.setAttribute('aria-pressed', String(value === 'dark'));
  };
  apply();
  dark.addEventListener('change', apply);
  theme?.addEventListener('click', () => {
    preference = root.dataset.theme === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem('site-theme', preference); } catch {}
    apply();
  });

  if (main && !document.querySelector('a[href="#site-content"]')) {
    main.id ||= 'site-content';
    main.tabIndex = -1;
    const skip = document.createElement('a');
    skip.className = 'vz-skip';
    skip.href = '#' + main.id;
    skip.textContent = ({fa:'رفتن به محتوای اصلی',ar:'تخطّ إلى المحتوى',ru:'Перейти к содержимому'})[root.lang] || 'Skip to content';
    document.body.prepend(skip);
  }

  if (mobile && !menu) mobile.hidden = true;
  if (mobile && menu) {
    menu.id ||= 'site-navigation';
    mobile.setAttribute('aria-controls', menu.id);
    const setOpen = open => {
      mobile.setAttribute('aria-expanded', String(open));
      menu.classList.toggle('open', open);
    };
    setOpen(false);
    mobile.addEventListener('click', () => {
      const opening = !menu.classList.contains('open');
      setOpen(opening);
      // A template builder may put navigation before its toggle in document order.
      if (opening && (mobile.compareDocumentPosition(menu) & Node.DOCUMENT_POSITION_PRECEDING)) {
        menu.querySelector('a')?.focus();
      }
    });
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape' && menu.classList.contains('open')) {
        setOpen(false);
        mobile.focus();
      }
    });
    document.addEventListener('click', event => {
      if (!mobile.contains(event.target) && (!menu.contains(event.target) || event.target.closest('a'))) setOpen(false);
    });
    document.addEventListener('focusin', event => {
      if (!mobile.contains(event.target) && !menu.contains(event.target)) setOpen(false);
    });
    window.matchMedia('(max-width: 820px)').addEventListener('change', () => setOpen(false));
    for (const link of menu.querySelectorAll('a[href]')) {
      if (link.origin === location.origin && link.pathname === location.pathname && !link.hash) {
        link.setAttribute('aria-current', 'page');
      }
    }
  }
  root.classList.add('vz-interactive');
})();
