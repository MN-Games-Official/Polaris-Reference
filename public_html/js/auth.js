document.addEventListener('DOMContentLoaded', ()=>{
  // password toggle
  document.querySelectorAll('[data-toggle-pw]').forEach(btn=>{
    btn.addEventListener('click', ()=>{
      const id = btn.getAttribute('data-toggle-pw');
      const el = document.getElementById(id) || document.querySelector(`input[name="${id}"]`);
      if (!el) return;
      if (el.type === 'password'){ el.type = 'text'; btn.textContent = 'Hide'; }
      else { el.type = 'password'; btn.textContent = 'Show'; }
    });
  });

  // simple toast
  window.showToast = function(msg, timeout=3000){
    const t = document.createElement('div');
    t.className = 'auth-toast'; t.textContent = msg;
    Object.assign(t.style,{position:'fixed',right:'20px',bottom:'26px',padding:'10px 14px',background:'rgba(2,6,23,0.9)',color:'#E6F7FF',borderRadius:'10px',zIndex:9999,boxShadow:'0 8px 30px rgba(6,12,20,0.6)'});
    document.body.appendChild(t);
    setTimeout(()=>{ t.style.transition='opacity .2s'; t.style.opacity='0'; setTimeout(()=>t.remove(),220); }, timeout);
  }

  // fallback for attachPasswordMatch if not provided
  if (typeof attachPasswordMatch === 'undefined'){
    window.attachPasswordMatch = function(formSel, pwSel, confirmSel){
      const pw = document.querySelector(pwSel); const pc = document.querySelector(confirmSel);
      if (!pw || !pc) return;
      const btn = document.querySelector(`${formSel} button[type=submit]`);
      function validate(){ if (pw.value && pc.value && pw.value !== pc.value){ pc.setCustomValidity('Passwords do not match'); if (btn) btn.disabled = true; } else { pc.setCustomValidity(''); if (btn) btn.disabled = false; } }
      pw.addEventListener('input', validate); pc.addEventListener('input', validate);
    }
  }

  // subtle entrance for auth-card
  document.querySelectorAll('.auth-card').forEach(c=>{ c.style.transform='translateY(6px)'; c.style.opacity='0'; setTimeout(()=>{ c.style.transition='transform .5s cubic-bezier(.2,.9,.2,1),opacity .4s'; c.style.transform='translateY(0)'; c.style.opacity='1'; },80); });
});
