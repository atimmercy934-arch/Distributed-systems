<?php
session_start();

// ============================================================
// INVITE CODE — change this to your own secret.
// Teachers should ideally be created by an admin, so this code
// prevents random visitors from creating teacher accounts.
// ============================================================
define('TEACHER_INVITE_CODE', 'SCHOOL-TEACHER-2025');

$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

if (($_SESSION['role'] ?? '') === 'teacher') { header('Location: dashboard.php'); exit; }

$err = $msg = '';
$old = ['full_name' => '', 'email' => '', 'phone' => '', 'staff_number' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['full_name']    = trim($_POST['full_name'] ?? '');
    $old['email']        = trim($_POST['email'] ?? '');
    $old['phone']        = trim($_POST['phone'] ?? '');
    $old['staff_number'] = trim($_POST['staff_number'] ?? '');

    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';
    $invite   = trim($_POST['invite_code'] ?? '');

    try {
        if ($invite !== TEACHER_INVITE_CODE) {
            throw new Exception('Invalid invite code. Ask your school admin for the code.');
        }
        if ($old['full_name'] === '') {
            throw new Exception('Full name is required.');
        }
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Please enter a valid email address.');
        }
        if (strlen($password) < 8) {
            throw new Exception('Password must be at least 8 characters.');
        }
        if ($password !== $confirm) {
            throw new Exception('Passwords do not match.');
        }

        // Duplicate email
        $check = $pdo->prepare("SELECT id FROM teachers WHERE email = ? LIMIT 1");
        $check->execute([$old['email']]);
        if ($check->fetch()) {
            throw new Exception('A teacher with this email already exists.');
        }

        // Duplicate staff number (optional field)
        if ($old['staff_number'] !== '') {
            $check = $pdo->prepare("SELECT id FROM teachers WHERE staff_number = ? LIMIT 1");
            $check->execute([$old['staff_number']]);
            if ($check->fetch()) {
                throw new Exception('That staff number is already in use.');
            }
        }

        $stmt = $pdo->prepare("
            INSERT INTO teachers (full_name, email, phone, staff_number, password_hash, is_active)
            VALUES (?, ?, ?, ?, ?, 1)
        ");
        $stmt->execute([
            $old['full_name'],
            $old['email'],
            $old['phone'] ?: null,
            $old['staff_number'] ?: null,
            password_hash($password, PASSWORD_DEFAULT),
        ]);

        $msg = 'Account created successfully. You can now sign in.';
        $old = ['full_name' => '', 'email' => '', 'phone' => '', 'staff_number' => ''];
    } catch (PDOException $e) {
        $err = 'Database error. Please try again.';
    } catch (Exception $e) {
        $err = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Teacher Registration — School Portal</title>
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  html { -webkit-text-size-adjust: 100%; }
  body {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    font-size: 15px; line-height: 1.55; color: #0f172a;
    min-height: 100vh; display: flex; align-items: center; justify-content: center;
    padding: 24px; overflow-x: hidden; position: relative;
    background: linear-gradient(135deg, #0ea5e9 0%, #06b6d4 50%, #14b8a6 100%);
    background-size: 200% 200%;
    animation: bgShift 18s ease infinite;
  }
  @keyframes bgShift {
    0%, 100% { background-position: 0% 50%; }
    50% { background-position: 100% 50%; }
  }
  .blob { position: absolute; border-radius: 50%; filter: blur(80px); opacity: 0.5; z-index: 0; pointer-events: none; }
  .blob-1 { width: 500px; height: 500px; background: #06b6d4; top: -200px; left: -200px; animation: float1 18s ease-in-out infinite; }
  .blob-2 { width: 600px; height: 600px; background: #14b8a6; bottom: -250px; right: -250px; animation: float2 22s ease-in-out infinite; }
  @keyframes float1 { 0%, 100% { transform: translate(0, 0) scale(1); } 50% { transform: translate(50px, 50px) scale(1.1); } }
  @keyframes float2 { 0%, 100% { transform: translate(0, 0) scale(1); } 50% { transform: translate(-50px, -30px) scale(1.08); } }

  .card {
    position: relative; z-index: 1;
    width: 100%; max-width: 500px;
    background: rgba(255, 255, 255, 0.97);
    backdrop-filter: blur(24px) saturate(180%);
    -webkit-backdrop-filter: blur(24px) saturate(180%);
    border: 1px solid rgba(255, 255, 255, 0.7);
    border-radius: 28px;
    padding: 44px 40px 36px;
    box-shadow: 0 32px 80px rgba(15, 23, 42, 0.32), 0 8px 20px rgba(15, 23, 42, 0.12);
    animation: cardIn 0.7s cubic-bezier(0.16, 1, 0.3, 1);
  }
  @keyframes cardIn {
    from { opacity: 0; transform: translateY(24px) scale(0.97); }
    to { opacity: 1; transform: translateY(0) scale(1); }
  }

  .badge {
    display: inline-flex; align-items: center; gap: 8px;
    padding: 8px 16px; border-radius: 100px;
    background: #e0f2fe; color: #0284c7;
    font-size: 12.5px; font-weight: 600; margin-bottom: 20px;
  }
  .badge-dot {
    width: 8px; height: 8px; border-radius: 50%;
    background: #0ea5e9;
    box-shadow: 0 0 0 4px rgba(14, 165, 233, 0.18);
    animation: pulse 2s ease-in-out infinite;
  }
  @keyframes pulse {
    0%, 100% { box-shadow: 0 0 0 4px rgba(14, 165, 233, 0.18); }
    50% { box-shadow: 0 0 0 8px rgba(14, 165, 233, 0.08); }
  }

  h1 { font-size: 26px; font-weight: 800; letter-spacing: -0.025em; margin-bottom: 6px; line-height: 1.2; }
  .sub { color: #64748b; font-size: 14px; margin-bottom: 26px; }

  .alert {
    display: flex; align-items: flex-start; gap: 12px;
    padding: 14px 16px; border-radius: 12px;
    font-size: 14px; margin-bottom: 20px;
    animation: shake 0.4s;
  }
  @keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-6px); }
    75% { transform: translateX(6px); }
  }
  .alert-error { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
  .alert-success { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; animation: none; }
  .alert-icon { font-size: 18px; flex-shrink: 0; }

  .row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }

  .field { margin-bottom: 16px; }
  .field label {
    display: flex; justify-content: space-between; align-items: center;
    font-size: 13px; font-weight: 600; margin-bottom: 7px; color: #334155;
  }
  .field label .req { color: #ef4444; font-size: 11px; font-weight: 600; }
  .field label .opt { color: #94a3b8; font-size: 11px; font-weight: 500; }
  .field input {
    width: 100%; padding: 12px 14px;
    border: 2px solid #e2e8f0; border-radius: 11px;
    font-size: 14px; font-family: inherit;
    background: #f8fafc; color: #0f172a;
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
  }
  .field input:hover { border-color: #cbd5e1; }
  .field input:focus {
    outline: none; border-color: #0ea5e9; background: #fff;
    box-shadow: 0 0 0 4px rgba(14, 165, 233, 0.14);
  }
  .field input::placeholder { color: #94a3b8; }

  .pw-wrap { position: relative; }
  .pw-wrap input { padding-right: 44px; }
  .toggle-pw {
    position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
    background: none; border: none; cursor: pointer;
    font-size: 16px; padding: 5px; border-radius: 6px; line-height: 1;
  }
  .toggle-pw:hover { background: #f1f5f9; }

  .pw-meter { height: 5px; background: #e2e8f0; border-radius: 100px; overflow: hidden; margin-top: 7px; }
  .pw-meter-fill {
    height: 100%; width: 0;
    background: linear-gradient(90deg, #ef4444, #f59e0b, #10b981);
    border-radius: 100px; transition: width 0.3s;
  }
  .pw-label { font-size: 11.5px; margin-top: 5px; color: #94a3b8; font-weight: 500; }

  .match-hint { font-size: 11.5px; margin-top: 5px; font-weight: 500; display: none; }

  .invite-box {
    background: #fef3c7; border: 1px solid #fcd34d; border-radius: 11px;
    padding: 12px 14px; margin-bottom: 16px;
    font-size: 12.5px; color: #92400e; line-height: 1.5;
  }
  .invite-box strong { color: #78350f; }

  .btn {
    width: 100%; padding: 13px 24px; margin-top: 8px;
    border: none; border-radius: 12px;
    background: linear-gradient(135deg, #0ea5e9, #06b6d4);
    color: #fff; font-weight: 600; font-size: 15px;
    font-family: inherit; cursor: pointer;
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    box-shadow: 0 8px 20px rgba(14, 165, 233, 0.3);
    position: relative; overflow: hidden;
  }
  .btn:hover:not(:disabled) {
    transform: translateY(-1px);
    box-shadow: 0 12px 28px rgba(14, 165, 233, 0.42);
  }
  .btn:disabled { opacity: 0.7; cursor: not-allowed; }
  .btn .label { display: inline-block; }
  .btn.loading .label { visibility: hidden; }
  .btn.loading::after {
    content: ''; position: absolute; top: 50%; left: 50%;
    width: 20px; height: 20px; margin: -10px 0 0 -10px;
    border: 2.5px solid rgba(255,255,255,0.35); border-top-color: #fff;
    border-radius: 50%; animation: spin 0.7s linear infinite;
  }
  @keyframes spin { to { transform: rotate(360deg); } }

  .footer { margin-top: 22px; text-align: center; font-size: 13px; color: #64748b; }
  .footer a { color: #0ea5e9; font-weight: 600; text-decoration: none; }
  .footer a:hover { text-decoration: underline; }
  .footer-divider { margin: 0 6px; color: #cbd5e1; }

  @media (max-width: 480px) {
    .card { padding: 36px 24px 28px; border-radius: 22px; }
    h1 { font-size: 22px; }
    .row { grid-template-columns: 1fr; }
  }
  @media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
      animation-duration: 0.01ms !important;
      transition-duration: 0.01ms !important;
    }
  }
</style>
</head>
<body>
<div class="blob blob-1"></div>
<div class="blob blob-2"></div>

<main class="card">
  <div class="badge"><span class="badge-dot"></span>Teacher Registration</div>
  <h1>Create a teacher account 🍎</h1>
  <p class="sub">You'll need the school's teacher invite code.</p>

  <?php if ($err): ?>
    <div class="alert alert-error" role="alert">
      <span class="alert-icon">⚠️</span>
      <span><?= htmlspecialchars($err) ?></span>
    </div>
  <?php endif; ?>
  <?php if ($msg): ?>
    <div class="alert alert-success" role="status">
      <span class="alert-icon">✅</span>
      <span><?= htmlspecialchars($msg) ?></span>
    </div>
  <?php endif; ?>

  <div class="invite-box">
    🔐 <strong>Invite code required.</strong> Ask your school administrator for the teacher registration code.
  </div>

  <form method="post" id="regForm" novalidate>
    <div class="field">
      <label>Invite Code <span class="req">REQUIRED</span></label>
      <input type="text" name="invite_code" placeholder="Enter the teacher invite code" required autofocus>
    </div>

    <div class="field">
      <label>Full Name <span class="req">REQUIRED</span></label>
      <input type="text" name="full_name" placeholder="e.g. Jane Doe" value="<?= htmlspecialchars($old['full_name']) ?>" required>
    </div>

    <div class="row">
      <div class="field">
        <label>Email <span class="req">REQUIRED</span></label>
        <input type="email" name="email" placeholder="jane@school.edu" value="<?= htmlspecialchars($old['email']) ?>" required>
      </div>
      <div class="field">
        <label>Staff Number <span class="opt">OPTIONAL</span></label>
        <input type="text" name="staff_number" placeholder="e.g. T-1024" value="<?= htmlspecialchars($old['staff_number']) ?>">
      </div>
    </div>

    <div class="field">
      <label>Phone <span class="opt">OPTIONAL</span></label>
      <input type="text" name="phone" placeholder="+1 555 0100" value="<?= htmlspecialchars($old['phone']) ?>">
    </div>

    <div class="row">
      <div class="field">
        <label>Password <span class="req">MIN 8</span></label>
        <div class="pw-wrap">
          <input type="password" name="password" id="pw1" placeholder="Min 8 characters" required minlength="8" autocomplete="new-password">
          <button type="button" class="toggle-pw" data-target="pw1" aria-label="Show password">👁️</button>
        </div>
        <div class="pw-meter"><div class="pw-meter-fill" id="pwMeter"></div></div>
        <div class="pw-label" id="pwLabel">Use 8+ chars with mixed case, numbers, symbols</div>
      </div>

      <div class="field">
        <label>Confirm Password <span class="req">REQUIRED</span></label>
        <div class="pw-wrap">
          <input type="password" name="confirm" id="pw2" placeholder="Re-enter password" required minlength="8" autocomplete="new-password">
          <button type="button" class="toggle-pw" data-target="pw2" aria-label="Show password">👁️</button>
        </div>
        <div class="match-hint" id="matchHint"></div>
      </div>
    </div>

    <button class="btn" type="submit" id="submitBtn">
      <span class="label">Create Teacher Account</span>
    </button>
  </form>

  <p class="footer">
    Already registered? <a href="login.php">Sign in</a>
    <span class="footer-divider">·</span>
    <a href="../index.php">Home</a>
  </p>
</main>

<script>
(function () {
  'use strict';

  // Password visibility toggles
  document.querySelectorAll('.toggle-pw').forEach((btn) => {
    btn.addEventListener('click', () => {
      const target = document.getElementById(btn.dataset.target);
      const isPw = target.type === 'password';
      target.type = isPw ? 'text' : 'password';
      btn.textContent = isPw ? '🙈' : '👁️';
      target.focus();
    });
  });

  // Password strength meter
  const pw1 = document.getElementById('pw1');
  const pwMeter = document.getElementById('pwMeter');
  const pwLabel = document.getElementById('pwLabel');
  const labels = ['Very weak', 'Weak', 'Fair', 'Good', 'Strong', 'Very strong'];
  const colors = ['#ef4444', '#ef4444', '#f59e0b', '#f59e0b', '#10b981', '#059669'];

  pw1.addEventListener('input', () => {
    const p = pw1.value;
    let score = 0;
    if (p.length >= 8) score++;
    if (/[A-Z]/.test(p)) score++;
    if (/[a-z]/.test(p)) score++;
    if (/[0-9]/.test(p)) score++;
    if (/[^A-Za-z0-9]/.test(p)) score++;
    pwMeter.style.width = ((score / 5) * 100) + '%';
    pwMeter.style.background = colors[score];
    pwLabel.textContent = p === '' ? 'Use 8+ chars with mixed case, numbers, symbols' : labels[score];
    pwLabel.style.color = p === '' ? '#94a3b8' : colors[score];
  });

  // Match check
  const pw2 = document.getElementById('pw2');
  const matchHint = document.getElementById('matchHint');

  pw2.addEventListener('input', () => {
    if (pw2.value === '') { matchHint.style.display = 'none'; return; }
    matchHint.style.display = 'block';
    if (pw2.value === pw1.value) {
      matchHint.textContent = '✓ Passwords match';
      matchHint.style.color = '#10b981';
    } else {
      matchHint.textContent = '✗ Passwords do not match';
      matchHint.style.color = '#ef4444';
    }
  });

  // Submit loading state
  const form = document.getElementById('regForm');
  const submitBtn = document.getElementById('submitBtn');

  form.addEventListener('submit', (e) => {
    if (pw1.value.length < 8) { e.preventDefault(); pw1.focus(); return; }
    if (pw1.value !== pw2.value) { e.preventDefault(); pw2.focus(); return; }
    submitBtn.classList.add('loading');
    submitBtn.disabled = true;
  });

  window.addEventListener('pageshow', () => {
    submitBtn.classList.remove('loading');
    submitBtn.disabled = false;
  });
})();
</script>
</body>
</html>