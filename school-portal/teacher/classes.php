<?php
session_start();
if (($_SESSION['role'] ?? '') !== 'teacher') { header('Location: login.php'); exit; }
$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$tid = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT c.id, c.name, c.academic_year, ct.subject, ct.is_homeroom, (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = c.id AND e.status = 'active') AS student_count FROM classes c JOIN class_teachers ct ON ct.class_id = c.id WHERE ct.teacher_id = ? ORDER BY c.name");
$stmt->execute([$tid]); $classes = $stmt->fetchAll();
$name = $_SESSION['user_name'];
$initial = strtoupper(substr($name, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Classes — Teacher</title>
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  :root{--primary:#0ea5e9;--bg:#f8fafc;--text:#0f172a;--muted:#64748b;--border:#e2e8f0;--radius:16px}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:15px;line-height:1.5;background:var(--bg);color:var(--text);-webkit-font-smoothing:antialiased}
  .app{display:grid;grid-template-columns:260px 1fr;min-height:100vh}
  .sidebar{background:linear-gradient(180deg,#082f49 0%,#0c4a6e 55%,#082f49 100%);color:#e0f2fe;padding:28px 18px;display:flex;flex-direction:column;gap:4px;position:sticky;top:0;height:100vh;overflow-y:auto;z-index:10}
  .sidebar::-webkit-scrollbar{width:6px}.sidebar::-webkit-scrollbar-thumb{background:rgba(255,255,255,0.15);border-radius:3px}
  .brand{display:flex;align-items:center;gap:12px;padding:0 10px 22px;margin-bottom:12px;border-bottom:1px solid rgba(255,255,255,0.1)}
  .brand-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#0ea5e9,#06b6d4);font-size:22px;box-shadow:0 8px 20px rgba(14,165,233,0.4);flex-shrink:0}
  .brand-text{display:flex;flex-direction:column;line-height:1.2}
  .brand-text span{font-size:16px;font-weight:700;color:#fff}
  .brand-text small{font-size:10.5px;color:#7dd3fc;font-weight:500;letter-spacing:0.6px;text-transform:uppercase}
  .nav-label{font-size:10.5px;font-weight:700;color:#7dd3fc;text-transform:uppercase;letter-spacing:1px;padding:16px 12px 6px}
  .sidebar a{display:flex;align-items:center;gap:12px;color:#bae6fd;text-decoration:none;padding:10px 12px;border-radius:10px;font-size:14px;font-weight:500;transition:all 0.2s}
  .sidebar a .ico{font-size:16px;width:20px;text-align:center;flex-shrink:0}
  .sidebar a:hover{background:rgba(255,255,255,0.08);color:#fff;transform:translateX(2px)}
  .sidebar a.active{background:linear-gradient(135deg,#0ea5e9,#06b6d4);color:#fff;font-weight:600;box-shadow:0 8px 20px rgba(14,165,233,0.4)}
  .sidebar .spacer{flex:1}.sidebar a.logout{background:rgba(239,68,68,0.12);color:#fca5a5;margin-top:8px}.sidebar a.logout:hover{background:rgba(239,68,68,0.25);color:#fff}
  .main{padding:32px 40px 60px;max-width:1400px;width:100%}
  .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:32px;flex-wrap:wrap;gap:16px}
  .header h1{font-size:28px;font-weight:800;letter-spacing:-0.025em;margin-bottom:4px}
  .header p{color:var(--muted);font-size:14px}
  .user-chip{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--border);padding:6px 16px 6px 6px;border-radius:100px;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .user-chip .avatar{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#0ea5e9,#06b6d4);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
  .user-chip .info{font-size:13px;line-height:1.3}.user-chip .info strong{display:block;font-weight:600}.user-chip .info small{color:var(--muted);font-size:11px}
  .grid{display:grid;grid-template-columns:repeat(3,1fr);gap:20px}
  .card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden;transition:all 0.25s}
  .card:hover{transform:translateY(-4px);box-shadow:0 16px 36px rgba(15,23,42,0.1)}
  .card-body{padding:24px}
  .card-body h3{font-size:18px;font-weight:700;margin-bottom:6px;letter-spacing:-0.01em}
  .card-body .year{font-size:13px;color:var(--muted);margin-bottom:14px}
  .badges{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:16px}
  .badge{display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:600}
  .badge-amber{background:#fef3c7;color:#92400e}
  .badge-blue{background:#dbeafe;color:#1e40af}
  .students{display:flex;align-items:center;gap:8px;color:var(--muted);font-size:14px;margin-bottom:16px;font-weight:500}
  .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:11px 20px;border:none;border-radius:10px;background:linear-gradient(135deg,#0ea5e9,#06b6d4);color:#fff;font-weight:600;font-size:14px;font-family:inherit;cursor:pointer;transition:all 0.2s;box-shadow:0 4px 12px rgba(14,165,233,0.25);text-decoration:none}
  .btn:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(14,165,233,0.35)}
  .empty-card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);padding:60px 24px;text-align:center;color:var(--muted)}
  .empty-card .emoji{font-size:56px;margin-bottom:16px;display:block;opacity:0.5}
  .empty-card strong{display:block;color:var(--text);margin-bottom:6px;font-size:16px}
  .empty-card small{font-size:13.5px}
  .mobile-toggle{display:none;position:fixed;top:16px;left:16px;z-index:100;width:44px;height:44px;border-radius:12px;background:#fff;border:1px solid var(--border);box-shadow:0 4px 12px rgba(15,23,42,0.1);cursor:pointer;font-size:20px;align-items:center;justify-content:center}
  @media(max-width:1100px){.grid{grid-template-columns:repeat(2,1fr)}}
  @media(max-width:860px){.app{grid-template-columns:1fr}.mobile-toggle{display:flex}.sidebar{position:fixed;left:0;top:0;width:260px;transform:translateX(-100%);transition:transform 0.3s}.sidebar.open{transform:translateX(0);box-shadow:4px 0 24px rgba(0,0,0,0.15)}.main{padding:24px 20px}.header{margin-top:44px}.header h1{font-size:22px}.grid{grid-template-columns:1fr}}
  @media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:0.01ms!important;transition-duration:0.01ms!important}}
</style>
</head>
<body>
<button class="mobile-toggle" id="mobileToggle">☰</button>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand"><div class="brand-icon">🍎</div><div class="brand-text"><span>School Portal</span><small>Teacher</small></div></div>
    <div class="nav-label">Overview</div>
    <a href="dashboard.php"><span class="ico">📊</span> Dashboard</a>
    <a href="classes.php" class="active"><span class="ico">🏫</span> My Classes</a>
    <div class="nav-label">Engage</div>
    <a href="conversations.php"><span class="ico">💬</span> Messages</a>
    <a href="announcements.php"><span class="ico">📢</span> Announcements</a>
    <a href="assignments.php"><span class="ico">📝</span> Assignments</a>
    <a href="attendance.php"><span class="ico">✅</span> Attendance</a>
    <div class="nav-label">Account</div>
    <a href="notifications.php"><span class="ico">🔔</span> Notifications</a>
    <a href="profile.php"><span class="ico">⚙️</span> Profile</a>
    <div class="spacer"></div>
    <a href="../logout.php" class="logout"><span class="ico">🚪</span> Sign Out</a>
  </aside>
  <main class="main">
    <div class="header">
      <div><h1>My Classes</h1><p>Your assigned classrooms and subjects</p></div>
      <div class="user-chip"><div class="avatar"><?= htmlspecialchars($initial) ?></div><div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Teacher</small></div></div>
    </div>
    <?php if (empty($classes)): ?>
      <div class="empty-card"><span class="emoji">🏫</span><strong>No classes assigned</strong><small>Ask your administrator to assign you to classes</small></div>
    <?php else: ?>
      <div class="grid">
        <?php foreach ($classes as $c): ?>
          <div class="card">
            <div class="card-body">
              <h3><?= htmlspecialchars($c['name']) ?></h3>
              <p class="year"><?= htmlspecialchars($c['academic_year']) ?></p>
              <div class="badges">
                <span class="badge <?= $c['is_homeroom'] ? 'badge-amber' : 'badge-blue' ?>"><?= $c['is_homeroom'] ? '🏠 Homeroom' : 'Subject' ?></span>
                <?php if ($c['subject']): ?><span class="badge badge-blue"><?= htmlspecialchars($c['subject']) ?></span><?php endif; ?>
              </div>
              <div class="students">👥 <?= (int)$c['student_count'] ?> students</div>
              <a href="student_view.php?class_id=<?= (int)$c['id'] ?>" class="btn">View Students →</a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</div>
<script>
(function(){
  const t = document.getElementById('mobileToggle'), s = document.getElementById('sidebar');
  t.addEventListener('click', () => s.classList.toggle('open'));
  document.addEventListener('click', (e) => { if (window.innerWidth <= 860 && s.classList.contains('open') && !s.contains(e.target) && !t.contains(e.target)) s.classList.remove('open'); });
})();
</script>
</body>
</html>