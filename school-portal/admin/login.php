<?php
session_start();
$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);

if (($_SESSION['role'] ?? '') === 'admin') { header('Location: dashboard.php'); exit; }

$error = ''; $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? ''); $password = $_POST['password'] ?? '';
    if ($email === '' || $password === '') { $error = 'Please fill in all fields.'; }
    else {
        $stmt = $pdo->prepare("SELECT * FROM admins WHERE email = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$email]); $admin = $stmt->fetch();
        if ($admin && password_verify($password, $admin['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $admin['id']; $_SESSION['user_name'] = $admin['full_name']; $_SESSION['role'] = 'admin';
            $pdo->prepare("UPDATE admins SET last_login_at = NOW() WHERE id = ?")->execute([$admin['id']]);
            header('Location: dashboard.php'); exit;
        }
        usleep(300000);
        $error = 'Invalid email or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Sign In — School Portal</title>
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:15px;line-height:1.55;color:#0f172a;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;overflow-x:hidden;background:linear-gradient(135deg,#4f46e5 0%,#7c3aed 50%,#ec4899 100%);background-size:200% 200%;animation:bgShift 18s ease infinite;position:relative}
  @keyframes bgShift{0%,100%{background-position:0% 50%}50%{background-position:100% 50%}}
  .blob{position:absolute;border-radius:50%;filter:blur(80px);opacity:0.5;z-index:0;pointer-events:none}
  .blob-1{width:500px;height:500px;background:#6366f1;top:-200px;left:-200px;animation:float1 18s ease-in-out infinite}
  .blob-2{width:600px;height:600px;background:#ec4899;bottom:-250px;right:-250px;animation:float2 22s ease-in-out infinite}
  @keyframes float1{0%,100%{transform:translate(0,0) scale(1)}50%{transform:translate(50px,50px) scale(1.1)}}
  @keyframes float2{0%,100%{transform:translate(0,0) scale(1)}50%{transform:translate(-50px,-30px) scale(1.08)}}
  .card{position:relative;z-index:1;width:100%;max-width:440px;background:rgba(255,255,255,0.97);backdrop-filter:blur(24px) saturate(180%);border:1px solid rgba(255,255,255,0.7);border-radius:28px;padding:48px 40px 40px;box-shadow:0 32px 80px rgba(15,23,42,0.32),0 8px 20px rgba(15,23,42,0.12);animation:cardIn 0.7s cubic-bezier(0.16,1,0.3,1)}
  @keyframes cardIn{from{opacity:0;transform:translateY(24px) scale(0.97)}to{opacity:1;transform:translateY(0) scale(1)}}
  .badge{display:inline-flex;align-items:center;gap:8px;padding:8px 16px;border-radius:100px;background:#eef2ff;color:#4f46e5;font-size:12.5px;font-weight:600;margin-bottom:22px}
  .badge-dot{width:8px;height:8px;border-radius:50%;background:#4f46e5;box-shadow:0 0 0 4px rgba(79,70,229,0.18);animation:pulse 2s ease-in-out infinite}
  @keyframes pulse{0%,100%{box-shadow:0 0 0 4px rgba(79,70,229,0.18)}50%{box-shadow:0 0 0 8px rgba(79,70,229,0.08)}}
  h1{font-size:28px;font-weight:800;letter-spacing:-0.025em;margin-bottom:8px;line-height:1.2}
  .sub{color:#64748b;font-size:14.5px;margin-bottom:30px}
  .field{margin-bottom:18px}
  .field label{display:block;font-size:13px;font-weight:600;margin-bottom:8px;color:#334155}
  .field input{width:100%;padding:14px 16px;border:2px solid #e2e8f0;border-radius:12px;font-size:14.5px;font-family:inherit;background:#f8fafc;color:#0f172a;transition:all 0.2s}
  .field input:hover{border-color:#cbd5e1}
  .field input:focus{outline:none;border-color:#4f46e5;background:#fff;box-shadow:0 0 0 4px rgba(79,70,229,0.14)}
  .password-wrap{position:relative}
  .password-wrap input{padding-right:48px}
  .toggle-pw{position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;font-size:18px;padding:4px;border-radius:6px;line-height:1}
  .toggle-pw:hover{background:#f1f5f9}
  .btn{width:100%;padding:14px 24px;border:none;border-radius:12px;background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;font-weight:600;font-size:15px;font-family:inherit;cursor:pointer;transition:all 0.2s;box-shadow:0 8px 20px rgba(79,70,229,0.3);position:relative;overflow:hidden}
  .btn:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 12px 28px rgba(79,70,229,0.42)}
  .btn:disabled{cursor:not-allowed;opacity:0.7}
  .btn .btn-label{display:inline-block}
  .btn.loading .btn-label{visibility:hidden}
  .btn.loading::after{content:'';position:absolute;top:50%;left:50%;width:20px;height:20px;margin:-10px 0 0 -10px;border:2.5px solid rgba(255,255,255,0.35);border-top-color:#fff;border-radius:50%;animation:spin 0.7s linear infinite}
  @keyframes spin{to{transform:rotate(360deg)}}
  .alert{display:flex;align-items:flex-start;gap:12px;padding:14px 16px;border-radius:12px;font-size:14px;margin-bottom:20px;background:#fef2f2;color:#991b1b;border:1px solid #fecaca;animation:shake 0.4s}
  @keyframes shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-6px)}75%{transform:translateX(6px)}}
  .alert-icon{font-size:18px;flex-shrink:0}
  .divider{display:flex;align-items:center;gap:14px;margin:26px 0 20px;color:#94a3b8;font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px}
  .divider::before,.divider::after{content:'';flex:1;height:1px;background:#e2e8f0}
  .register-cta{display:flex;align-items:center;gap:14px;padding:16px 18px;border:2px dashed #c7d2fe;border-radius:14px;background:#f8f9ff;text-decoration:none;transition:all 0.2s;text-align:left}
  .register-cta:hover{border-color:#4f46e5;background:#eef2ff;transform:translateY(-1px);box-shadow:0 8px 20px rgba(79,70,229,0.12)}
  .register-cta .icon{width:44px;height:44px;border-radius:12px;background:linear-gradient(135deg,#4f46e5,#7c3aed);display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0;box-shadow:0 6px 16px rgba(79,70,229,0.3)}
  .register-cta .text{flex:1}
  .register-cta .text strong{display:block;font-size:14px;font-weight:700;color:#0f172a;margin-bottom:2px}
  .register-cta .text small{display:block;font-size:12.5px;color:#64748b;font-weight:400}
  .register-cta .arrow{font-size:20px;color:#4f46e5;font-weight:700;transition:transform 0.2s}
  .register-cta:hover .arrow{transform:translateX(4px)}
  .footer{margin-top:24px;text-align:center;font-size:13px;color:#64748b}
  .footer a{color:#4f46e5;font-weight:600;text-decoration:none}
  .footer a:hover{text-decoration:underline}
  @media (max-width:480px){.card{padding:40px 26px 32px;border-radius:22px}h1{font-size:24px}.sub{font-size:13.5px;margin-bottom:24px}.register-cta{padding:14px 16px}.register-cta .icon{width:40px;height:40px;font-size:18px}}
  @media (prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:0.01ms!important;transition-duration:0.01ms!important}}
</style>
</head>
<body>
<div class="blob blob-1"></div>
<div class="blob blob-2"></div>
<main class="card">
  <div class="badge"><span class="badge-dot"></span>Administrator Access</div>
  <h1>Welcome back</h1>
  <p class="sub">Sign in to manage your school portal</p>
  <?php if ($error): ?><div class="alert"><span class="alert-icon">⚠️</span><span><?= htmlspecialchars($error) ?></span></div><?php endif; ?>
  <form method="post" id="loginForm" novalidate>
    <div class="field">
      <label for="email">Email Address</label>
      <input type="email" id="email" name="email" placeholder="admin@school.edu" value="<?= htmlspecialchars($email) ?>" autocomplete="email" required autofocus>
    </div>
    <div class="field">
      <label for="password">Password</label>
      <div class="password-wrap">
        <input type="password" id="password" name="password" placeholder="••••••••" autocomplete="current-password" required>
        <button type="button" class="toggle-pw" id="togglePw" aria-label="Show password">👁️</button>
      </div>
    </div>
    <button class="btn" type="submit" id="submitBtn"><span class="btn-label">Sign In</span></button>
  </form>

  <div class="divider">New to the portal?</div>

  <a href="register.php" class="register-cta">
    <div class="icon">✨</div>
    <div class="text">
      <strong>Create an admin account</strong>
      <small>Requires the school's invite code</small>
    </div>
    <span class="arrow">→</span>
  </a>

  <p class="footer"><a href="../index.php">← Back to home</a></p>
</main>
<script>
(function(){
  'use strict';
  const togglePw = document.getElementById('togglePw');
  const passwordInput = document.getElementById('password');
  togglePw.addEventListener('click', () => {
    const isP = passwordInput.type === 'password';
    passwordInput.type = isP ? 'text' : 'password';
    togglePw.textContent = isP ? '🙈' : '👁️';
    passwordInput.focus();
  });
  const form = document.getElementById('loginForm');
  const submitBtn = document.getElementById('submitBtn');
  form.addEventListener('submit', (e) => {
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(document.getElementById('email').value)) {
      e.preventDefault(); document.getElementById('email').focus(); return;
    }
    if (!passwordInput.value) { e.preventDefault(); passwordInput.focus(); return; }
    submitBtn.classList.add('loading'); submitBtn.disabled = true;
  });
  window.addEventListener('pageshow', () => { submitBtn.classList.remove('loading'); submitBtn.disabled = false; });
})();
</script>
</body>
</html>