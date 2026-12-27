(() => {
  const root = document.querySelector('#vdk');
  if (!root) return;
  const get = selector => root.querySelector(selector);
  const form = get('#vd-options'), fields = form.elements;
  function show(tab) {
    fields.tab.value = tab;
    root.querySelectorAll('[data-view]').forEach(el => el.hidden = el.dataset.view !== tab);
    root.querySelectorAll('[data-open]').forEach(el => el.setAttribute('aria-pressed',String(el.dataset.open === tab)));
    get('.vd-save').hidden = tab === 'import';
  }
  show(root.dataset.tab);
  root.querySelectorAll('[data-open]').forEach(el => el.onclick = () => show(el.dataset.open));
  form.addEventListener('invalid',e => show(e.target.closest('[data-view]').dataset.view),true);
  const preview = get('.bbl');
  const sms = fields.sms_text, sample = get('.vd-sms output');
  root.querySelectorAll('[data-token]').forEach(btn => btn.onclick = () => {
    sms.setRangeText(btn.dataset.token, sms.selectionStart, sms.selectionEnd, 'end');
    sms.focus();
    changed();
  });
  function paintSms() {
    const mode = fields.namedItem('method').value;
    const direct = mode !== 'lookup';
    root.querySelectorAll('[data-method]').forEach(el => el.hidden = !el.dataset.method.split(' ').includes(mode));
    sms.setCustomValidity(direct && !sms.value.includes('{code}') ? 'کد ورود را به متن اضافه کنید.' : '');
    fields.sender.required = mode === 'custom';
    fields.sender.pattern = mode === 'custom' ? '[+]?[0-9۰-۹٠-٩]+' : '.*';
    fields.template.required = mode === 'lookup';
    const values = {code:'123456',site:sample.dataset.site,seconds:fields.ttl.value};
    sample.textContent = sms.value.replace(/\{(code|site|seconds)\}/g, (_, key) => values[key]);
  }
  let pin = false;
  function paint() {
    paintSms();
    preview.className = 'bbl bbl-' + fields.theme.value;
    preview.style.setProperty('--accent',fields.color.value);
    get('.bbl h2').textContent = pin ? 'تأیید شماره موبایل' : fields.title.value;
    get('[data-phone] p').textContent = fields.description.value;
    get('.bbl [type=submit]').textContent = pin ? 'تأیید و ورود' : fields.button.value;
    get('.bbl small').hidden = !fields.terms.value;
    get('.bbl small a').onclick = e => e.preventDefault();
    get('.bbl-head img').hidden = !fields.logo.value;
    if (fields.logo.value) get('.bbl-head img').src = fields.logo.value;
    get('.bbl-head svg').toggleAttribute('hidden',!!fields.logo.value);
    get('[data-phone]').hidden = pin;
    get('[data-pin]').hidden = !pin;
    get('.bbl-head b').textContent = pin ? '۲' : '۱';
    get('bdi').textContent = '0912 000 0000';
    get('[data-time]').textContent = fields.ttl.value + ' ثانیه اعتبار';
    get('[data-stage]').textContent = pin ? 'نمایش مرحله اول' : 'نمایش مرحله دوم';
  }
  function changed() {
    paint();
    get('[data-unsaved]').hidden = false;
    get('[name=check]').disabled = get('[name=test]').disabled = true;
    get('.vd-save span').textContent = 'تغییرات ذخیره نشده';
  }
  form.oninput = changed;
  get('[data-stage]').onclick = get('[data-edit]').onclick = () => {pin = !pin; paint();};
  preview.querySelectorAll('input').forEach(el => {el.required = false; el.disabled = false;});
  preview.onsubmit = e => {e.preventDefault(); pin = !pin; paint();};
  get('[data-logo]').onclick = () => {
    const picker = wp.media({title:'انتخاب نشان',library:{type:'image'},multiple:false});
    picker.on('select',() => {fields.logo.value = picker.state().get('selection').first().get('url'); changed();});
    picker.open();
  };
  get('[data-clear]').onclick = () => {fields.logo.value = ''; changed();};
  get('[data-copy]').onclick = async e => {
    const btn = e.currentTarget;
    try {await navigator.clipboard.writeText('[voroodak]'); btn.textContent = 'کپی شد';}
    catch {window.prompt('کد کوتاه را کپی کنید','[voroodak]');}
  };
  paint();
})();
