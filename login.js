(() => {
  const clean = s => s.replace(/[۰-۹٠-٩]/g, c => String(c.charCodeAt(0) & 15));
  const fa = n => n.toLocaleString('fa-IR');
  document.querySelectorAll('form.bbl').forEach(form => {
    const get = sel => form.querySelector(sel);
    const phone = get('[data-phone]'), pin = get('[data-pin]');
    const mobile = phone.querySelector('input'), otp = pin.querySelector('input');
    const resend = get('[data-resend]'), edit = get('[data-edit]');
    const submit = get('[type=submit]'), error = get('[role=alert]');
    const title = get('h2'), initial = title.textContent;
    const sendLabel = submit.textContent;
    let ticket = '', busy = false, expires = 0, retry = 0, timer;
    function tick() {
      const remaining = end => Math.max(0, Math.ceil((end - Date.now()) / 1000));
      const wait = remaining(retry), left = remaining(expires);
      resend.disabled = busy || wait > 0;
      resend.textContent = wait ? 'ارسال دوباره در ' + fa(wait) + ' ثانیه' : 'ارسال دوباره';
      get('[data-time]').textContent = left ? fa(left) + ' ثانیه اعتبار' : 'کد منقضی شد';
      submit.disabled = busy || (!!ticket && !left);
      if (!wait && !left) clearInterval(timer);
    }
    function stage() {
      const sent = !!ticket;
      phone.hidden = mobile.disabled = sent;
      pin.hidden = otp.disabled = !sent;
      title.textContent = sent ? 'تأیید شماره موبایل' : initial;
      get('.bbl-head b').textContent = sent ? '۲' : '۱';
      otp.value = error.textContent = '';
      (sent ? otp : mobile).focus();
    }
    function status(active) {
      busy = edit.disabled = mobile.readOnly = otp.readOnly = active;
      form.setAttribute('aria-busy', String(active));
      submit.textContent = busy ? 'لطفاً صبر کنید…' : ticket ? 'تأیید و ورود' : sendLabel;
      tick();
    }
    async function request(step) {
      if (busy) return;
      error.textContent = '';
      const number = clean(mobile.value).replace(/[\s()-]/g, '');
      if (!/^(?:\+98|0098|98|0)?9\d{9}$/.test(number)) {
        error.textContent = 'شماره موبایل را مانند ۰۹۱۲۳۴۵۶۷۸۹ وارد کنید.';
        return mobile.focus();
      }
      if (step === 'verify' && otp.value.length !== 6) {
        error.textContent = 'کد باید ۶ رقم باشد.';
        return otp.focus();
      }
      status(true);
      try {
        const response = await fetch(form.dataset.endpoint, {
          method:'POST', headers:{'X-Voroodak':'1'},
          body:new URLSearchParams({action:'bbl_auth', nonce:form.dataset.nonce, step,
            mobile:number, ticket, code:otp.value, next:new URLSearchParams(location.search).get('redirect_to') || ''})
        });
        const result = await response.json();
        if (!result.success) {
          error.textContent = result.data || 'صفحه را تازه کنید و دوباره تلاش کنید.';
          if (ticket) otp.select();
        } else if (step === 'send') {
          ticket = result.data.ticket;
          retry = Date.now() + result.data.delay * 1000;
          expires = Date.now() + result.data.ttl * 1000;
          get('bdi').textContent = '0' + number.slice(-10);
          stage();
          clearInterval(timer);
          timer = setInterval(tick, 500);
        } else {
          location.assign(result.data.url);
          return;
        }
      } catch {
        error.textContent = 'ارتباط با سایت برقرار نشد. دوباره تلاش کنید.';
      }
      status(false);
    }
    edit.onclick = () => { clearInterval(timer); ticket = ''; stage(); status(false); };
    resend.onclick = () => request('send');
    otp.oninput = () => { otp.value = clean(otp.value).replace(/\D/g,''); };
    form.onsubmit = e => { e.preventDefault(); request(ticket ? 'verify' : 'send'); };
  });
})();
