<?php
session_start();
if (($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }

$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);

$stats = [
    'teachers' => (int) $pdo->query("SELECT COUNT(*) FROM teachers WHERE is_active=1")->fetchColumn(),
    'parents'  => (int) $pdo->query("SELECT COUNT(*) FROM parents WHERE is_active=1")->fetchColumn(),
    'students' => (int) $pdo->query("SELECT COUNT(*) FROM students WHERE is_active=1")->fetchColumn(),
    'classes'  => (int) $pdo->query("SELECT COUNT(*) FROM classes")->fetchColumn(),
    'messages' => (int) $pdo->query("SELECT COUNT(*) FROM messages")->fetchColumn(),
    'announce' => (int) $pdo->query("SELECT COUNT(*) FROM announcements")->fetchColumn(),
    'links'    => (int) $pdo->query("SELECT COUNT(*) FROM parent_student")->fetchColumn(),
    'enrolls'  => (int) $pdo->query("SELECT COUNT(*) FROM enrollments WHERE status='active'")->fetchColumn(),
    'grades'   => (int) $pdo->query("SELECT COUNT(*) FROM grades")->fetchColumn(),
];

$recentTeachers = $pdo->query("SELECT id, full_name, email, created_at FROM teachers ORDER BY created_at DESC LIMIT 5")->fetchAll();
$recentStudents = $pdo->query("
    SELECT s.id, s.full_name, s.admission_no, s.created_at,
      (SELECT c.name FROM enrollments e JOIN classes c ON c.id=e.class_id
       WHERE e.student_id=s.id AND e.status='active' LIMIT 1) AS class_name
    FROM students s WHERE s.is_active=1 ORDER BY s.created_at DESC LIMIT 5
")->fetchAll();
$recentActivity = $pdo->query("
    (SELECT 'message' AS kind, m.body AS detail, m.created_at AS at, m.sender_type AS actor
     FROM messages m ORDER BY m.created_at DESC LIMIT 8)
    UNION ALL
    (SELECT 'announcement', a.title, a.published_at, 'teacher'
     FROM announcements a ORDER BY a.published_at DESC LIMIT 8)
    ORDER BY at DESC LIMIT 10
")->fetchAll();

$name = $_SESSION['user_name'];
$firstName = explode(' ', $name)[0];
$initial = strtoupper(substr($name, 0, 1));
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard — Admin</title>
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  :root{--primary:#4f46e5;--bg:#f8fafc;--text:#0f172a;--muted:#64748b;--border:#e2e8f0;--radius:16px}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:15px;line-height:1.5;background:var(--bg);color:var(--text);-webkit-font-smoothing:antialiased}
  .app{display:grid;grid-template-columns:260px 1fr;min-height:100vh}
  .sidebar{background:linear-gradient(180deg,#1e1b4b 0%,#312e81 55%,#1e1b4b 100%);color:#e0e7ff;padding:28px 18px;display:flex;flex-direction:column;gap:4px;position:sticky;top:0;height:100vh;overflow-y:auto;z-index:10}
  .sidebar::-webkit-scrollbar{width:6px}.sidebar::-webkit-scrollbar-thumb{background:rgba(255,255,255,0.15);border-radius:3px}
  .brand{display:flex;align-items:center;gap:12px;padding:0 10px 22px;margin-bottom:12px;border-bottom:1px solid rgba(255,255,255,0.1)}
  .brand-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#6366f1,#8b5cf6);font-size:22px;box-shadow:0 8px 20px rgba(99,102,241,0.4);flex-shrink:0}
  .brand-text{display:flex;flex-direction:column;line-height:1.2}
  .brand-text span{font-size:16px;font-weight:700;color:#fff}
  .brand-text small{font-size:10.5px;color:#a5b4fc;font-weight:500;letter-spacing:0.6px;text-transform:uppercase}
  .nav-label{font-size:10.5px;font-weight:700;color:#818cf8;text-transform:uppercase;letter-spacing:1px;padding:16px 12px 6px}
  .sidebar a{display:flex;align-items:center;gap:12px;color:#c7d2fe;text-decoration:none;padding:10px 12px;border-radius:10px;font-size:14px;font-weight:500;transition:all 0.2s}
  .sidebar a .ico{font-size:16px;width:20px;text-align:center;flex-shrink:0}
  .sidebar a:hover{background:rgba(255,255,255,0.08);color:#fff;transform:translateX(2px)}
  .sidebar a.active{background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;font-weight:600;box-shadow:0 8px 20px rgba(79,70,229,0.4)}
  .sidebar .spacer{flex:1}
  .sidebar a.logout{background:rgba(239,68,68,0.12);color:#fca5a5;margin-top:8px}
  .sidebar a.logout:hover{background:rgba(239,68,68,0.25);color:#fff}

  .main{padding:32px 40px 60px;max-width:1400px;width:100%}
  .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:28px;flex-wrap:wrap;gap:16px}
  .header h1{font-size:28px;font-weight:800;letter-spacing:-0.025em;margin-bottom:4px}
  .header p{color:var(--muted);font-size:14px}
  .user-chip{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--border);padding:6px 16px 6px 6px;border-radius:100px;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .user-chip .avatar{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#4f46e5,#7c3aed);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
  .user-chip .info{font-size:13px;line-height:1.3}
  .user-chip .info strong{display:block;font-weight:600}
  .user-chip .info small{color:var(--muted);font-size:11px}

  .grid{display:grid;gap:20px}
  .grid-4{grid-template-columns:repeat(4,1fr)}
  .grid-2{grid-template-columns:2fr 1fr}

  .stat{background:#fff;border-radius:var(--radius);padding:22px;border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);transition:all 0.25s cubic-bezier(0.4,0,0.2,1);position:relative;overflow:hidden;animation:cardIn 0.5s cubic-bezier(0.16,1,0.3,1) backwards}
  .stat:nth-child(1){animation-delay:0.05s}.stat:nth-child(2){animation-delay:0.1s}.stat:nth-child(3){animation-delay:0.15s}.stat:nth-child(4){animation-delay:0.2s}
  @keyframes cardIn{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
  .stat::before{content:'';position:absolute;top:0;left:0;right:0;height:4px;background:var(--tint)}
  .stat:hover{transform:translateY(-3px);box-shadow:0 12px 28px rgba(15,23,42,0.1)}
  .stat .label{font-size:11.5px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;display:flex;align-items:center;gap:8px;margin-bottom:12px}
  .stat .label .ico{width:32px;height:32px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--tint-bg);font-size:16px}
  .stat .value{font-size:36px;font-weight:800;letter-spacing:-0.03em;line-height:1;font-variant-numeric:tabular-nums}
  .stat .meta{font-size:12.5px;color:var(--muted);margin-top:8px}
  .stat.purple{--tint:linear-gradient(90deg,#4f46e5,#7c3aed);--tint-bg:#eef2ff}
  .stat.blue{--tint:linear-gradient(90deg,#0ea5e9,#06b6d4);--tint-bg:#e0f2fe}
  .stat.green{--tint:linear-gradient(90deg,#10b981,#059669);--tint-bg:#d1fae5}
  .stat.amber{--tint:linear-gradient(90deg,#f59e0b,#f97316);--tint-bg:#fef3c7}
  .stat.pink{--tint:linear-gradient(90deg,#ec4899,#f43f5e);--tint-bg:#fce7f3}
  .stat.teal{--tint:linear-gradient(90deg,#14b8a6,#06b6d4);--tint-bg:#ccfbf1}
  .stat.rose{--tint:linear-gradient(90deg,#f43f5e,#e11d48);--tint-bg:#ffe4e6}

  .card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden}
  .card-header{padding:18px 22px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;gap:12px}
  .card-header h3{font-size:15px;font-weight:700;letter-spacing:-0.01em}
  .card-header a{font-size:13px;color:var(--primary);font-weight:600;text-decoration:none;white-space:nowrap}
  .card-header a:hover{text-decoration:underline}

  .list-item{display:flex;align-items:center;gap:14px;padding:14px 22px;border-bottom:1px solid var(--border);transition:background 0.15s;text-decoration:none;color:inherit}
  .list-item:last-child{border-bottom:none}
  .list-item:hover{background:#f8fafc}
  .list-item .avatar{width:40px;height:40px;border-radius:10px;flex-shrink:0;background:linear-gradient(135deg,#eef2ff,#ddd6fe);color:#4f46e5;font-weight:700;font-size:15px;display:flex;align-items:center;justify-content:center}
  .list-item .info{flex:1;min-width:0}
  .list-item .info strong{display:block;font-size:14px;font-weight:600;margin-bottom:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .list-item .info small{color:var(--muted);font-size:12px;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .list-item .time{font-size:12px;color:var(--muted);white-space:nowrap;flex-shrink:0}

  .actions{padding:16px 18px;display:grid;grid-template-columns:1fr 1fr;gap:10px}
  .action-btn{display:flex;align-items:center;gap:10px;padding:14px;border-radius:12px;text-decoration:none;color:var(--text);font-weight:600;font-size:13.5px;transition:all 0.2s cubic-bezier(0.4,0,0.2,1);border:1px solid transparent;line-height:1.2}
  .action-btn:hover{transform:translateY(-2px);box-shadow:0 6px 16px rgba(15,23,42,0.08)}
  .action-btn .action-emoji{font-size:22px;flex-shrink:0}
  .a1{background:#eef2ff;color:#4f46e5}.a1:hover{background:#e0e7ff;border-color:#c7d2fe}
  .a2{background:#e0f2fe;color:#0284c7}.a2:hover{background:#bae6fd;border-color:#7dd3fc}
  .a3{background:#d1fae5;color:#059669}.a3:hover{background:#a7f3d0;border-color:#6ee7b7}
  .a4{background:#fef3c7;color:#b45309}.a4:hover{background:#fde68a;border-color:#fcd34d}
  .a5{background:#fce7f3;color:#be185d}.a5:hover{background:#fbcfe8;border-color:#f9a8d4}
  .a6{background:#ccfbf1;color:#0f766e}.a6:hover{background:#99f6e4;border-color:#5eead4}
  .a7{background:#ffe4e6;color:#be123c}.a7:hover{background:#fecdd3;border-color:#fda4af}

  .empty{padding:48px 24px;text-align:center;color:var(--muted)}
  .empty .emoji{font-size:48px;margin-bottom:12px;display:block;opacity:0.5}
  .empty strong{display:block;color:var(--text);margin-bottom:4px;font-size:15px}
  .empty small{font-size:13px}

  .mobile-toggle{display:none;position:fixed;top:16px;left:16px;z-index:100;width:44px;height:44px;border-radius:12px;background:#fff;border:1px solid var(--border);box-shadow:0 4px 12px rgba(15,23,42,0.1);cursor:pointer;font-size:20px;align-items:center;justify-content:center}

  @media(max-width:1100px){.grid-4{grid-template-columns:repeat(2,1fr)}.grid-2{grid-template-columns:1fr}}
  @media(max-width:860px){
    .app{grid-template-columns:1fr}
    .mobile-toggle{display:flex}
    .sidebar{position:fixed;left:0;top:0;width:260px;transform:translateX(-100%);transition:transform 0.3s cubic-bezier(0.4,0,0.2,1);box-shadow:4px 0 24px rgba(0,0,0,0.15)}
    .sidebar.open{transform:translateX(0)}
    .main{padding:24px 20px}
    .header{margin-top:44px}
    .header h1{font-size:22px}
    .grid-4{grid-template-columns:1fr}
    .actions{grid-template-columns:1fr}
  }
  @media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:0.01ms!important;transition-duration:0.01ms!important}}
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
    <a href="dashboard.php" class="active"><span class="ico">📊</span> Dashboard</a>
    <div class="nav-label">People</div>
    <a href="teachers.php"><span class="ico">👩‍🏫</span> Teachers</a>
    <a href="parents.php"><span class="ico">👨‍👩‍👧</span> Parents</a>
    <a href="students.php"><span class="ico">🧑‍🎓</span> Students</a>
    <a href="link_parents.php"><span class="ico">👪</span> Link Parents</a>
    <div class="nav-label">Academics</div>
    <a href="classes.php"><span class="ico">🏫</span> Classes</a>
    <a href="assign_teachers.php"><span class="ico">🔗</span> Assign Teachers</a>
    <a href="enroll_students.php"><span class="ico">📝</span> Enroll Students</a>
    <a href="grades_overview.php"><span class="ico">🎯</span> Grades Overview</a>
    <div class="nav-label">System</div>
    <a href="notifications.php"><span class="ico">🔔</span> Notifications</a>
    <a href="audit_log.php"><span class="ico">📋</span> Audit Log</a>
    <a href="profile.php"><span class="ico">⚙️</span> Profile</a>
    <div class="spacer"></div>
    <a href="../logout.php" class="logout"><span class="ico">🚪</span> Sign Out</a>
  </aside>

  <main class="main">
    <div class="header">
      <div>
        <h1><?= $greeting ?>, <?= htmlspecialchars($firstName) ?> 👋</h1>
        <p>Here's what's happening with your school today.</p>
      </div>
      <div class="user-chip">
        <div class="avatar"><?= htmlspecialchars($initial) ?></div>
        <div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Administrator</small></div>
      </div>
    </div>

    <div class="grid grid-4">
      <div class="stat purple"><div class="label"><span class="ico">👩‍🏫</span> Teachers</div><div class="value" data-count="<?= $stats['teachers'] ?>">0</div><div class="meta">Active teaching staff</div></div>
      <div class="stat blue"><div class="label"><span class="ico">👨‍👩‍👧</span> Parents</div><div class="value" data-count="<?= $stats['parents'] ?>">0</div><div class="meta">Registered guardians</div></div>
      <div class="stat green"><div class="label"><span class="ico">🧑‍🎓</span> Students</div><div class="value" data-count="<?= $stats['students'] ?>">0</div><div class="meta">Enrolled learners</div></div>
      <div class="stat amber"><div class="label"><span class="ico">🏫</span> Classes</div><div class="value" data-count="<?= $stats['classes'] ?>">0</div><div class="meta">Active classrooms</div></div>
    </div>

    <div class="grid grid-4" style="margin-top:20px">
      <div class="stat pink"><div class="label"><span class="ico">👪</span> Parent Links</div><div class="value" data-count="<?= $stats['links'] ?>">0</div><div class="meta">Parent ↔ Student connections</div></div>
      <div class="stat teal"><div class="label"><span class="ico">📝</span> Enrollments</div><div class="value" data-count="<?= $stats['enrolls'] ?>">0</div><div class="meta">Active student enrollments</div></div>
      <div class="stat rose"><div class="label"><span class="ico">🎯</span> Grades</div><div class="value" data-count="<?= $stats['grades'] ?>">0</div><div class="meta">Total grades recorded</div></div>
      <div class="stat blue"><div class="label"><span class="ico">💬</span> Messages</div><div class="value" data-count="<?= $stats['messages'] ?>">0</div><div class="meta">Total exchanged</div></div>
    </div>

    <div class="card" style="margin-top:24px">
      <div class="card-header"><h3>⚡ Quick Actions</h3></div>
      <div class="actions">
        <a href="teachers.php" class="action-btn a1"><span class="action-emoji">➕</span> Add a Teacher</a>
        <a href="students.php" class="action-btn a2"><span class="action-emoji">🧑‍🎓</span> Add a Student</a>
        <a href="classes.php" class="action-btn a3"><span class="action-emoji">🏫</span> Create a Class</a>
        <a href="enroll_students.php" class="action-btn a6"><span class="action-emoji">📝</span> Enroll Students</a>
        <a href="link_parents.php" class="action-btn a5"><span class="action-emoji">👪</span> Link Parents</a>
        <a href="grades_overview.php" class="action-btn a7"><span class="action-emoji">🎯</span> View All Grades</a>
        <a href="notifications.php" class="action-btn a4"><span class="action-emoji">📢</span> Send Notification</a>
      </div>
    </div>

    <div class="grid grid-2" style="margin-top:24px">
      <div style="display:flex;flex-direction:column;gap:20px">
        <div class="card">
          <div class="card-header"><h3>Recently Added Teachers</h3><a href="teachers.php">View all →</a></div>
          <?php if (empty($recentTeachers)): ?>
            <div class="empty"><span class="emoji">👩‍🏫</span><strong>No teachers yet</strong><small>Add your first teacher to get started</small></div>
          <?php else: foreach ($recentTeachers as $t): ?>
            <div class="list-item">
              <div class="avatar"><?= strtoupper(substr($t['full_name'],0,1)) ?></div>
              <div class="info"><strong><?= htmlspecialchars($t['full_name']) ?></strong><small><?= htmlspecialchars($t['email']) ?></small></div>
              <div class="time"><?= date('M j', strtotime($t['created_at'])) ?></div>
            </div>
          <?php endforeach; endif; ?>
        </div>

        <div class="card">
          <div class="card-header"><h3>Recently Added Students</h3><a href="students.php">View all →</a></div>
          <?php if (empty($recentStudents)): ?>
            <div class="empty"><span class="emoji">🧑‍🎓</span><strong>No students yet</strong><small>Add your first student to get started</small></div>
          <?php else: foreach ($recentStudents as $s): ?>
            <div class="list-item">
              <div class="avatar" style="background:linear-gradient(135deg,#dbeafe,#bfdbfe);color:#1e40af"><?= strtoupper(substr($s['full_name'],0,1)) ?></div>
              <div class="info">
                <strong><?= htmlspecialchars($s['full_name']) ?></strong>
                <small><?= htmlspecialchars($s['admission_no']) ?><?= $s['class_name'] ? ' · <span style="color:#0284c7;font-weight:600">'.htmlspecialchars($s['class_name']).'</span>' : ' · <span style="color:#ef4444">Unassigned</span>' ?></small>
              </div>
              <div class="time"><?= date('M j', strtotime($s['created_at'])) ?></div>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>

      <div class="card">
        <div class="card-header"><h3>Recent Activity</h3><a href="audit_log.php">Full log →</a></div>
        <?php if (empty($recentActivity)): ?>
          <div class="empty"><span class="emoji">📋</span><strong>No activity yet</strong></div>
        <?php else: foreach ($recentActivity as $a): ?>
          <div class="list-item">
            <div class="avatar" style="background:linear-gradient(135deg,#fef3c7,#fde68a);color:#92400e"><?= $a['kind']==='message'?'💬':'📢' ?></div>
            <div class="info">
              <strong><?= htmlspecialchars(mb_substr($a['detail'],0,60)) ?><?= mb_strlen($a['detail'])>60?'…':'' ?></strong>
              <small><?= $a['kind']==='message'?'Message from '.htmlspecialchars($a['actor']):'Announcement' ?></small>
            </div>
            <div class="time"><?= date('M j, H:i', strtotime($a['at'])) ?></div>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </main>
</div>

<script>
(function(){
  const counters = document.querySelectorAll('[data-count]');
  const observer = new IntersectionObserver((entries) => {
    entries.forEach((entry) => {
      if (!entry.isIntersecting) return;
      const el = entry.target;
      const target = parseInt(el.dataset.count, 10) || 0;
      const start = performance.now();
      const duration = 1200;
      (function tick(now){
        const elapsed = now - start;
        const progress = Math.min(elapsed / duration, 1);
        const eased = 1 - Math.pow(1 - progress, 3);
        el.textContent = Math.round(target * eased).toLocaleString();
        if (progress < 1) requestAnimationFrame(tick);
      })(start);
      observer.unobserve(el);
    });
  }, { threshold: 0.3 });
  counters.forEach((c) => observer.observe(c));

  const toggle = document.getElementById('mobileToggle');
  const sidebar = document.getElementById('sidebar');
  toggle.addEventListener('click', () => sidebar.classList.toggle('open'));
  document.addEventListener('click', (e) => {
    if (window.innerWidth <= 860 && sidebar.classList.contains('open') && !sidebar.contains(e.target) && !toggle.contains(e.target)) sidebar.classList.remove('open');
  });

  document.querySelectorAll('.time').forEach((el) => {
    const text = el.textContent.trim();
    const d = new Date(text);
    if (isNaN(d.getTime())) return;
    const now = new Date();
    const diffMin = Math.floor((now - d) / 60000);
    if (diffMin < 1) el.textContent = 'just now';
    else if (diffMin < 60) el.textContent = diffMin + 'm ago';
    else if (diffMin < 1440) el.textContent = Math.floor(diffMin / 60) + 'h ago';
    else if (diffMin < 10080) el.textContent = Math.floor(diffMin / 1440) + 'd ago';
  });
})();
</script>
</body>
</html>