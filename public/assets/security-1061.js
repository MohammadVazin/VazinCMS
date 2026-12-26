(()=>{
  document.addEventListener('submit',event=>{
    const form=event.target.closest('form[data-confirm]');
    if(form&&!window.confirm(form.dataset.confirm||''))event.preventDefault();
  });
  document.addEventListener('change',event=>{
    const select=event.target.closest('select[data-locale-switch]');
    if(!select||!/^(fa|en|ru|ar)$/.test(select.value))return;
    // Catalog URLs are unprefixed. Keep the current product or course on language changes.
    if (/^\/(?:shop|courses)(?:\/|$)/.test(location.pathname)) {
      const current=new URL(location.href);
      current.searchParams.set('ui_lang',select.value);
      location.assign(current.href);
      return;
    }
    const parts=location.pathname.split('/');
    parts[1]=select.value;
    const next=parts.join('/')+location.search;
    location.assign(next.startsWith('/')?next:'/'+next);
  });
})();
