// script.js — Automated Facial Age Verification Wizard

const video = document.getElementById('video');
const canvas = document.getElementById('canvas');
const startBtn = document.getElementById('startBtn');
const restartBtn = document.getElementById('restartBtn');
const thumbCenter = document.getElementById('thumb_center');
const thumbLeft = document.getElementById('thumb_left');
const thumbRight = document.getElementById('thumb_right');
const countdownEl = document.getElementById('countdown');
const hintText = document.getElementById('hintText');
const ageRangeEl = document.getElementById('ageRange');
const confidenceFill = document.getElementById('confidenceFill');
const confidenceText = document.getElementById('confidenceText');

let stream = null;
let captures = { center: null, left: null, right: null };
let currentStep = 1;

function setStep(n) {
  currentStep = n;
  const steps = document.querySelectorAll('.step');
  steps.forEach((el, idx) => {
    el.classList.remove('active', 'completed');
    if (idx + 1 < n) el.classList.add('completed');
    if (idx + 1 === n) el.classList.add('active');
  });
  showStep(n);
}

function showStep(n) {
  const contents = document.querySelectorAll('.step-content');
  contents.forEach((el, idx) => {
    el.classList.toggle('hidden', idx + 1 !== n);
  });
}

async function startCamera() {
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    alert('Camera not supported. Please use a modern browser.');
    return false;
  }
  try {
    const constraints = { video: { facingMode: "user", width: { ideal: 1280 }, height: { ideal: 720 } } };
    stream = await navigator.mediaDevices.getUserMedia(constraints);
    video.srcObject = stream;
    return true;
  } catch (err) {
    console.error('Camera error:', err);
    alert('Unable to access camera. Please allow camera access and try again.');
    return false;
  }
}

function stopCamera() {
  if (stream) {
    stream.getTracks().forEach(track => track.stop());
    stream = null;
  }
  video.srcObject = null;
}

function captureToSlot(slot) {
  if (!stream) return null;
  const ctx = canvas.getContext('2d');
  const w = video.videoWidth || 640;
  const h = video.videoHeight || 480;
  canvas.width = w;
  canvas.height = h;
  ctx.drawImage(video, 0, 0, w, h);
  const dataUrl = canvas.toDataURL('image/png');
  captures[slot] = dataUrl;
  const imgEl = document.getElementById('thumb_' + slot);
  imgEl.src = dataUrl;
  imgEl.classList.add('captured');
  return dataUrl;
}

async function countdown(seconds, message) {
  hintText.textContent = message;
  for (let i = seconds; i > 0; i--) {
    countdownEl.textContent = i;
    await new Promise(resolve => setTimeout(resolve, 1000));
  }
  countdownEl.textContent = 'Capture!';
  await new Promise(resolve => setTimeout(resolve, 500));
}

async function runCaptureSequence() {
  // Center
  await countdown(3, 'Look straight at the camera');
  captureToSlot('center');

  // Left
  await countdown(3, 'Turn your head to the LEFT');
  captureToSlot('left');

  // Right
  await countdown(3, 'Turn your head to the RIGHT');
  captureToSlot('right');

  hintText.textContent = 'Captures complete! Processing...';
  setStep(3);
  await estimateAgeBatch();
}

async function pollJob(jobId) {
  const start = Date.now();
  while (true) {
    try {
      const resp = await fetch(`estimate.php?job_id=${encodeURIComponent(jobId)}`);
      if (resp.ok) {
        const data = await resp.json();
        if (data.status === 'completed' || data.status === 'error') {
          return data;
        }
      }
    } catch (err) {
      console.error('Poll error:', err);
    }
    if (Date.now() - start > 120000) {
      return { status: 'error', error: 'Timeout' };
    }
    await new Promise(r => setTimeout(r, 2000));
  }
}

async function estimateAgeBatch() {
  const imgs = Object.values(captures).filter(Boolean);
  if (imgs.length < 3) {
    alert('Not all captures completed.');
    return;
  }
  try {
    const resp = await fetch('estimate.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ images: imgs })
    });
    const data = await resp.json();
    if (!resp.ok || data.error) throw new Error(data.error || 'Server error');
    const jobId = data.job_id;
    const final = await pollJob(jobId);
    if (final.status === 'completed') {
      const res = final.result || {};
      ageRangeEl.textContent = res.age_range || 'N/A';
      const conf = res.confidence || 0;
      confidenceFill.style.width = `${Math.min(100, conf * 100)}%`;
      confidenceText.textContent = `${Math.round(conf * 100)}%`;
      setStep(4);

      // Mark session as used
      if (window.verificationSession) {
        try {
          await fetch('mark_session_used.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ session_id: window.verificationSession.id })
          });
        } catch (e) {
          console.warn('Failed to mark session as used:', e);
        }
      }

      // Delete job after display
      fetch(`estimate.php?job_id=${encodeURIComponent(jobId)}&delete=1`).catch(() => {});
    } else {
      alert('Error: ' + (final.error || 'Unknown error'));
      setStep(1);
    }
  } catch (err) {
    alert('Error: ' + err.message);
    setStep(1);
  }
}

async function init() {
  setStep(1);
  startBtn.addEventListener('click', async () => {
    startBtn.disabled = true;
    startBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Starting...';
    const ok = await startCamera();
    if (ok) {
      setStep(2);
      await runCaptureSequence();
    } else {
      startBtn.disabled = false;
      startBtn.innerHTML = '<i class="fas fa-arrow-right mr-2"></i>Start Verification';
    }
  });

  restartBtn.addEventListener('click', () => {
    stopCamera();
    captures = { center: null, left: null, right: null };
    thumbCenter.src = '';
    thumbLeft.src = '';
    thumbRight.src = '';
    thumbCenter.classList.remove('captured');
    thumbLeft.classList.remove('captured');
    thumbRight.classList.remove('captured');
    setStep(1);
  });
}

// Start on load
window.addEventListener('load', init);