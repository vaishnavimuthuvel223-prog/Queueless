const msg = (t, ok) => { const m = document.getElementById('msg'); if (m) m.innerHTML = `<div class="alert alert-${ok ? 'success' : 'danger'}">${esc(t)}</div>`; };
const scanAgain = document.getElementById('scanAgain');
let scanner = null, cameraRunning = false, submitting = false;
const readerMessage = text => {
  const reader = document.getElementById('reader');
  if (reader) reader.innerHTML = `<div class="text-muted text-center p-3"><i class="bi bi-camera-video fs-2"></i><br>${esc(text)}</div>`;
};
async function submitCode(code, method) {
  if (submitting) return false;
  submitting = true;
  const otpButton = document.getElementById('verifyOtp');
  if (otpButton) otpButton.disabled = true;
  try {
    const r = await api('../api/verify_otp.php', {code, method});
    msg(r.ok ? r.message : (r.error || 'Could not verify this code.'), r.ok);
    if (r.ok) setTimeout(() => location.href = 'checkout.php', 600);
    return r.ok;
  } catch (e) {
    msg('Could not reach the verification server. Check your connection and try again.', false);
    return false;
  } finally {
    submitting = false;
    if (otpButton) otpButton.disabled = false;
  }
}
const startCamera = async () => {
  if (typeof Html5Qrcode === 'undefined') return msg('Scanner library could not load. Please reconnect and reload to use camera verification.', false);
  if (cameraRunning) return;
  scanner = scanner || new Html5Qrcode('reader');
  try {
    const cameras = await Html5Qrcode.getCameras();
    if (!cameras.length) {
      readerMessage('No camera was detected. Enter the 6-digit code above instead.');
      msg('No camera was detected. Check that a camera is connected and allowed in Chrome site settings.', false);
      if (scanAgain) scanAgain.hidden = false;
      return;
    }
    const preferredCamera = cameras.find(camera => /back|rear|environment|world/i.test(camera.label)) || cameras[0];
    readerMessage(`Starting ${preferredCamera.label || 'camera'}…`);
    await scanner.start(preferredCamera.id, {fps: 10, qrbox: 220}, async txt => {
      if (submitting || !cameraRunning) return;
      cameraRunning = false;
      await scanner.stop().catch(() => {});
      const verified = await submitCode(txt, 'qr');
      if (!verified && scanAgain) scanAgain.hidden = false;
    });
    cameraRunning = true;
    if (scanAgain) scanAgain.hidden = true;
  } catch (e) {
    const detail = String(e?.message || e);
    const denied = /Permission|NotAllowed/i.test(`${e?.name || ''} ${detail}`);
    const busy = /NotReadable|TrackStart|Could not start video|in use/i.test(`${e?.name || ''} ${detail}`);
    const unsupported = /Overconstrained|ConstraintNotSatisfied/i.test(`${e?.name || ''} ${detail}`);
    const message = denied
      ? 'Allow camera access for localhost in Chrome site settings, then retry. You can also use the code entry above.'
      : busy
        ? 'The camera may be in use by another app or browser tab. Close it there, then retry; code entry is available above.'
        : unsupported
          ? 'Chrome could not start the selected camera. Try another camera or enter the code above.'
          : 'Camera could not start. Check Chrome camera permission and close other apps using the camera, or enter the code above.';
    readerMessage(message);
    msg(message, false);
    if (scanAgain) scanAgain.hidden = false;
  }
};
document.getElementById('otpForm').addEventListener('submit', async event => {
  event.preventDefault();
  const field = document.getElementById('otpCode');
  const code = field.value.replace(/\s/g, '');
  if (!/^\d{6}$/.test(code)) {
    msg('Enter the 6-digit code shown on the canteen screen.', false);
    return;
  }
  await submitCode(code, 'otp');
});
document.getElementById('otpCode').addEventListener('input', event => {
  event.currentTarget.value = event.currentTarget.value.replace(/\D/g, '').slice(0, 6);
});
if (scanAgain) scanAgain.addEventListener('click', startCamera);
startCamera();
