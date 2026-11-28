<?php
session_start();
if (($_SESSION['role'] ?? '') !== 'parent') { header('Location: login.php'); exit; }
$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pid = $_SESSION['user_id'];
$msg = $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $stmt = $pdo->prepare("SELECT * FROM parents WHERE id = ?"); $stmt->execute([$pid]); $p = $stmt->fetch();
    if ($action === 'profile') {
        try {
            $fullName = trim($_POST['full_name'] ?? ''); $email = trim($_POST['email'] ?? ''); $phone = trim($_POST['phone'] ?? ''); $lang = $_POST['preferred_lang'] ?? 'en';
            if ($fullName === '' || $email === '') throw new Exception('Name and email required.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception('Invalid email.');
            $check = $pdo->prepare("SELECT id FROM parents WHERE email = ? AND id != ?"); $check->execute([$email, $pid]);
            if ($check->fetch()) throw new Exception('Email already in use.');
            $pdo->prepare("UPDATE parents SET full_name = ?, email = ?, phone = ?, preferred_lang = ? WHERE id = ?")->execute([$fullName, $email, $phone ?: null, $lang, $pid]);
            $_SESSION['user_name'] = $fullName;
            $msg = 'Profile updated successfully.';
        } catch (Exception $e) { $err = $e->getMessage(); }
    } elseif ($action === 'password') {
        if (!password_verify($_POST['current'] ?? '', $p['password_hash'])) $err = 'Current password is incorrect.';
        elseif (strlen($_POST['new'] ?? '') < 6) $err = 'New password must be at least 6 characters.';
        elseif ($_POST['new'] !== ($_POST['confirm'] ?? '')) $err = 'Passwords do not match.';
        else {
            $pdo->prepare("UPDATE parents SET password_hash = ? WHERE id = ?")->execute([password_hash($_POST['new'], PASSWORD_DEFAULT), $pid]);
            $msg = 'Password changed successfully.';
        }
    }
}
$stmt = $pdo->prepare("SELECT full_name, email, phone, preferred_lang, created_at, last_login_at FROM parents WHERE id = ?"); $stmt->execute([$pid]); $me = $stmt->fetch();
$name = $_SESSION['user_name']; $initial = strtoupper(substr($name, 0, 1));
$langLabels = ['en' => '🇬🇧 English', 'fr' => '🇫🇷 French', 'es' => '🇪🇸 Spanish', 'sw' => '🇰🇪 Swahili'];
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Profile — Parent</title>
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  :root{--primary:#10b981;--bg:#f8fafc;--text:#0f172a;--muted:#64748b;--border:#e2e8f0;--radius:16px}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:15px;line-height:1.5;background:var(--bg);color:var(--text);-webkit-font-smoothing:antialiased}
  .app{display:grid;grid-template-columns:260px 1fr;min-height:100vh}
  .sidebar{background:linear-gradient(180deg,#064e3b 0%,#065f46 55%,#064e3b 100%);color:#d1fae5;padding:28px 18px;display:flex;flex-direction:column;gap:4px;position:sticky;top:0;height:100vh;overflow-y:auto;z-index:10}
  .sidebar::-webkit-scrollbar{width:6px}.sidebar::-webkit-scrollbar-thumb{background:rgba(255,255,255,0.15);border-radius:3px}
  .brand{display:flex;align-items:center;gap:12px;padding:0 10px 22px;margin-bottom:12px;border-bottom:1px solid rgba(255,255,255,0.1)}
  .brand-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#10b981,#059669);font-size:22px;box-shadow:0 8px 20px rgba(16,185,129,0.4);flex-shrink:0}
  .brand-text{display:flex;flex-direction:column;line-height:1.2}.brand-text span{font-size:16px;font-weight:700;color:#fff}.brand-text small{font-size:10.5px;color:#6ee7b7;font-weight:500;letter-spacing:0.6px;text-transform:uppercase}
  .nav-label{font-size:10.5px;font-weight:700;color:#6ee7b7;text-transform:uppercase;letter-spacing:1px;padding:16px 12px 6px}
  .sidebar a{display:flex;align-items:center;gap:12px;color:#a7f3d0;text-decoration:none;padding:10px 12px;border-radius:10px;font-size:14px;font-weight:500;transition:all 0.2s}
  .sidebar a .ico{font-size:16px;width:20px;text-align:center;flex-shrink:0}
  .sidebar a:hover{background:rgba(255,255,255,0.08);color:#fff;transform:translateX(2px)}
  .sidebar a.active{background:linear-gradient(135deg,#10b981,#059669);color:#fff;font-weight:600;box-shadow:0 8px 20px rgba(16,185,129,0.4)}
  .sidebar .spacer{flex:1}.sidebar a.logout{background:rgba(239,68,68,0.12);color:#fca5a5;margin-top:8px}.sidebar a.logout:hover{background:rgba(239,68,68,0.25);color:#fff}
  .main{padding:32px 40px 60px;max-width:1400px;width:100%}
  .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:32px;flex-wrap:wrap;gap:16px}
  .header h1{font-size:28px;font-weight:800;letter-spacing:-0.025em;margin-bottom:4px}
  .header p{color:var(--muted);font-size:14px}
  .user-chip{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--border);padding:6px 16px 6px 6px;border-radius:100px;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .user-chip .avatar{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#10b981,#059669);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
  .user-chip .info{font-size:13px;line-height:1.3}.user-chip .info strong{display:block;font-weight:600}.user-chip .info small{color:var(--muted);font-size:11px}
  .hero{background:linear-gradient(135deg,#10b981,#059669);border-radius:20px;padding:32px;color:#fff;margin-bottom:24px;position:relative;overflow:hidden;box-shadow:0 16px 40px rgba(16,185,129,0.35)}
  .hero::before{content:'';position:absolute;width:300px;height:300px;border-radius:50%;background:rgba(255,255,255,0.08);top:-100px;right:-100px}
  .hero-content{display:flex;align-items:center;gap:24px;position:relative;z-index:1;flex-wrap:wrap}
  .hero-avatar{width:96px;height:96px;border-radius:24px;background:rgba(255,255,255,0.2);backdrop-filter:blur(10px);font-size:44px;font-weight:800;display:flex;align-items:center;justify-content:center;border:2px solid rgba(255,255,255,0.3);flex-shrink:0}
  .hero-info h2{font-size:26px;font-weight:800;margin-bottom:4px;letter-spacing:-0.02em}
  .hero-info p{font-size:14px;opacity:0.85;margin-bottom:12px}
  .hero-badges{display:flex;gap:8px;flex-wrap:wrap}
  .hero-badge{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;background:rgba(255,255,255,0.15);border:1px solid rgba(255,255,255,0.2);border-radius:100px;font-size:12.5px;font-weight:600}
  .grid{display:grid;grid-template-columns:1fr 1fr;gap:24px}
  .card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden;margin-bottom:20px}
  .card-header{padding:18px 22px;border-bottom:1px solid var(--border)}
  .card-header h3{font-size:15px;font-weight:700}
  .card-body{padding:22px}
  .field{margin-bottom:16px}
  .field label{display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:#334155}
  .field label .req{color:#ef4444}
  .field input,.field select{width:100%;padding:11px 14px;border:2px solid var(--border);border-radius:10px;font-size:14px;font-family:inherit;background:#f8fafc;transition:all 0.2s}
  .field input:focus,.field select:focus{outline:none;border-color:var(--primary);background:#fff;box-shadow:0 0 0 4px rgba(16,185,129,0.12)}
  .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:12px 22px;border:none;border-radius:10px;background:linear-gradient(135deg,#10b981,#059669);color:#fff;font-weight:600;font-size:14px;font-family:inherit;cursor:pointer;transition:all 0.2s;box-shadow:0 4px 12px rgba(16,185,129,0.25)}
  .btn:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(16,185,129,0.35)}
  .info-list{list-style:none}
  .info-list li{display:flex;justify-content:space-between;padding:12px 0;border-bottom:1px solid var(--border);font-size:14px}
  .info-list li:last-child{border-bottom:none}
  .info-list li span:first-child{color:var(--muted);font-weight:500}
  .info-list li span:last-child{font-weight:600;text-align:right}
  .alert{padding:14px 18px;border-radius:12px;font-size:14px;margin-bottom:20px}
  .alert-success{background:#d1fae5;color:#065f46;border:1px solid #a7f3d0}
  .alert-error{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
  .pw-meter{height:6px;background:#e2e8f0;border-radius:100px;overflow:hidden;margin-top:8px}
  .pw-meter-fill{height:100%;width:0;background:linear-gradient(90deg,#ef4444,#f59e0b,#10b981);border-radius:100px;transition:width 0.3s}
  .mobile-toggle{display:none;position:fixed;top:16px;left:16px;z-index:100;width:44px;height:44px;border-radius:12px;background:#fff;border:1px solid var(--border);box-shadow:0 4px 12px rgba(15,23,42,0.1);cursor:pointer;font-size:20px;align-items:center;justify-content:center}
  @media(max-width:900px){.grid{grid-template-columns:1fr}}
  @media(max-width:860px){.app{grid-template-columns:1fr}.mobile-toggle{display:flex}.sidebar{position:fixed;left:0;top:0;width:260px;transform:translateX(-100%);transition:transform 0.3s}.sidebar.open{transform:translateX(0);box-shadow:4px 0 24px rgba(0,0,0,0.15)}.main{padding:24px 20px}.header{margin-top:44px}.header h1{font-size:22px}.hero{padding:24px}.hero-info h2{font-size:22px}.hero-avatar{width:80px;height:80px;font-size:36px}}
  @media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:0.01ms!important;transition-duration:0.01ms!important}}
</style>
</head><body>
<button class="mobile-toggle" id="mobileToggle">☰</button>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand"><div class="brand-icon">👨‍👩‍👧</div><div class="brand-text"><span>School Portal</span><small>Parent</small></div></div>
    <div class="nav-label">Overview</div>
    <a href="dashboard.php"><span class="ico">📊</span> Dashboard</a>
    <a href="children.php"><span class="ico">🧑‍🎓</span> My Children</a>
    <div class="nav-label">Stay Connected</div>
    <a href="conversations.php"><span class="ico">💬</span> Messages</a>
    <a href="announcements.php"><span class="ico">📢</span> Announcements</a>
    <a href="assignments.php"><span class="ico">📝</span> Assignments</a>
    <a href="attendance.php"><span class="ico">✅</span> Attendance</a>
    <div class="nav-label">Account</div>
    <a href="notifications.php"><span class="ico">🔔</span> Notifications</a>
    <a href="profile.php" class="active"><span class="ico">⚙️</span> Profile</a>
    <div class="spacer"></div>
    <a href="../logout.php" class="logout"><span class="ico">🚪</span> Sign Out</a>
  </aside>
  <main class="main">
    <div class="header"><div><h1>My Profile</h1><p>Manage your account settings</p></div>
      <div class="user-chip"><div class="avatar"><?= htmlspecialchars($initial) ?></div><div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Parent</small></div></div>
    </div>
    <div class="hero">
      <div class="hero-content">
        <div class="hero-avatar"><?= htmlspecialchars($initial) ?></div>
        <div class="hero-info">
          <h2><?= htmlspecialchars($me['full_name']) ?></h2>
          <p><?= htmlspecialchars($me['email']) ?></p>
          <div class="hero-badges">
            <span class="hero-badge">👨‍👩‍👧 Parent</span>
            <span class="hero-badge">🌐 <?= $langLabels[$me['preferred_lang']] ?? 'English' ?></span>
            <span class="hero-badge">📅 Member since <?= date('M Y', strtotime($me['created_at'])) ?></span>
          </div>
        </div>
      </div>
    </div>
    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-error"><?= htmlspecialchars($err) ?></div><?php endif; ?>
    <div class="grid">
      <div>
        <div class="card">
          <div class="card-header"><h3>Profile Information</h3></div>
          <div class="card-body">
            <form method="post">
              <input type="hidden" name="action" value="profile">
              <div class="field"><label>Full Name <span class="req">*</span></label><input type="text" name="full_name" required value="<?= htmlspecialchars($me['full_name']) ?>"></div>
              <div class="field"><label>Email <span class="req">*</span></label><input type="email" name="email" required value="<?= htmlspecialchars($me['email']) ?>"></div>
              <div class="field"><label>Phone</label><input type="text" name="phone" value="<?= htmlspecialchars($me['phone'] ?? '') ?>"></div>
              <div class="field"><label>Preferred Language</label><select name="preferred_lang">
                <?php foreach ($langLabels as $code => $label): ?><option value="<?= $code ?>" <?= $me['preferred_lang'] === $code ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
              </select></div>
              <button class="btn" type="submit">💾 Save Changes</button>
            </form>
          </div>
        </div>
        <div class="card">
          <div class="card-header"><h3>Change Password</h3></div>
          <div class="card-body">
            <form method="post" id="pwForm">
              <input type="hidden" name="action" value="password">
              <div class="field"><label>Current Password <span class="req">*</span></label><input type="password" name="current" required></div>
              <div class="field"><label>New Password <span class="req">*</span></label><input type="password" name="new" id="newPw" required minlength="6"><div class="pw-meter"><div class="pw-meter-fill" id="pwMeter"></div></div></div>
              <div class="field"><label>Confirm New Password <span class="req">*</span></label><input type="password" name="confirm" id="confirmPw" required><small id="matchHint" style="display:none;color:#10b981;margin-top:5px;display:block">✓ Match</small></div>
              <button class="btn" type="submit">🔒 Update Password</button>
            </form>
          </div>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><h3>Account Details</h3></div>
        <div class="card-body">
          <ul class="info-list">
            <li><span>Full name</span><span><?= htmlspecialchars($me['full_name']) ?></span></li>
            <li><span>Email</span><span><?= htmlspecialchars($me['email']) ?></span></li>
            <li><span>Phone</span><span><?= htmlspecialchars($me['phone'] ?: '—') ?></span></li>
            <li><span>Language</span><span><?= $langLabels[$me['preferred_lang']] ?? 'English' ?></span></li>
            <li><span>Created</span><span><?= date('F j, Y', strtotime($me['created_at'])) ?></span></li>
            <li><span>Last login</span><span><?= $me['last_login_at'] ? date('M j, Y · g:i A', strtotime($me['last_login_at'])) : '—' ?></span></li>
            <li><span>Role</span><span>👨‍👩‍👧 Parent</span></li>
          </ul>
        </div>
      </div>
    </div>
  </main>
</div>
<script>
(function(){
  const newPw=document.getElementById('newPw'),pwMeter=document.getElementById('pwMeter'),confirmPw=document.getElementById('confirmPw'),matchHint=document.getElementById('matchHint'),pwForm=document.getElementById('pwForm');
  if(newPw){newPw.addEventListener('input',()=>{const p=newPw.value;let s=0;if(p.length>=8)s++;if(/[A-Z]/.test(p))s++;if(/[a-z]/.test(p))s++;if(/[0-9]/.test(p))s++;if(/[^A-Za-z0-9]/.test(p))s++;pwMeter.style.width=((s/5)*100)+'%';});}
  if(confirmPw){confirmPw.addEventListener('input',()=>{if(confirmPw.value===''){matchHint.style.display='none';return;}matchHint.style.display='block';if(confirmPw.value===newPw.value){matchHint.textContent='✓ Passwords match';matchHint.style.color='#10b981';}else{matchHint.textContent='✗ Passwords do not match';matchHint.style.color='#ef4444';}});}
  if(pwForm){pwForm.addEventListener('submit',(e)=>{if(newPw.value!==confirmPw.value){e.preventDefault();alert('Passwords do not match');}});}
  const t=document.getElementById('mobileToggle'),s=document.getElementById('sidebar');t.addEventListener('click',()=>s.classList.toggle('open'));document.addEventListener('click',(e)=>{if(window.innerWidth<=860&&s.classList.contains('open')&&!s.contains(e.target)&&!t.contains(e.target))s.classList.remove('open')});
})();
</script>
</body></html>