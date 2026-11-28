<?php
session_start();
$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$err = $msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $fullName = trim($_POST['full_name'] ?? ''); $email = trim($_POST['email'] ?? ''); $phone = trim($_POST['phone'] ?? ''); $password = $_POST['password'] ?? '';
        if ($fullName === '' || $email === '' || $password === '') throw new Exception('Name, email and password required.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception('Invalid email.');
        if (strlen($password) < 6) throw new Exception('Password must be 6+ characters.');
        $stmt = $pdo->prepare("SELECT id FROM parents WHERE email = ?"); $stmt->execute([$email]);
        if ($stmt->fetch()) throw new Exception('Email already registered.');
        $pdo->prepare("INSERT INTO parents (full_name, email, phone, password_hash) VALUES (?, ?, ?, ?)")
            ->execute([$fullName, $email, $phone ?: null, password_hash($password, PASSWORD_DEFAULT)]);
        $msg = 'Account created. You can now sign in.';
    } catch (Exception $e) { $err = $e->getMessage(); }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Parent Register</title>
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:15px;line-height:1.55;color:#0f172a;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:linear-gradient(135deg,#10b981 0%,#059669 50%,#14b8a6 100%);background-size:200% 200%;animation:bgShift 18s ease infinite;position:relative;overflow-x:hidden}
  @keyframes bgShift{0%,100%{background-position:0% 50%}50%{background-position:100% 50%}}
  .blob{position:absolute;border-radius:50%;filter:blur(80px);opacity:0.5;z-index:0;pointer-events:none}
  .blob-1{width:500px;height:500px;background:#059669;top:-200px;left:-200px;animation:float1 18s ease-in-out infinite}
  .blob-2{width:600px;height:600px;background:#14b8a6;bottom:-250px;right:-250px;animation:float2 22s ease-in-out infinite}
  @keyframes float1{0%,100%{transform:translate(0,0) scale(1)}50%{transform:translate(50px,50px) scale(1.1)}}
  @keyframes float2{0%,100%{transform:translate(0,0) scale(1)}50%{transform:translate(-50px,-30px) scale(1.08)}}
  .card{position:relative;z-index:1;width:100%;max-width:460px;background:rgba(255,255,255,0.97);backdrop-filter:blur(24px) saturate(180%);border:1px solid rgba(255,255,255,0.7);border-radius:28px;padding:48px 40px 40px;box-shadow:0 32px 80px rgba(15,23,42,0.32);animation:cardIn 0.7s cubic-bezier(0.16,1,0.3,1)}
  @keyframes cardIn{from{opacity:0;transform:translateY(24px) scale(0.97)}to{opacity:1;transform:translateY(0) scale(1)}}
  h1{font-size:28px;font-weight:800;letter-spacing:-0.025em;margin-bottom:8px}
  .sub{color:#64748b;font-size:14.5px;margin-bottom:30px}
  .field{margin-bottom:18px}
  .field label{display:block;font-size:13px;font-weight:600;margin-bottom:8px;color:#334155}
  .field input{width:100%;padding:14px 16px;border:2px solid #e2e8f0;border-radius:12px;font-size:14.5px;font-family:inherit;background:#f8fafc;transition:all 0.2s}
  .field input:focus{outline:none;border-color:#10b981;background:#fff;box-shadow:0 0 0 4px rgba(16,185,129,0.14)}
  .btn{width:100%;padding:14px 24px;border:none;border-radius:12px;background:linear-gradient(135deg,#10b981,#059669);color:#fff;font-weight:600;font-size:15px;font-family:inherit;cursor:pointer;transition:all 0.2s;box-shadow:0 8px 20px rgba(16,185,129,0.3)}
  .btn:hover{transform:translateY(-1px);box-shadow:0 12px 28px rgba(16,185,129,0.42)}
  .alert{padding:14px 18px;border-radius:12px;font-size:14px;margin-bottom:20px}
  .success{background:#d1fae5;color:#065f46;border:1px solid #a7f3d0}
  .err{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
  .footer{display:block;text-align:center;margin-top:20px;font-size:13px;color:#64748b;text-decoration:none}
  .footer a{color:#10b981;font-weight:600;text-decoration:none}
  @media (max-width:480px){.card{padding:40px 26px 32px;border-radius:22px}h1{font-size:24px}}
  @media (prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:0.01ms!important;transition-duration:0.01ms!important}}
</style>
</head><body>
<div class="blob blob-1"></div><div class="blob blob-2"></div>
<main class="card">
  <h1>👨‍👩‍👧 Create Account</h1>
  <p class="sub">Sign up to stay connected with your child's teachers</p>
  <?php if ($msg): ?><div class="alert success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert err"><?= htmlspecialchars($err) ?></div><?php endif; ?>
  <form method="post">
    <div class="field"><label>Full Name</label><input name="full_name" required placeholder="Jane Smith"></div>
    <div class="field"><label>Email</label><input type="email" name="email" required placeholder="jane@example.com"></div>
    <div class="field"><label>Phone</label><input name="phone" placeholder="+1 555 0100"></div>
    <div class="field"><label>Password</label><input type="password" name="password" required minlength="6" placeholder="Min 6 characters"></div>
    <button class="btn" type="submit">Create Account</button>
  </form>
  <p class="footer">Already have an account? <a href="login.php">Sign in</a></p>
</main>
</body></html>