(function(){
  // Form validation & submission with WhatsApp prefill fallback
  function isValidMobile(val){
    return /^[6-9][0-9]{9}$/.test(val) && !/^(\d)\1{9}$/.test(val);
  }

  function validateForm(form){
    let firstInvalid = null;
    form.querySelectorAll('.form-group').forEach(g => g.classList.remove('error'));
    form.querySelectorAll('input,select').forEach(el => {
      const valid = el.name === 'mobile' ? isValidMobile(el.value.trim()) : el.checkValidity();
      if(!valid){
        el.closest('.form-group').classList.add('error');
        if(!firstInvalid) firstInvalid = el;
      }
    });
    if(firstInvalid){ firstInvalid.focus(); return false; }
    return true;
  }

  function showSendError(form, message){
    clearSendError(form);
    const el = document.createElement('p');
    el.className = 'form-send-error';
    el.setAttribute('role', 'alert');
    el.textContent = message;
    const submit = form.querySelector('button[type="submit"]');
    if(submit) submit.insertAdjacentElement('beforebegin', el);
    else form.appendChild(el);
  }

  function clearSendError(form){
    const el = form.querySelector('.form-send-error');
    if(el) el.remove();
  }

  function handleForm(formId, successId){
    const form = document.getElementById(formId);
    if(!form) return;
    const mobileInput = form.querySelector('input[name="mobile"]');
    if(mobileInput){
      mobileInput.addEventListener('input', () => {
        const cleaned = mobileInput.value.replace(/\D/g, '').slice(0, 10);
        if(mobileInput.value !== cleaned) mobileInput.value = cleaned;
      });
    }
    form.addEventListener('submit', async function(e){
      e.preventDefault();
      if(!validateForm(form)) return;

      const data = {};
      new FormData(form).forEach((v, k) => { data[k] = String(v).trim(); });

      const submitBtn = form.querySelector('button[type="submit"]');
      const originalBtn = submitBtn ? submitBtn.innerHTML : '';
      let failureMessage = '';
      clearSendError(form);
      if(submitBtn){
        submitBtn.disabled = true;
        submitBtn.textContent = 'Sending…';
      }

      try {
        const response = await fetch(form.getAttribute('action') || 'send.php', {
          method: 'POST',
          body: new FormData(form),
          headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        let result = {};
        try { result = await response.json(); } catch(parseError) { result = {}; }
        if(!response.ok || result.ok !== true){
          failureMessage = result.error || '';
          throw new Error(failureMessage || 'Submission failed');
        }

        if(window.dataLayer){ window.dataLayer.push({event:'lead_submit', form:formId, ...data}); }
        form.style.display = 'none';
        const successEl = document.getElementById(successId);
        if(successEl){
          const waLink = successEl.querySelector('.wa-confirm-link');
          if(waLink){
            const msg = `Hi, I am ${data.name} (${data.businessType}, ${data.state}). Mobile: ${data.mobile}, Email: ${data.email}. Looking for NSIC registration assistance.`;
            waLink.href = `https://wa.me/919820253034?text=${encodeURIComponent(msg)}`;
          }
          successEl.classList.add('show');
        }
      } catch(err) {
        showSendError(form, failureMessage || 'Sorry, we could not send your request. Please try again or WhatsApp us.');
      } finally {
        if(submitBtn){
          submitBtn.disabled = false;
          submitBtn.innerHTML = originalBtn;
        }
      }
    });
    form.querySelectorAll('input,select').forEach(el => {
      el.addEventListener('input', () => {
        const group = el.closest('.form-group');
        if(group) group.classList.remove('error');
        clearSendError(form);
      });
      el.addEventListener('change', () => {
        const group = el.closest('.form-group');
        if(group) group.classList.remove('error');
        clearSendError(form);
      });
    });
  }

  handleForm('heroForm', 'heroSuccess');
  handleForm('finalForm', 'finalSuccess');
  handleForm('modalForm', 'modalSuccess');

  // Consultation modal
  const modal = document.getElementById('consultModal');
  const modalClose = document.getElementById('modalClose');
  let lastTrigger = null;

  function openModal(trigger){
    lastTrigger = trigger || document.activeElement;
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    const firstInput = modal.querySelector('input');
    if(firstInput) setTimeout(() => firstInput.focus(), 50);
  }

  function closeModal(){
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
    if(lastTrigger && typeof lastTrigger.focus === 'function') lastTrigger.focus();
  }

  document.querySelectorAll('[data-open-modal]').forEach(btn => {
    btn.addEventListener('click', () => openModal(btn));
  });
  if(modalClose) modalClose.addEventListener('click', closeModal);
  if(modal) modal.addEventListener('click', (e) => { if(e.target === modal) closeModal(); });
  document.addEventListener('keydown', (e) => { if(e.key === 'Escape' && modal.classList.contains('open')) closeModal(); });

  // FAQ accordion
  document.querySelectorAll('.faq-q').forEach(btn => {
    btn.addEventListener('click', () => {
      const item = btn.parentElement;
      const isOpen = item.classList.contains('open');
      document.querySelectorAll('.faq-item').forEach(i => {
        i.classList.remove('open');
        const q = i.querySelector('.faq-q');
        if(q) q.setAttribute('aria-expanded', 'false');
      });
      if(!isOpen){
        item.classList.add('open');
        btn.setAttribute('aria-expanded', 'true');
      }
    });
  });

  // Mobile nav toggle
  const navToggle = document.getElementById('navToggle');
  const mobileNav = document.getElementById('mobileNav');
  if(navToggle && mobileNav){
    const closeNav = () => {
      mobileNav.classList.remove('open');
      navToggle.setAttribute('aria-expanded', 'false');
      navToggle.textContent = '☰';
    };
    navToggle.addEventListener('click', () => {
      const open = mobileNav.classList.toggle('open');
      navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      navToggle.textContent = open ? '✕' : '☰';
    });
    mobileNav.querySelectorAll('a,button').forEach(el => el.addEventListener('click', closeNav));
  }

  // Smooth scroll
  document.querySelectorAll('a[href^="#"]').forEach(a => {
    a.addEventListener('click', e => {
      const id = a.getAttribute('href');
      if(id.length > 1){
        const el = document.querySelector(id);
        if(el){
          e.preventDefault();
          const top = el.getBoundingClientRect().top + window.scrollY - 72;
          window.scrollTo({top, behavior:'smooth'});
        }
      }
    });
  });

  // Header scroll state
  const header = document.getElementById('siteHeader');
  const onScroll = () => { header.classList.toggle('scrolled', window.scrollY > 20); };
  window.addEventListener('scroll', onScroll, {passive:true});
  onScroll();

  // Reveal on scroll
  const io = new IntersectionObserver((entries) => {
    entries.forEach(en => {
      if(en.isIntersecting){ en.target.classList.add('in'); io.unobserve(en.target); }
    });
  }, {threshold:.1, rootMargin:'0px 0px -30px 0px'});
  document.querySelectorAll('.reveal').forEach(el => io.observe(el));
})();
