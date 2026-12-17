<?php
require_once __DIR__ . '/../includes/functions.php'; require_once __DIR__ . '/../includes/header.php';
$u = public_student(); page_header('Verify presence'); ?>
<div class="row justify-content-center"><div class="col-md-6"><div class="ql-card card p-4">
<h4>Confirm you're at the canteen</h4>
<p class="text-muted small">Allow camera access and point it at the QR code on the canteen display. The code changes every 30 seconds and your camera verifies it automatically.</p>
<div class="alert alert-success small">OTP-verified on-campus orders have no daily limit. Use the separate preorder section to reserve a pickup slot from anywhere.</div>
<div id="msg" aria-live="polite"></div>
<form id="otpForm" class="mt-3">
<label for="otpCode" class="form-label fw-semibold">Or enter the 6-digit code shown on the canteen screen</label>
<div class="input-group">
<input id="otpCode" class="form-control" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required>
<button id="verifyOtp" class="btn btn-teal" type="submit">Verify code</button>
</div>
<div class="form-text">The QR code contains the same rotating code. Enter it here if your camera cannot scan.</div>
</form>
<hr>
<div id="reader" class="camera-box mt-3"><div class="text-muted"><i class="bi bi-camera-video fs-2"></i><br>Starting camera…</div></div>
<button id="scanAgain" class="btn btn-outline-light w-100 mt-2" type="button" hidden>Try camera scan again</button>
</div></div></div>
<script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/qr-scanner.js"></script>
<?php require __DIR__ . '/../includes/footer.php';
