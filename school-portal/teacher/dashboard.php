<?php
session_start();
if (($_SESSION['role'] ?? '') !== 'teacher') { header('Location: login.php'); exit; }

$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$tid = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT COUNT(*) FROM class_teachers WHERE teacher_id=?"); $stmt->execute([$tid]); $classCount = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(DISTINCT e.student_id) FROM enrollments e JOIN class_teachers ct ON ct.class_id=e.class_id WHERE ct.teacher_id=? AND e.status='active'"); $stmt->execute([$tid]); $studentCount = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM messages m JOIN conversations c ON c.id=m.conversation_id WHERE c.teacher_id=? AND m.sender_type='parent' AND m.read_at IS NULL"); $stmt->execute([$tid]); $unread = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM announcements WHERE teacher_id=?"); $stmt->execute([$tid]); $annCount = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM grades WHERE teacher_id=?"); $stmt->execute([$tid]); $gradeCount = (int)$stmt->fetchColumn();

$myClasses = $pdo->prepare("
    SELECT c.id, c.name, c.academic_year, ct.subject, ct.is_homeroom,
      (SELECT COUNT(*) FROM enrollments e WHERE e.class_id=c.id AND e.status='active') AS student_count
    FROM classes c JOIN class_teachers ct ON ct.class_id=c.id
    WHERE ct.teacher_id=? ORDER BY c.name LIMIT 3
"); $myClasses->execute([$tid]); $myClasses = $myClasses->fetchAll();

$recent = $pdo->prepare("
    SELECT m.body, m.created_at, p.full_name AS parent_name, cv.id AS conversation_id
    FROM messages m JOIN conversations cv ON cv.id=m.conversation_id JOIN parents p ON p.id=cv.parent_id
    WHERE cv.teacher_id=? AND m.sender_type='parent'
    ORDER BY m.created_at DESC LIMIT 5
"); $recent->execute([$tid]); $recent = $recent->fetchAll();

$upcoming = $pdo->prepare("
    SELECT a.id, a.title, a.due_date, c.name AS class_name
    FROM assignments a JOIN classes c ON c.id=a.class_id
    WHERE a.teacher_id=? AND (a.due_date IS NULL OR a.due_date >= CURDATE())
    ORDER BY a.due_date ASC LIMIT 4
"); $upcoming->execute([$tid]); $upcoming = $upcoming->fetchAll();

// Recent grades this teacher uploaded
$recentGrades = $pdo->prepare("
    SELECT g.score, g.max_score, g.subject, g.assessment_name, g.recorded_at, s.full_name AS student_name
    FROM grades g JOIN students s ON s.id=g.student_id
    WHERE g.teacher_id=? ORDER BY g.recorded_at DESC LIMIT 4
"); $recentGrades->execute([$tid]); $recentGrades = $recentGrades->fetchAll();

$name = $_SESSION['user_name']; $first = explode(' ', $name)[0]; $initial = strtoupper(substr($name, 0, 1));
$hour = (int)date('G'); $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard — Teacher</title>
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
  .sidebar a{display:flex;align-items:center;gap:12px;color:#bae6fd;text-decoration:none;padding:10px 12px;border-radius:10px;font-size:14px;font-weight:500;transition:all 0.2s;position:relative}
  .sidebar a .ico{font-size:16px;width:20px;text-align:center;flex-shrink:0}
  .sidebar a:hover{background:rgba(255,255,255,0.08);color:#fff;transform:translateX(2px)}
  .sidebar a.active{background:linear-gradient(135deg,#0ea5e9,#06b6d4);color:#fff;font-weight:600;box-shadow:0 8px 20px rgba(14,165,233,0.4)}
  .sidebar a .notif-dot{position:absolute;right:12px;top:50%;transform:translateY(-50%);background:#ef4444;color:#fff;font-size:10px;font-weight:700;padding:2px 6px;border-radius:999px;min-width:18px;text-align:center}
  .sidebar .spacer{flex:1}
  .sidebar a.logout{background:rgba(239,68,68,0.12);color:#fca5a5;margin-top:8px}
  .sidebar a.logout:hover{background:rgba(239,68,68,0.25);color:#fff}

  .main{padding:32px 40px 60px;max-width:1400px;width:100%}
  .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:32px;flex-wrap:wrap;gap:16px}
  .header h1{font-size:28px;font-weight:800;letter-spacing:-0.025em;margin-bottom:4px}
  .header p{color:var(--muted);font-size:14px}
  .user-chip{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--border);padding:6px 16px 6px 6px;border-radius:100px;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .user-chip .avatar{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#0ea5e9,#06b6d4);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
  .user-chip .info{font-size:13px;line-height:1.3}
  .user-chip .info strong{display:block;font-weight:600}
  .user-chip .info small{color:var(--muted);font-size:11px}

  .grid{display:grid;gap:20px}
  .grid-4{grid-template-columns:repeat(4,1fr)}
  .grid-2{grid-template-columns:2fr 1fr}

  .stat{background:#fff;border-radius:var(--radius);padding:22px;border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);transition:all 0.25s;position:relative;overflow:hidden;animation:cardIn 0.5s cubic-bezier(0.16,1,0.3,1) backwards}
  .stat:nth-child(1){animation-delay:0.05s}.stat:nth-child(2){animation-delay:0.1s}.stat:nth-child(3){animation-delay:0.15s}.stat:nth-child(4){animation-delay:0.2s}
  @keyframes cardIn{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
  .stat::before{content:'';position:absolute;top:0;left:0;right:0;height:4px;background:var(--tint)}
  .stat:hover{transform:translateY(-3px);box-shadow:0 12px 28px rgba(15,23,42,0.1)}
  .stat .label{font-size:11.5px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;display:flex;align-items:center;gap:8px;margin-bottom:12px}
  .stat .label .ico{width:32px;height:32px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--tint-bg);font-size:16px}
  .stat .value{font-size:36px;font-weight:800;letter-spacing:-0.03em;line-height:1;font-variant-numeric:tabular-nums}
  .stat .meta{font-size:12.5px;color:var(--muted);margin-top:8px}
  .stat.blue{--tint:linear-gradient(90deg,#0ea5e9,#06b6d4);--tint-bg:#e0f2fe}
  .stat.green{--tint:linear-gradient(90deg,#10b981,#059669);--tint-bg:#d1fae5}
  .stat.purple{--tint:linear-gradient(90deg,#8b5cf6,#7c3aed);--tint-bg:#ede9fe}
  .stat.amber{--tint:linear-gradient(90deg,#f59e0b,#f97316);--tint-bg:#fef3c7}
  .stat.rose{--tint:linear-gradient(90deg,#f43f5e,#e11d48);--tint-bg:#ffe4e6}

  .card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden}
  .card-header{padding:18px 22px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;gap:12px}
  .card-header h3{font-size:15px;font-weight:700;letter-spacing:-0.01em}
  .card-header a{font-size:13px;color:var(--primary);font-weight:600;text-decoration:none;white-space:nowrap}
  .card-header a:hover{text-decoration:underline}

  .list-item{display:flex;align-items:center;gap:14px;padding:14px 22px;border-bottom:1px solid var(--border);transition:background 0.15s;text-decoration:none;color:inherit}
  .list-item:last-child{border-bottom:none}
  .list-item:hover{background:#f8fafc}
  .list-item .avatar{width:40px;height:40px;border-radius:10px;flex-shrink:0;background:linear-gradient(135deg,#e0f2fe,#bae6fd);color:#0284c7;font-weight:700;font-size:15px;display:flex;align-items:center;justify-content:center}
  .list-item .info{flex:1;min-width:0}
  .list-item .info strong{display:block;font-size:14px;font-weight:600;margin-bottom:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .list-item .info small{color:var(--muted);font-size:12px;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .list-item .time{font-size:12px;color:var(--muted);white-space:nowrap;flex-shrink:0}

  .actions{padding:18px 20px;display:flex;flex-direction:column;gap:10px}
  .action-btn{display:flex;align-items:center;gap:12px;padding:14px 16px;border-radius:12px;text-decoration:none;color:var(--text);font-weight:600;font-size:14px;transition:all 0.2s;border:1px solid transparent}
  .action-btn:hover{transform:translateX(3px)}
  .action-btn .action-emoji{font-size:20px}
  .a1{background:#e0f2fe;color:#0284c7}.a1:hover{background:#bae6fd;border-color:#7dd3fc}
  .a2{background:#d1fae5;color:#059669}.a2:hover{background:#a7f3d0;border-color:#6ee7b7}
  .a3{background:#ede9fe;color:#7c3aed}.a3:hover{background:#ddd6fe;border-color:#c4b5fd}
  .a4{background:#fef3c7;color:#b45309}.a4:hover{background:#fde68a;border-color:#fcd34d}
  .a5{background:#ffe4e6;color:#be123c}.a5:hover{background:#fecdd3;border-color:#fda4af}

  .class-mini{display:flex;align-items:center;gap:14px;padding:14px 22px;border-bottom:1px solid var(--border);transition:background 0.15s;text-decoration:none;color:inherit}
  .class-mini:last-child{border-bottom:none}
  .class-mini:hover{background:#f8fafc}
  .class-mini .ico-box{width:42px;height:42px;border-radius:11px;background:linear-gradient(135deg,#e0f2fe,#bae6fd);display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0}
  .class-mini .info{flex:1;min-width:0}
  .class-mini .info strong{display:block;font-size:14px;font-weight:600;margin-bottom:2px}
  .class-mini .info small{color:var(--muted);font-size:12px}
  .class-mini .badge{font-size:11px;font-weight:700;padding:3px 9px;border-radius:100px;flex-shrink:0}
  .badge-blue{background:#dbeafe;color:#1e40af}
  .badge-amber{background:#fef3c7;color:#92400e}

  .assignment-mini{padding:14px 22px;border-bottom:1px solid var(--border);transition:background 0.15s}
  .assignment-mini:last-child{border-bottom:none}
  .assignment-mini:hover{background:#f8fafc}
  .assignment-mini strong{display:block;font-size:14px;font-weight:600;margin-bottom:3px}
  .assignment-mini small{color:var(--muted);font-size:12px}
  .assignment-mini .due{margin-top:6px;display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:600;padding:3px 9px;border-radius:100px;background:#fef3c7;color:#92400e}
  .assignment-mini .due.overdue{background:#fee2e2;color:#991b1b}

  .grade-badge{display:inline-block;padding:4px 10px;border-radius:8px;font-size:12px;font-weight:700}
  .g-a{background:#d1fae5;color:#065f46}
  .g-b{background:#dbeafe;color:#1e40af}
  .g-c{background:#fef3c7;color:#92400e}
  .g-d{background:#fed7aa;color:#9a3412}
  .g-f{background:#fee2e2;color:#991b1b}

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
  }
  @media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:0.01ms!important;transition-duration:0.01ms!important}}
</style>
</head>
<body>
<button class="mobile-toggle" id="mobileToggle" aria-label="Toggle sidebar">☰</button>

<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand"><div class="brand-icon">🍎</div><div class="brand-text"><span>School Portal</span><small>Teacher</small></div></div>
    <div class="nav-label">Overview</div>
    <a href="dashboard.php" class="active"><span class="ico">📊</span> Dashboard</a>
    <a href="classes.php"><span class="ico">🏫</span> My Classes</a>
    <div class="nav-label">Engage</div>
    <a href="conversations.php"><span class="ico">💬</span> Messages<?php if ($unread > 0): ?><span class="notif-dot"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?></a>
    <a href="announcements.php"><span class="ico">📢</span> Announcements</a>
    <a href="assignments.php"><span class="ico">📝</span> Assignments</a>
    <a href="attendance.php"><span class="ico">✅</span> Attendance</a>
    <a href="grades.php"><span class="ico">🎯</span> Grades</a>
    <div class="nav-label">Account</div>
    <a href="notifications.php"><span class="ico">🔔</span> Notifications</a>
    <a href="profile.php"><span class="ico">⚙️</span> Profile</a>
    <div class="spacer"></div>
    <a href="../logout.php" class="logout"><span class="ico">🚪</span> Sign Out</a>
  </aside>

  <main class="main">
    <div class="header">
      <div><h1><?= $greeting ?>, <?= htmlspecialchars($first) ?> 🍎</h1><p>Here's your teaching overview today.</p></div>
      <div class="user-chip"><div class="avatar"><?= htmlspecialchars($initial) ?></div><div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Teacher</small></div></div>
    </div>

    <div class="grid grid-4">
      <div class="stat blue"><div class="label"><span class="ico">🏫</span> Classes</div><div class="value" data-count="<?= $classCount ?>">0</div><div class="meta">Assigned to you</div></div>
      <div class="stat green"><div class="label"><span class="ico">🧑‍🎓</span> Students</div><div class="value" data-count="<?= $studentCount ?>">0</div><div class="meta">Across all classes</div></div>
      <div class="stat purple"><div class="label"><span class="ico">💬</span> Unread</div><div class="value" data-count="<?= $unread ?>">0</div><div class="meta">Parent messages</div></div>
      <div class="stat rose"><div class="label"><span class="ico">🎯</span> Grades</div><div class="value" data-count="<?= $gradeCount ?>">0</div><div class="meta">Grades uploaded</div></div>
    </div>

    <div class="grid grid-2" style="margin-top:24px">
      <div style="display:flex;flex-direction:column;gap:20px">

        <div class="card">
          <div class="card-header"><h3>My Classes</h3><a href="classes.php">View all →</a></div>
          <?php if (empty($myClasses)): ?>
            <div class="empty"><span class="emoji">🏫</span><strong>No classes assigned</strong><small>Ask your administrator to assign you to classes</small></div>
          <?php else: foreach ($myClasses as $c): ?>
            <a href="student_view.php?class_id=<?= (int)$c['id'] ?>" class="class-mini">
              <div class="ico-box">🏫</div>
              <div class="info">
                <strong><?= htmlspecialchars($c['name']) ?></strong>
                <small><?= htmlspecialchars($c['academic_year']) ?> · 👥 <?= (int)$c['student_count'] ?> students</small>
              </div>
              <span class="badge <?= $c['is_homeroom'] ? 'badge-amber' : 'badge-blue' ?>">
                <?= $c['is_homeroom'] ? '🏠 Homeroom' : 'Subject' ?>
              </span>
            </a>
          <?php endforeach; endif; ?>
        </div>

        <div class="card">
          <div class="card-header"><h3>Recent Parent Messages</h3><a href="conversations.php">View all →</a></div>
          <?php if (empty($recent)): ?>
            <div class="empty"><span class="emoji">💬</span><strong>No messages yet</strong><small>Parents will appear here when they message you</small></div>
          <?php else: foreach ($recent as $m): ?>
            <a href="conversation_view.php?id=<?= (int)$m['conversation_id'] ?>" class="list-item">
              <div class="avatar"><?= strtoupper(substr($m['parent_name'],0,1)) ?></div>
              <div class="info"><strong><?= htmlspecialchars($m['parent_name']) ?></strong><small><?= htmlspecialchars(mb_substr($m['body'],0,60)) ?><?= mb_strlen($m['body'])>60?'…':'' ?></small></div>
              <div class="time"><?= date('M j', strtotime($m['created_at'])) ?></div>
            </a>
          <?php endforeach; endif; ?>
        </div>

        <div class="card">
          <div class="card-header"><h3>Recent Grades Uploaded</h3><a href="grades.php">Upload more →</a></div>
          <?php if (empty($recentGrades)): ?>
            <div class="empty"><span class="emoji">🎯</span><strong>No grades uploaded yet</strong><small>Upload your first set of grades</small></div>
          <?php else: foreach ($recentGrades as $g):
            $pct = $g['max_score'] > 0 ? ($g['score'] / $g['max_score']) * 100 : 0;
            $letter = $pct >= 90 ? 'A' : ($pct >= 80 ? 'B' : ($pct >= 70 ? 'C' : ($pct >= 60 ? 'D' : 'F')));
          ?>
            <div class="list-item">
              <div class="avatar" style="background:linear-gradient(135deg,#ffe4e6,#fecdd3);color:#be123c">🎯</div>
              <div class="info">
                <strong><?= htmlspecialchars($g['student_name']) ?> · <?= htmlspecialchars($g['subject']) ?></strong>
                <small><?= htmlspecialchars($g['assessment_name']) ?> · <?= number_format($g['score'],1) ?>/<?= number_format($g['max_score'],1) ?></small>
              </div>
              <span class="grade-badge g-<?= strtolower($letter) ?>"><?= $letter ?></span>
            </div>
          <?php endforeach; endif; ?>
        </div>

      </div>

      <div style="display:flex;flex-direction:column;gap:20px">

        <div class="card">
          <div class="card-header"><h3>Quick Actions</h3></div>
          <div class="actions">
            <a href="announcements.php" class="action-btn a1"><span class="action-emoji">📢</span> Post Announcement</a>
            <a href="assignments.php" class="action-btn a2"><span class="action-emoji">📝</span> Create Assignment</a>
            <a href="attendance.php" class="action-btn a3"><span class="action-emoji">✅</span> Take Attendance</a>
            <a href="grades.php" class="action-btn a5"><span class="action-emoji">🎯</span> Upload Grades</a>
            <a href="conversations.php" class="action-btn a4"><span class="action-emoji">💬</span> Message Parent</a>
          </div>
        </div>

        <div class="card">
          <div class="card-header"><h3>Upcoming Deadlines</h3><a href="assignments.php">All →</a></div>
          <?php if (empty($upcoming)): ?>
            <div class="empty"><span class="emoji">📝</span><strong>No upcoming assignments</strong></div>
          <?php else: foreach ($upcoming as $a):
            $isOverdue = $a['due_date'] && strtotime($a['due_date']) < strtotime('today');
          ?>
            <div class="assignment-mini">
              <strong><?= htmlspecialchars($a['title']) ?></strong>
              <small><?= htmlspecialchars($a['class_name']) ?></small>
              <?php if ($a['due_date']): ?>
                <div><span class="due <?= $isOverdue ? 'overdue' : '' ?>">📅 Due <?= date('M j, Y', strtotime($a['due_date'])) ?></span></div>
              <?php endif; ?>
            </div>
          <?php endforeach; endif; ?>
        </div>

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
})();
</script>
</body>
</html>