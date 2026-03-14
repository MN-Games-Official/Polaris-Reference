// Lightweight helpers for auth pages: toasts, password toggles, toastOnLoad
function showToast(text, timeout=3500){
  const t = document.createElement('div'); t.className='toast'; t.textContent = text;
  document.body.appendChild(t);
  setTimeout(()=>{ t.style.opacity='0'; t.style.transform='translateY(8px)'; }, timeout-250);
  setTimeout(()=>t.remove(), timeout);
}

document.addEventListener('click', (e)=>{
  if (e.target.matches('[data-toggle-pw]')){
    const id = e.target.getAttribute('data-toggle-pw');
    const el = document.getElementById(id);
    if (!el) return; el.type = el.type === 'password' ? 'text' : 'password'; e.target.textContent = el.type === 'password' ? 'Show' : 'Hide';
  }
});

// Small helper: attach form client-side validation for password match
function attachPasswordMatch(formSelector, aSel, bSel){
  const f = document.querySelector(formSelector); if(!f) return;
  f.addEventListener('submit', function(e){
    const a = f.querySelector(aSel); const b = f.querySelector(bSel);
    if (a && b && a.value !== b.value){ e.preventDefault(); showToast('Passwords do not match'); }
  });
}

// small animation trigger for entrance of elements with data-entrance
document.addEventListener('DOMContentLoaded', ()=>{
  document.body.classList.add('auth-bg');
  document.querySelectorAll('[data-entrance]').forEach((el, i)=>{
    el.style.opacity=0; el.style.transform='translateY(6px)';
    setTimeout(()=>{ el.style.transition='all .45s cubic-bezier(.2,.9,.2,1)'; el.style.opacity=1; el.style.transform='translateY(0)'; }, 80*i);
  });
});
