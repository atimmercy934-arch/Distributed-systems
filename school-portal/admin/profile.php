<?php
session_start();
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }

$pdo = new PDO(
    "mysql:host=localhost;dbname=school_portal;charset=utf8mb4",
    'root', '',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        $stmt = $pdo->prepare("SELECT * FROM admins WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $admin = $stmt->fetch();
        if (!$admin) throw new Exception('Account not found.');

        if ($action === 'profile') {
            $fullName = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');

            if ($fullName === '' || $email === '') throw new Exception('Name and email are required.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception('Please enter a valid email address.');

            $check = $pdo->prepare("SELECT id FROM admins WHERE email = ? AND id != ?");
            $check->execute([$email, $_SESSION['user_id']]);
            if ($check->fetch()) throw new Exception('That email is already in use.');

            $pdo->prepare("UPDATE admins SET full_name = ?, email = ?, phone = ? WHERE id = ?")
                ->execute([$fullName, $email, $phone ?: null, $_SESSION['user_id']]);
            $_SESSION['user_name'] = $fullName;

            $flash = ['type' => 'success', 'msg' => 'Profile updated successfully.'];
        } elseif ($action === 'password') {
            $current = $_POST['current'] ?? '';
            $new = $_POST['new'] ?? '';
            $confirm = $_POST['confirm'] ?? '';

            if (!password_verify($current, $admin['password_hash'])) throw new Exception('Current password is incorrect.');
            if (strlen($new) < 8) throw new Exception('New password must be at least 8 characters.');
            if ($new !== $confirm) throw new Exception('New passwords do not match.');

            $pdo->prepare("UPDATE admins SET password_hash = ? WHERE id = ?")
                ->execute([password_hash($new, PASSWORD_DEFAULT), $_SESSION['user_id']]);

            $flash = ['type' => 'success', 'msg' => 'Password changed successfully.'];
        }
    } catch (Exception $e) {
        $flash = ['type' => 'error', 'msg' => $e->getMessage()];
    }
}

$stmt = $pdo->prepare("SELECT full_name, email, phone, created_at, last_login_at FROM admins WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$me = $stmt->fetch();

$name = $_SESSION['user_name'];
$initial = strtoupper(substr($name, 0, 1));

$pwStrength = 0;
if (!empty($_POST['new'])) {
    $p = $_POST['new'];
    if (strlen($p) >= 8) $pwStrength++;
    if (preg_match('/[A-Z]/', $p)) $pwStrength++;
    if (preg_match('/[a-z]/', $p)) $pwStrength++;
    if (preg_match('/[0-9]/', $p)) $pwStrength++;
    if (preg_match('/[^A-Za-z0-9]/', $p)) $pwStrength++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Profile — Admin</title>
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  :root { --primary: #4f46e5; --bg: #f8fafc; --card: #fff; --text: #0f172a; --muted: #64748b; --border: #e2e8f0; --success: #10b981; --danger: #ef4444; --radius: 16px; }
  body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; font-size: 15px; line-height: 1.5; background: var(--bg); color: var(--text); -webkit-font-smoothing: antialiased; }
  .app { display: grid; grid-template-columns: 260px 1fr; min-height: 100vh; }
  .sidebar { background: linear-gradient(180deg, #1e1b4b 0%, #312e81 55%, #1e1b4b 100%); color: #e0e7ff; padding: 28px 18px; display: flex; flex-direction: column; gap: 4px; position: sticky; top: 0; height: 100vh; overflow-y: auto; z-index: 10; }
  .sidebar::-webkit-scrollbar { width: 6px; }
  .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.15); border-radius: 3px; }
  .brand { display: flex; align-items: center; gap: 12px; padding: 0 10px 22px; margin-bottom: 12px; border-bottom: 1px solid rgba(255,255,255,0.1); }
  .brand-icon { width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #6366f1, #8b5cf6); font-size: 22px; box-shadow: 0 8px 20px rgba(99,102,241,0.4); flex-shrink: 0; }
  .brand-text { display: flex; flex-direction: column; line-height: 1.2; min-width: 0; }
  .brand-text span { font-size: 16px; font-weight: 700; color: #fff; }
  .brand-text small { font-size: 10.5px; color: #a5b4fc; font-weight: 500; letter-spacing: 0.6px; text-transform: uppercase; }
  .nav-label { font-size: 10.5px; font-weight: 700; color: #818cf8; text-transform: uppercase; letter-spacing: 1px; padding: 16px 12px 6px; }
  .sidebar a { display: flex; align-items: center; gap: 12px; color: #c7d2fe; text-decoration: none; padding: 10px 12px; border-radius: 10px; font-size: 14px; font-weight: 500; transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1); }
  .sidebar a .ico { font-size: 16px; width: 20px; text-align: center; flex-shrink: 0; }
  .sidebar a:hover { background: rgba(255,255,255,0.08); color: #fff; transform: translateX(2px); }
  .sidebar a.active { background: linear-gradient(135deg, #4f46e5, #7c3aed); color: #fff; font-weight: 600; box-shadow: 0 8px 20px rgba(79,70,229,0.4); }
  .sidebar .spacer { flex: 1; }
  .sidebar a.logout { background: rgba(239,68,68,0.12); color: #fca5a5; margin-top: 8px; }
  .sidebar a.logout:hover { background: rgba(239,68,68,0.25); color: #fff; }

  .main { padding: 32px 40px 60px; max-width: 1400px; width: 100%; }
  .header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 24px; flex-wrap: wrap; gap: 16px; }
  .header h1 { font-size: 28px; font-weight: 800; letter-spacing: -0.025em; margin-bottom: 4px; }
  .header p { color: var(--muted); font-size: 14px; }
  .user-chip { display: flex; align-items: center; gap: 10px; background: #fff; border: 1px solid var(--border); padding: 6px 16px 6px 6px; border-radius: 100px; box-shadow: 0 2px 8px rgba(15,23,42,0.04); }
  .user-chip .avatar { width: 38px; height: 38px; border-radius: 50%; background: linear-gradient(135deg, #4f46e5, #7c3aed); display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; font-size: 14px; flex-shrink: 0; }
  .user-chip .info { font-size: 13px; line-height: 1.3; }
  .user-chip .info strong { display: block; font-weight: 600; }
  .user-chip .info small { color: var(--muted); font-size: 11px; }

  .hero-card { background: linear-gradient(135deg, #4f46e5, #7c3aed); border-radius: 20px; padding: 32px; color: #fff; margin-bottom: 24px; position: relative; overflow: hidden; box-shadow: 0 16px 40px rgba(79,70,229,0.35); }
  .hero-card::before, .hero-card::after { content: ''; position: absolute; border-radius: 50%; pointer-events: none; }
  .hero-card::before { width: 300px; height: 300px; background: rgba(255,255,255,0.08); top: -100px; right: -100px; }
  .hero-card::after { width: 200px; height: 200px; background: rgba(255,255,255,0.05); bottom: -80px; right: 100px; }
  .hero-content { display: flex; align-items: center; gap: 24px; position: relative; z-index: 1; flex-wrap: wrap; }
  .hero-avatar { width: 96px; height: 96px; border-radius: 24px; background: rgba(255,255,255,0.2); backdrop-filter: blur(10px); font-size: 44px; font-weight: 800; display: flex; align-items: center; justify-content: center; border: 2px solid rgba(255,255,255,0.3); flex-shrink: 0; }
  .hero-info h2 { font-size: 26px; font-weight: 800; margin-bottom: 4px; letter-spacing: -0.02em; }
  .hero-info p { font-size: 14px; opacity: 0.85; margin-bottom: 12px; }
  .hero-badges { display: flex; gap: 8px; flex-wrap: wrap; }
  .hero-badge { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.2); border-radius: 100px; font-size: 12.5px; font-weight: 600; backdrop-filter: blur(10px); }

  .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; align-items: start; }
  .card { background: #fff; border-radius: var(--radius); border: 1px solid var(--border); box-shadow: 0 2px 8px rgba(15,23,42,0.04); overflow: hidden; }
  .card-header { padding: 18px 22px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
  .card-header h3 { font-size: 15px; font-weight: 700; }
  .card-body { padding: 22px; }

  .field { margin-bottom: 16px; }
  .field label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #334155; }
  .field label .req { color: #ef4444; }
  .field input { width: 100%; padding: 11px 14px; border: 2px solid var(--border); border-radius: 10px; font-size: 14px; font-family: inherit; background: #f8fafc; transition: all 0.2s; }
  .field input:focus { outline: none; border-color: var(--primary); background: #fff; box-shadow: 0 0 0 4px rgba(79,70,229,0.12); }
  .field small { display: block; font-size: 12px; color: var(--muted); margin-top: 5px; }

  .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 11px 20px; border: none; border-radius: 10px; background: linear-gradient(135deg, #4f46e5, #7c3aed); color: #fff; font-weight: 600; font-size: 14px; font-family: inherit; cursor: pointer; transition: all 0.2s; box-shadow: 0 4px 12px rgba(79,70,229,0.25); text-decoration: none; white-space: nowrap; }
  .btn:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(79,70,229,0.35); }
  .btn-block { width: 100%; }

  .pw-meter { height: 6px; background: #e2e8f0; border-radius: 100px; overflow: hidden; margin-top: 8px; }
  .pw-meter-fill { height: 100%; width: 0; background: linear-gradient(90deg, #ef4444, #f59e0b, #10b981); border-radius: 100px; transition: width 0.3s; }
  .pw-label { font-size: 11.5px; font-weight: 600; margin-top: 6px; color: var(--muted); }

  .info-list { list-style: none; }
  .info-list li { display: flex; justify-content: space-between; padding: 12px 0; border-bottom: 1px solid var(--border); font-size: 14px; }
  .info-list li:last-child { border-bottom: none; }
  .info-list li span:first-child { color: var(--muted); font-weight: 500; }
  .info-list li span:last-child { font-weight: 600; text-align: right; }

  .toast-container { position: fixed; top: 20px; right: 20px; z-index: 300; display: flex; flex-direction: column; gap: 10px; }
  .toast { display: flex; align-items: center; gap: 12px; padding: 14px 18px; border-radius: 12px; background: #fff; border: 1px solid var(--border); box-shadow: 0 8px 24px rgba(15,23,42,0.15); font-size: 14px; font-weight: 500; min-width: 280px; max-width: 400px; animation: toastIn 0.35s cubic-bezier(0.16, 1, 0.3, 1); }
  @keyframes toastIn { from { opacity: 0; transform: translateX(60px); } to { opacity: 1; transform: translateX(0); } }
  .toast.removing { animation: toastOut 0.3s cubic-bezier(0.4, 0, 1, 1) forwards; }
  @keyframes toastOut { to { opacity: 0; transform: translateX(60px); } }
  .toast-success { border-left: 4px solid var(--success); }
  .toast-error { border-left: 4px solid var(--danger); }
  .toast-icon { font-size: 20px; flex-shrink: 0; }
  .toast-msg { flex: 1; }

  .mobile-toggle { display: none; position: fixed; top: 16px; left: 16px; z-index: 100; width: 44px; height: 44px; border-radius: 12px; background: #fff; border: 1px solid var(--border); box-shadow: 0 4px 12px rgba(15,23,42,0.1); cursor: pointer; font-size: 20px; align-items: center; justify-content: center; }

  @media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
  @media (max-width: 860px) {
    .app { grid-template-columns: 1fr; }
    .mobile-toggle { display: flex; }
    .sidebar { position: fixed; left: 0; top: 0; width: 260px; transform: translateX(-100%); transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1); box-shadow: 4px 0 24px rgba(0,0,0,0.15); }
    .sidebar.open { transform: translateX(0); }
    .main { padding: 24px 20px; }
    .header { margin-top: 44px; }
    .header h1 { font-size: 22px; }
    .hero-card { padding: 24px; }
    .hero-info h2 { font-size: 22px; }
    .hero-avatar { width: 80px; height: 80px; font-size: 36px; }
  }
  @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; } }
</style>
</head>
<body>
<button class="mobile-toggle" id="mobileToggle" aria-label="Toggle sidebar">☰</button>

<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <div class="brand-icon">🎓</div>
      <div class="brand-text"><span>School Portal</span><small>Admin</small></div>
    </div>
    <div class="nav-label">Overview</div>
    <a href="dashboard.php"><span class="ico">📊</span> Dashboard</a>
    <div class="nav-label">People</div>
    <a href="teachers.php"><span class="ico">👩‍🏫</span> Teachers</a>
    <a href="parents.php"><span class="ico">👨‍👩‍👧</span> Parents</a>
    <a href="students.php"><span class="ico">🧑‍🎓</span> Students</a>
    <div class="nav-label">Academics</div>
    <a href="classes.php"><span class="ico">🏫</span> Classes</a>
    <a href="assign_teachers.php"><span class="ico">🔗</span> Assign Teachers</a>
    <a href="enroll_students.php"><span class="ico">📝</span> Enroll Students</a>
    <a href="link_parents.php"><span class="ico">👪</span> Link Parents</a>
    <div class="nav-label">System</div>
    <a href="notifications.php"><span class="ico">🔔</span> Notifications</a>
    <a href="audit_log.php"><span class="ico">📋</span> Audit Log</a>
    <a href="profile.php" class="active"><span class="ico">⚙️</span> Profile</a>
    <div class="spacer"></div>
    <a href="../logout.php" class="logout"><span class="ico">🚪</span> Sign Out</a>
  </aside>

  <main class="main">
    <div class="header">
      <div><h1>My Profile</h1><p>Manage your account settings</p></div>
      <div class="user-chip">
        <div class="avatar"><?= htmlspecialchars($initial) ?></div>
        <div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Administrator</small></div>
      </div>
    </div>

    <div class="hero-card">
      <div class="hero-content">
        <div class="hero-avatar"><?= htmlspecialchars($initial) ?></div>
        <div class="hero-info">
          <h2><?= htmlspecialchars($me['full_name']) ?></h2>
          <p><?= htmlspecialchars($me['email']) ?></p>
          <div class="hero-badges">
            <span class="hero-badge">👑 Administrator</span>
            <span class="hero-badge">📅 Member since <?= date('M Y', strtotime($me['created_at'])) ?></span>
            <?php if ($me['last_login_at']): ?>
              <span class="hero-badge">🕒 Last login <?= date('M j', strtotime($me['last_login_at'])) ?></span>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

    <div class="grid">
      <div class="card">
        <div class="card-header"><h3>Profile Information</h3></div>
        <div class="card-body">
          <form method="post">
            <input type="hidden" name="action" value="profile">
            <div class="field">
              <label>Full Name <span class="req">*</span></label>
              <input type="text" name="full_name" required value="<?= htmlspecialchars($me['full_name']) ?>">
            </div>
            <div class="field">
              <label>Email <span class="req">*</span></label>
              <input type="email" name="email" required value="<?= htmlspecialchars($me['email']) ?>">
            </div>
            <div class="field">
              <label>Phone</label>
              <input type="text" name="phone" value="<?= htmlspecialchars($me['phone'] ?? '') ?>" placeholder="+1 555 0100">
            </div>
            <button class="btn btn-block" type="submit">💾 Save Changes</button>
          </form>
        </div>
      </div>

      <div class="card">
        <div class="card-header"><h3>Change Password</h3></div>
        <div class="card-body">
          <form method="post" id="pwForm">
            <input type="hidden" name="action" value="password">
            <div class="field">
              <label>Current Password <span class="req">*</span></label>
              <input type="password" name="current" required autocomplete="current-password">
            </div>
            <div class="field">
              <label>New Password <span class="req">*</span></label>
              <input type="password" name="new" id="newPw" required minlength="8" autocomplete="new-password">
              <div class="pw-meter"><div class="pw-meter-fill" id="pwMeter"></div></div>
              <div class="pw-label" id="pwLabel">Use 8+ characters with mixed case, numbers, symbols</div>
            </div>
            <div class="field">
              <label>Confirm New Password <span class="req">*</span></label>
              <input type="password" name="confirm" id="confirmPw" required autocomplete="new-password">
              <small id="matchHint" style="display:none;color:#10b981">✓ Passwords match</small>
            </div>
            <button class="btn btn-block" type="submit">🔒 Update Password</button>
          </form>
        </div>
      </div>
    </div>

    <div class="card" style="margin-top:24px">
      <div class="card-header"><h3>Account Details</h3></div>
      <div class="card-body">
        <ul class="info-list">
          <li><span>Full name</span><span><?= htmlspecialchars($me['full_name']) ?></span></li>
          <li><span>Email</span><span><?= htmlspecialchars($me['email']) ?></span></li>
          <li><span>Phone</span><span><?= htmlspecialchars($me['phone'] ?: '—') ?></span></li>
          <li><span>Account created</span><span><?= date('F j, Y', strtotime($me['created_at'])) ?></span></li>
          <li><span>Last login</span><span><?= $me['last_login_at'] ? date('F j, Y · g:i A', strtotime($me['last_login_at'])) : '—' ?></span></li>
          <li><span>Role</span><span>👑 Administrator</span></li>
        </ul>
      </div>
    </div>
  </main>
</div>

<div class="toast-container" id="toastContainer"></div>

<?php if ($flash): ?><script>window.__flash = <?= json_encode($flash) ?>;</script><?php endif; ?>

<script>
(function () {
  'use strict';
  const toastContainer = document.getElementById('toastContainer');
  function showToast(type, msg) {
    const t = document.createElement('div');
    t.className = 'toast toast-' + type;
    t.innerHTML = `<span class="toast-icon">${type === 'success' ? '✅' : '⚠️'}</span><span class="toast-msg">${msg}</span>`;
    toastContainer.appendChild(t);
    setTimeout(() => { t.classList.add('removing'); setTimeout(() => t.remove(), 300); }, 4000);
  }
  if (window.__flash) {
    showToast(window.__flash.type, window.__flash.msg);
    if (window.history.replaceState) window.history.replaceState({}, '', window.location.pathname + window.location.search);
  }

  const toggle = document.getElementById('mobileToggle');
  const sidebar = document.getElementById('sidebar');
  toggle.addEventListener('click', () => sidebar.classList.toggle('open'));
  document.addEventListener('click', (e) => {
    if (window.innerWidth <= 860 && sidebar.classList.contains('open') && !sidebar.contains(e.target) && !toggle.contains(e.target)) sidebar.classList.remove('open');
  });

  // Password strength meter
  const newPw = document.getElementById('newPw');
  const pwMeter = document.getElementById('pwMeter');
  const pwLabel = document.getElementById('pwLabel');
  const confirmPw = document.getElementById('confirmPw');
  const matchHint = document.getElementById('matchHint');
  const pwForm = document.getElementById('pwForm');

  if (newPw) {
    newPw.addEventListener('input', () => {
      const p = newPw.value;
      let score = 0;
      if (p.length >= 8) score++;
      if (/[A-Z]/.test(p)) score++;
      if (/[a-z]/.test(p)) score++;
      if (/[0-9]/.test(p)) score++;
      if (/[^A-Za-z0-9]/.test(p)) score++;
      const pct = (score / 5) * 100;
      pwMeter.style.width = pct + '%';
      const labels = ['Very weak', 'Weak', 'Fair', 'Good', 'Strong', 'Very strong'];
      pwLabel.textContent = p === '' ? 'Use 8+ characters with mixed case, numbers, symbols' : labels[score];
      pwLabel.style.color = score < 2 ? '#ef4444' : score < 4 ? '#f59e0b' : '#10b981';
    });
  }

  if (confirmPw) {
    confirmPw.addEventListener('input', () => {
      if (confirmPw.value === '') { matchHint.style.display = 'none'; return; }
      if (confirmPw.value === newPw.value) {
        matchHint.style.display = 'block';
        matchHint.textContent = '✓ Passwords match';
        matchHint.style.color = '#10b981';
      } else {
        matchHint.style.display = 'block';
        matchHint.textContent = '✗ Passwords do not match';
        matchHint.style.color = '#ef4444';
      }
    });
  }

  if (pwForm) {
    pwForm.addEventListener('submit', (e) => {
      if (newPw.value !== confirmPw.value) {
        e.preventDefault();
        showToast('error', 'Passwords do not match.');
        confirmPw.focus();
      }
    });
  }
})();
</script>
</body>
</html>