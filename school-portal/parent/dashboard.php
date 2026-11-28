<?php
session_start();
if (($_SESSION['role'] ?? '') !== 'parent') { header('Location: login.php'); exit; }

$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$pid = $_SESSION['user_id'];

$children = $pdo->prepare("
    SELECT s.id, s.full_name, c.name AS class_name
    FROM parent_student ps JOIN students s ON s.id=ps.student_id
    LEFT JOIN enrollments e ON e.student_id=s.id AND e.status='active'
    LEFT JOIN classes c ON c.id=e.class_id
    WHERE ps.parent_id=?
"); $children->execute([$pid]); $children = $children->fetchAll();

$ann = $pdo->prepare("
    SELECT DISTINCT a.title, a.published_at, c.name AS class_name
    FROM announcements a JOIN classes c ON c.id=a.class_id
    JOIN enrollments e ON e.class_id=c.id AND e.status='active'
    JOIN parent_student ps ON ps.student_id=e.student_id
    WHERE ps.parent_id=? AND (a.expires_at IS NULL OR a.expires_at>=CURDATE())
    ORDER BY a.published_at DESC LIMIT 5
"); $ann->execute([$pid]); $ann = $ann->fetchAll();

$unread = $pdo->prepare("SELECT COUNT(*) FROM messages m JOIN conversations c ON c.id=m.conversation_id WHERE c.parent_id=? AND m.sender_type='teacher' AND m.read_at IS NULL"); $unread->execute([$pid]); $unread = (int)$unread->fetchColumn();

$assignCount = $pdo->prepare("
    SELECT COUNT(DISTINCT a.id) FROM assignments a
    JOIN classes c ON c.id=a.class_id
    JOIN enrollments e ON e.class_id=c.id
    JOIN parent_student ps ON ps.student_id=e.student_id
    WHERE ps.parent_id=? AND e.status='active'
"); $assignCount->execute([$pid]); $assignCount = (int)$assignCount->fetchColumn();

$gradeCount = $pdo->prepare("
    SELECT COUNT(*) FROM grades g
    JOIN parent_student ps ON ps.student_id=g.student_id
    WHERE ps.parent_id=?
"); $gradeCount->execute([$pid]); $gradeCount = (int)$gradeCount->fetchColumn();

// Recent grades for all children
$recentGrades = $pdo->prepare("
    SELECT g.score, g.max_score, g.subject, g.assessment_name, g.recorded_at, s.full_name AS student_name
    FROM grades g
    JOIN students s ON s.id=g.student_id
    JOIN parent_student ps ON ps.student_id=g.student_id
    WHERE ps.parent_id=?
    ORDER BY g.recorded_at DESC LIMIT 5
"); $recentGrades->execute([$pid]); $recentGrades = $recentGrades->fetchAll();

$name = $_SESSION['user_name']; $first = explode(' ', $name)[0]; $initial = strtoupper(substr($name, 0, 1));
$hour = (int)date('G'); $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard — Parent</title>
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  :root{--primary:#10b981;--bg:#f8fafc;--text:#0f172a;--muted:#64748b;--border:#e2e8f0;--radius:16px}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:15px;line-height:1.5;background:var(--bg);color:var(--text);-webkit-font-smoothing:antialiased}
  .app{display:grid;grid-template-columns:260px 1fr;min-height:100vh}
  .sidebar{background:linear-gradient(180deg,#064e3b 0%,#065f46 55%,#064e3b 100%);color:#d1fae5;padding:28px 18px;display:flex;flex-direction:column;gap:4px;position:sticky;top:0;height:100vh;overflow-y:auto;z-index:10}
  .sidebar::-webkit-scrollbar{width:6px}.sidebar::-webkit-scrollbar-thumb{background:rgba(255,255,255,0.15);border-radius:3px}
  .brand{display:flex;align-items:center;gap:12px;padding:0 10px 22px;margin-bottom:12px;border-bottom:1px solid rgba(255,255,255,0.1)}
  .brand-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#10b981,#059669);font-size:22px;box-shadow:0 8px 20px rgba(16,185,129,0.4);flex-shrink:0}
  .brand-text{display:flex;flex-direction:column;line-height:1.2}
  .brand-text span{font-size:16px;font-weight:700;color:#fff}
  .brand-text small{font-size:10.5px;color:#6ee7b7;font-weight:500;letter-spacing:0.6px;text-transform:uppercase}
  .nav-label{font-size:10.5px;font-weight:700;color:#6ee7b7;text-transform:uppercase;letter-spacing:1px;padding:16px 12px 6px}
  .sidebar a{display:flex;align-items:center;gap:12px;color:#a7f3d0;text-decoration:none;padding:10px 12px;border-radius:10px;font-size:14px;font-weight:500;transition:all 0.2s}
  .sidebar a .ico{font-size:16px;width:20px;text-align:center;flex-shrink:0}
  .sidebar a:hover{background:rgba(255,255,255,0.08);color:#fff;transform:translateX(2px)}
  .sidebar a.active{background:linear-gradient(135deg,#10b981,#059669);color:#fff;font-weight:600;box-shadow:0 8px 20px rgba(16,185,129,0.4)}
  .sidebar .spacer{flex:1}
  .sidebar a.logout{background:rgba(239,68,68,0.12);color:#fca5a5;margin-top:8px}
  .sidebar a.logout:hover{background:rgba(239,68,68,0.25);color:#fff}

  .main{padding:32px 40px 60px;max-width:1400px;width:100%}
  .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:32px;flex-wrap:wrap;gap:16px}
  .header h1{font-size:28px;font-weight:800;letter-spacing:-0.025em;margin-bottom:4px}
  .header p{color:var(--muted);font-size:14px}
  .user-chip{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--border);padding:6px 16px 6px 6px;border-radius:100px;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .user-chip .avatar{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#10b981,#059669);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
  .user-chip .info{font-size:13px;line-height:1.3}
  .user-chip .info strong{display:block;font-weight:600}
  .user-chip .info small{color:var(--muted);font-size:11px}

  .grid{display:grid;gap:20px}
  .grid-4{grid-template-columns:repeat(4,1fr)}
  .grid-2{grid-template-columns:2fr 1fr}

  .stat{background:#fff;border-radius:var(--radius);padding:22px;border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);transition:all 0.25s;position:relative;overflow:hidden}
  .stat::before{content:'';position:absolute;top:0;left:0;right:0;height:4px;background:var(--tint)}
  .stat:hover{transform:translateY(-3px);box-shadow:0 12px 28px rgba(15,23,42,0.1)}
  .stat .label{font-size:11.5px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;display:flex;align-items:center;gap:8px;margin-bottom:12px}
  .stat .label .ico{width:32px;height:32px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--tint-bg);font-size:16px}
  .stat .value{font-size:36px;font-weight:800;letter-spacing:-0.03em;line-height:1;font-variant-numeric:tabular-nums}
  .stat .meta{font-size:12.5px;color:var(--muted);margin-top:8px}
  .stat.green{--tint:linear-gradient(90deg,#10b981,#059669);--tint-bg:#d1fae5}
  .stat.blue{--tint:linear-gradient(90deg,#0ea5e9,#06b6d4);--tint-bg:#e0f2fe}
  .stat.purple{--tint:linear-gradient(90deg,#8b5cf6,#7c3aed);--tint-bg:#ede9fe}
  .stat.amber{--tint:linear-gradient(90deg,#f59e0b,#f97316);--tint-bg:#fef3c7}
  .stat.rose{--tint:linear-gradient(90deg,#f43f5e,#e11d48);--tint-bg:#ffe4e6}

  .card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden}
  .card-header{padding:18px 22px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center}
  .card-header h3{font-size:15px;font-weight:700}
  .card-header a{font-size:13px;color:var(--primary);font-weight:600;text-decoration:none}
  .card-header a:hover{text-decoration:underline}

  .list-item{display:flex;align-items:center;gap:14px;padding:14px 22px;border-bottom:1px solid var(--border);transition:background 0.15s;text-decoration:none;color:inherit}
  .list-item:last-child{border-bottom:none}
  .list-item:hover{background:#f8fafc}
  .list-item .avatar{width:40px;height:40px;border-radius:10px;flex-shrink:0;background:linear-gradient(135deg,#d1fae5,#a7f3d0);color:#047857;font-weight:700;font-size:15px;display:flex;align-items:center;justify-content:center}
  .list-item .info{flex:1;min-width:0}
  .list-item .info strong{display:block;font-size:14px;font-weight:600;margin-bottom:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .list-item .info small{color:var(--muted);font-size:12px;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .list-item .time{font-size:12px;color:var(--muted);white-space:nowrap;flex-shrink:0}

  .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:9px 16px;border:none;border-radius:10px;background:linear-gradient(135deg,#10b981,#059669);color:#fff;font-weight:600;font-size:13px;font-family:inherit;cursor:pointer;transition:all 0.2s;box-shadow:0 4px 12px rgba(16,185,129,0.25);text-decoration:none;white-space:nowrap}
  .btn:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(16,185,129,0.35)}

  .actions{padding:18px 20px;display:flex;flex-direction:column;gap:10px}
  .action-btn{display:flex;align-items:center;gap:12px;padding:14px 16px;border-radius:12px;text-decoration:none;color:var(--text);font-weight:600;font-size:14px;transition:all 0.2s;border:1px solid transparent}
  .action-btn:hover{transform:translateX(3px)}
  .action-btn .action-emoji{font-size:20px}
  .a1{background:#d1fae5;color:#059669}.a1:hover{background:#a7f3d0;border-color:#6ee7b7}
  .a2{background:#e0f2fe;color:#0284c7}.a2:hover{background:#bae6fd;border-color:#7dd3fc}
  .a3{background:#ede9fe;color:#7c3aed}.a3:hover{background:#ddd6fe;border-color:#c4b5fd}
  .a4{background:#fef3c7;color:#b45309}.a4:hover{background:#fde68a;border-color:#fcd34d}
  .a5{background:#ffe4e6;color:#be123c}.a5:hover{background:#fecdd3;border-color:#fda4af}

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
    .sidebar{position:fixed;left:0;top:0;width:260px;transform:translateX(-100%);transition:transform 0.3s}
    .sidebar.open{transform:translateX(0);box-shadow:4px 0 24px rgba(0,0,0,0.15)}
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
    <div class="brand"><div class="brand-icon">👨‍👩‍👧</div><div class="brand-text"><span>School Portal</span><small>Parent</small></div></div>
    <div class="nav-label">Overview</div>
    <a href="dashboard.php" class="active"><span class="ico">📊</span> Dashboard</a>
    <a href="children.php"><span class="ico">🧑‍🎓</span> My Children</a>
    <div class="nav-label">Stay Connected</div>
    <a href="conversations.php"><span class="ico">💬</span> Messages</a>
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
      <div><h1><?= $greeting ?>, <?= htmlspecialchars($first) ?> 👋</h1><p>Here's your children's latest updates.</p></div>
      <div class="user-chip"><div class="avatar"><?= htmlspecialchars($initial) ?></div><div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Parent</small></div></div>
    </div>

    <div class="grid grid-4">
      <div class="stat green"><div class="label"><span class="ico">🧑‍🎓</span> Children</div><div class="value"><?= count($children) ?></div><div class="meta">Linked to your account</div></div>
      <div class="stat blue"><div class="label"><span class="ico">📢</span> Announcements</div><div class="value"><?= count($ann) ?></div><div class="meta">Recent updates</div></div>
      <div class="stat purple"><div class="label"><span class="ico">💬</span> Unread</div><div class="value"><?= $unread ?></div><div class="meta">From teachers</div></div>
      <div class="stat rose"><div class="label"><span class="ico">🎯</span> Grades</div><div class="value"><?= $gradeCount ?></div><div class="meta">Recorded grades</div></div>
    </div>

    <div class="grid grid-2" style="margin-top:24px">
      <div style="display:flex;flex-direction:column;gap:20px">

        <div class="card">
          <div class="card-header"><h3>My Children</h3><a href="children.php">View all →</a></div>
          <?php if (empty($children)): ?>
            <div class="empty"><span class="emoji">🧑‍🎓</span><strong>No children linked yet</strong><small>Ask your school admin to link your children</small></div>
          <?php else: foreach ($children as $c): ?>
            <div class="list-item">
              <div class="avatar"><?= strtoupper(substr($c['full_name'],0,1)) ?></div>
              <div class="info"><strong><?= htmlspecialchars($c['full_name']) ?></strong><small><?= htmlspecialchars($c['class_name'] ?? 'No class assigned') ?></small></div>
              <a href="child_view.php?id=<?= (int)$c['id'] ?>" class="btn">Open</a>
            </div>
          <?php endforeach; endif; ?>
        </div>

        <div class="card">
          <div class="card-header"><h3>Recent Grades</h3><a href="grades.php">View all →</a></div>
          <?php if (empty($recentGrades)): ?>
            <div class="empty"><span class="emoji">🎯</span><strong>No grades yet</strong><small>Grades will appear here once teachers upload them</small></div>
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
            <a href="conversations.php" class="action-btn a1"><span class="action-emoji">💬</span> Message a Teacher</a>
            <a href="announcements.php" class="action-btn a2"><span class="action-emoji">📢</span> Read Announcements</a>
            <a href="assignments.php" class="action-btn a3"><span class="action-emoji">📝</span> View Assignments</a>
            <a href="attendance.php" class="action-btn a4"><span class="action-emoji">✅</span> Check Attendance</a>
            <a href="grades.php" class="action-btn a5"><span class="action-emoji">🎯</span> View Grades</a>
          </div>
        </div>

        <div class="card">
          <div class="card-header"><h3>Latest Announcements</h3><a href="announcements.php">All →</a></div>
          <?php if (empty($ann)): ?>
            <div class="empty"><span class="emoji">📢</span><strong>No announcements yet</strong></div>
          <?php else: foreach ($ann as $a): ?>
            <div class="list-item">
              <div class="avatar">📢</div>
              <div class="info">
                <strong><?= htmlspecialchars($a['title']) ?></strong>
                <small><strong style="color:#059669"><?= htmlspecialchars($a['class_name']) ?></strong> · <?= date('M j, Y', strtotime($a['published_at'])) ?></small>
              </div>
            </div>
          <?php endforeach; endif; ?>
        </div>

      </div>
    </div>
  </main>
</div>

<script>
(function(){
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