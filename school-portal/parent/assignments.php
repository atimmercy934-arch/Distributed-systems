<?php
session_start();
if (($_SESSION['role'] ?? '') !== 'parent') { header('Location: login.php'); exit; }
$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pid = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT DISTINCT a.*, c.name AS class_name, s.full_name AS student FROM assignments a JOIN classes c ON c.id = a.class_id JOIN enrollments e ON e.class_id = c.id AND e.status = 'active' JOIN parent_student ps ON ps.student_id = e.student_id JOIN students s ON s.id = ps.student_id WHERE ps.parent_id = ? ORDER BY a.created_at DESC");
$stmt->execute([$pid]); $list = $stmt->fetchAll();
$name = $_SESSION['user_name']; $initial = strtoupper(substr($name, 0, 1));
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Assignments — Parent</title>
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
  .card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);padding:22px;margin-bottom:16px;transition:all 0.2s}
  .card:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(15,23,42,0.08)}
  .card h3{font-size:17px;font-weight:700;margin-bottom:8px}
  .card .meta{font-size:12.5px;color:var(--muted);margin-bottom:12px}
  .card .meta strong{color:#059669}
  .card p{font-size:14px;color:#334155;line-height:1.6}
  .badge{display:inline-block;padding:3px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#fef3c7;color:#92400e;margin-left:6px}
  .empty{padding:60px 24px;text-align:center;color:var(--muted);background:#fff;border-radius:var(--radius);border:1px solid var(--border)}
  .empty .emoji{font-size:56px;margin-bottom:16px;display:block;opacity:0.5}
  .empty strong{display:block;color:var(--text);margin-bottom:6px;font-size:16px}
  .mobile-toggle{display:none;position:fixed;top:16px;left:16px;z-index:100;width:44px;height:44px;border-radius:12px;background:#fff;border:1px solid var(--border);box-shadow:0 4px 12px rgba(15,23,42,0.1);cursor:pointer;font-size:20px;align-items:center;justify-content:center}
  @media(max-width:860px){.app{grid-template-columns:1fr}.mobile-toggle{display:flex}.sidebar{position:fixed;left:0;top:0;width:260px;transform:translateX(-100%);transition:transform 0.3s}.sidebar.open{transform:translateX(0);box-shadow:4px 0 24px rgba(0,0,0,0.15)}.main{padding:24px 20px}.header{margin-top:44px}.header h1{font-size:22px}}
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
    <a href="assignments.php" class="active"><span class="ico">📝</span> Assignments</a>
    <a href="attendance.php"><span class="ico">✅</span> Attendance</a>
    <div class="nav-label">Account</div>
    <a href="notifications.php"><span class="ico">🔔</span> Notifications</a>
    <a href="profile.php"><span class="ico">⚙️</span> Profile</a>
    <div class="spacer"></div>
    <a href="../logout.php" class="logout"><span class="ico">🚪</span> Sign Out</a>
  </aside>
  <main class="main">
    <div class="header"><div><h1>Assignments</h1><p>Homework for your children</p></div>
      <div class="user-chip"><div class="avatar"><?= htmlspecialchars($initial) ?></div><div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Parent</small></div></div>
    </div>
    <?php if (empty($list)): ?>
      <div class="empty"><span class="emoji">📝</span><strong>No assignments yet</strong><small>Assignments will appear here when teachers post them</small></div>
    <?php else: foreach ($list as $a): ?>
      <div class="card">
        <h3><?= htmlspecialchars($a['title']) ?><?php if ($a['due_date']): ?><span class="badge">Due <?= date('M j', strtotime($a['due_date'])) ?></span><?php endif; ?></h3>
        <div class="meta"><strong><?= htmlspecialchars($a['student']) ?></strong> · <?= htmlspecialchars($a['class_name']) ?> · Posted <?= date('M j, Y', strtotime($a['created_at'])) ?></div>
        <p><?= nl2br(htmlspecialchars($a['description'] ?? '')) ?></p>
      </div>
    <?php endforeach; endif; ?>
  </main>
</div>
<script>
(function(){const t=document.getElementById('mobileToggle'),s=document.getElementById('sidebar');t.addEventListener('click',()=>s.classList.toggle('open'));document.addEventListener('click',(e)=>{if(window.innerWidth<=860&&s.classList.contains('open')&&!s.contains(e.target)&&!t.contains(e.target))s.classList.remove('open')});})();
</script>
</body></html>