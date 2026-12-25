// Practice attempt screen: countdown to the server deadline, auto-submit, progress, local draft and audio recording.
(() => {
 'use strict';
 const form = document.querySelector('[data-practice]');
 if (!form) return;
 const key = 'practice-draft-' + form.dataset.practice;
 const deadline = Number(form.dataset.deadline);
 const timer = form.querySelector('[data-timer]');
 const bar = form.querySelector('[data-progress]');
 const label = form.querySelector('[data-progress-label]');
 const questions = [...form.querySelectorAll('[data-question]')];
 const writing = form.querySelector('[data-writing]');
 let submitting = false, recorder = null;

 // Draft: keep answers in this browser so a refresh does not lose work.
 const save = () => {
  const data = {};
  form.querySelectorAll('input[type=radio]:checked').forEach(i => data[i.name] = i.value);
  if (writing) data.text = writing.value;
  try { localStorage.setItem(key, JSON.stringify(data)); } catch (e) {}
 };
 try {
  const data = JSON.parse(localStorage.getItem(key) || '{}');
  Object.entries(data).forEach(([name, value]) => {
   if (name === 'text' && writing) writing.value = value;
   else { const input = form.querySelector(`input[name="${CSS.escape(name)}"][value="${CSS.escape(value)}"]`); if (input) input.checked = true; }
  });
 } catch (e) {}

 const words = s => (s.match(/[\p{L}\p{N}’'-]+/gu) || []).length;
 const progress = () => {
  if (questions.length) {
   const done = questions.filter(q => q.querySelector('input:checked')).length;
   bar.style.width = (100 * done / questions.length) + '%';
   label.textContent = done + ' / ' + questions.length;
  } else if (writing) {
   const n = words(writing.value);
   form.querySelector('[data-words]').textContent = n;
   label.textContent = n;
  }
 };
 form.addEventListener('input', () => { save(); progress(); });
 progress();

 const submit = () => {
  if (submitting) return;
  submitting = true;
  try { localStorage.removeItem(key); } catch (e) {}
  form.querySelector('[data-submit]').disabled = true;
  HTMLFormElement.prototype.submit.call(form);
 };
 form.addEventListener('submit', e => {
  e.preventDefault();
  if (recorder && recorder.state === 'recording') { recorder.addEventListener('stop', () => setTimeout(submit, 50), { once: true }); recorder.stop(); return; }
  if (window.confirm(form.dataset.confirmText)) submit();
 });

 const tick = () => {
  const left = Math.max(0, Math.round((deadline - Date.now()) / 1000));
  timer.textContent = String(Math.floor(left / 60)).padStart(2, '0') + ':' + String(left % 60).padStart(2, '0');
  timer.classList.toggle('is-low', left <= 60);
  if (left === 0) {
   form.querySelector('[data-time-up]').hidden = false;
   if (recorder && recorder.state === 'recording') { recorder.addEventListener('stop', () => setTimeout(submit, 50), { once: true }); recorder.stop(); }
   else submit();
   return;
  }
  setTimeout(tick, 1000);
 };
 const training = form.dataset.mode === 'training';
 if (!training) tick();

 // Training: show at once whether the chosen answer is right, with the explanation.
 const reveal = q => {
  const chosen = q.querySelector('input:checked');
  const box = q.querySelector('[data-feedback]');
  if (!chosen || !box) return;
  const right = chosen.value === q.dataset.correct;
  q.querySelectorAll('.placement-option').forEach(l => {
   const v = l.querySelector('input').value;
   l.classList.toggle('is-right', v === q.dataset.correct);
   l.classList.toggle('is-wrong', v === chosen.value && !right);
  });
  box.hidden = false;
  box.querySelector('[data-right]').hidden = !right;
  box.querySelector('[data-wrong]').hidden = right;
 };
 if (training) {
  questions.forEach(q => { reveal(q); q.addEventListener('change', () => reveal(q)); });
 }

 // Speaking: record in the browser and attach the result to the file input; upload stays as a fallback.
 const box = form.querySelector('[data-recorder]');
 if (box) {
  const start = box.querySelector('[data-record-start]'), stop = box.querySelector('[data-record-stop]'), live = box.querySelector('[data-record-live]'), preview = box.querySelector('[data-record-preview]'), file = box.querySelector('[data-record-file]');
  if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder || !window.DataTransfer) {
   start.hidden = true; box.querySelector('[data-record-unsupported]').hidden = false;
  } else {
   start.addEventListener('click', async () => {
    let stream;
    try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch (e) { box.querySelector('[data-record-unsupported]').hidden = false; return; }
    const chunks = [];
    recorder = new MediaRecorder(stream);
    recorder.ondataavailable = e => e.data.size && chunks.push(e.data);
    recorder.onstop = () => {
     stream.getTracks().forEach(t => t.stop());
     const type = (recorder.mimeType || 'audio/webm').split(';')[0];
     const blob = new Blob(chunks, { type });
     const ext = type.includes('mp4') ? 'm4a' : type.includes('ogg') ? 'ogg' : 'webm';
     const transfer = new DataTransfer();
     transfer.items.add(new File([blob], 'speaking.' + ext, { type }));
     file.files = transfer.files;
     preview.src = URL.createObjectURL(blob); preview.hidden = false;
     start.hidden = false; stop.hidden = true; live.hidden = true;
     label.textContent = Math.round(blob.size / 1024) + ' KB';
    };
    recorder.start();
    start.hidden = true; stop.hidden = false; live.hidden = false;
   });
   stop.addEventListener('click', () => recorder?.state === 'recording' && recorder.stop());
  }
 }
})();
