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

$typeFilter = $_GET['type'] ?? 'all';
$search = trim($_GET['q'] ?? '');

$sql = "
    (SELECT 'message' AS kind, m.body AS detail, m.created_at AS at, m.sender_type AS actor,
            CONCAT('Message #', m.id) AS ref
     FROM messages m)
    UNION ALL
    (SELECT 'announcement', a.title, a.published_at, 'teacher',
            CONCAT('Class #', a.class_id)
     FROM announcements a)
    UNION ALL
    (SELECT 'assignment', a.title, a.created_at, 'teacher',
            CONCAT('Class #', a.class_id)
     FROM assignments a)
    UNION ALL
    (SELECT 'enrollment', CONCAT('Student #', e.student_id, ' → Class #', e.class_id),
            e.enrolled_on, 'admin', CONCAT('Enrollment #', e.id)
     FROM enrollments e)
";

$params = [];
if ($typeFilter !== 'all') {
    $sql = "SELECT * FROM ($sql) AS activity WHERE kind = ?";
    $params[] = $typeFilter;
} else {
    $sql = "SELECT * FROM ($sql) AS activity";
}

if ($search !== '') {
    $sql .= (strpos($sql, 'WHERE') !== false ? ' AND' : ' WHERE') . ' (detail LIKE ? OR actor LIKE ? OR ref LIKE ?)';
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= " ORDER BY at DESC LIMIT 200";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$activity = $stmt->fetchAll();

$counts = $pdo->query("
    SELECT 'message' AS kind, COUNT(*) AS n FROM messages
    UNION ALL SELECT 'announcement', COUNT(*) FROM announcements
    UNION ALL SELECT 'assignment', COUNT(*) FROM assignments
    UNION ALL SELECT 'enrollment', COUNT(*) FROM enrollments
")->fetchAll();
$kindCounts = ['all' => 0];
foreach ($counts as $row) {
    $kindCounts[$row['kind']] = (int)$row['n'];
    $kindCounts['all'] += (int)$row['n'];
}

$name = $_SESSION['user_name'];
$initial = strtoupper(substr($name, 0, 1));
$kindEmoji = ['message' => '💬', 'announcement' => '📢', 'assignment' => '📝', 'enrollment' => '📋'];
$kindBadge = ['message' => 'badge-blue', 'announcement' => 'badge-purple', 'assignment' => 'badge-amber', 'enrollment' => 'badge-green'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Audit Log — Admin</title>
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

  .toolbar { display: flex; gap: 12px; margin-bottom: 20px; flex-wrap: wrap; align-items: center; }
  .search-box { position: relative; flex: 1; min-width: 220px; max-width: 400px; }
  .search-box input { width: 100%; padding: 11px 16px 11px 42px; border: 2px solid var(--border); border-radius: 12px; font-size: 14px; font-family: inherit; background: #fff; transition: all 0.2s; }
  .search-box input:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 4px rgba(79,70,229,0.12); }
  .search-box::before { content: '🔍'; position: absolute; left: 14px; top: 50%; transform: translateY(-50%); font-size: 16px; opacity: 0.5; }

  .filter-chips { display: flex; gap: 8px; flex-wrap: wrap; }
  .chip { padding: 8px 16px; border: 2px solid var(--border); background: #fff; border-radius: 100px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; color: var(--text); transition: all 0.2s; display: inline-flex; align-items: center; gap: 6px; }
  .chip:hover { border-color: #cbd5e1; background: #f8fafc; }
  .chip.active { background: linear-gradient(135deg, #4f46e5, #7c3aed); border-color: transparent; color: #fff; box-shadow: 0 4px 12px rgba(79,70,229,0.3); }
  .chip .count { font-size: 11px; opacity: 0.75; }

  .card { background: #fff; border-radius: var(--radius); border: 1px solid var(--border); box-shadow: 0 2px 8px rgba(15,23,42,0.04); overflow: hidden; }
  .card-header { padding: 18px 22px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
  .card-header h3 { font-size: 15px; font-weight: 700; }
  .stats-line { font-size: 13px; color: var(--muted); }

  table { width: 100%; border-collapse: collapse; }
  thead th { text-align: left; padding: 13px 22px; background: #f8fafc; font-size: 11.5px; text-transform: uppercase; color: var(--muted); letter-spacing: 0.5px; font-weight: 700; border-bottom: 1px solid var(--border); }
  tbody td { padding: 14px 22px; border-bottom: 1px solid var(--border); font-size: 14px; vertical-align: top; }
  tbody tr:last-child td { border-bottom: none; }
  tbody tr { transition: background 0.15s; }
  tbody tr:hover { background: #f8fafc; }

  .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
  .badge-blue { background: #dbeafe; color: #1e40af; }
  .badge-purple { background: #ede9fe; color: #6d28d9; }
  .badge-amber { background: #fef3c7; color: #92400e; }
  .badge-green { background: #d1fae5; color: #065f46; }
  .badge-gray { background: #f1f5f9; color: #475569; }

  .detail-text { font-size: 13.5px; color: #334155; line-height: 1.45; }
  .ref-text { font-size: 11.5px; color: var(--muted); margin-top: 3px; font-family: ui-monospace, monospace; }
  .time-cell { font-size: 12.5px; color: var(--muted); white-space: nowrap; }

  .empty { padding: 60px 24px; text-align: center; color: var(--muted); }
  .empty .emoji { font-size: 56px; margin-bottom: 16px; display: block; opacity: 0.5; }
  .empty strong { display: block; color: var(--text); margin-bottom: 6px; font-size: 16px; }
  .empty small { font-size: 13.5px; }

  .mobile-toggle { display: none; position: fixed; top: 16px; left: 16px; z-index: 100; width: 44px; height: 44px; border-radius: 12px; background: #fff; border: 1px solid var(--border); box-shadow: 0 4px 12px rgba(15,23,42,0.1); cursor: pointer; font-size: 20px; align-items: center; justify-content: center; }

  @media (max-width: 860px) {
    .app { grid-template-columns: 1fr; }
    .mobile-toggle { display: flex; }
    .sidebar { position: fixed; left: 0; top: 0; width: 260px; transform: translateX(-100%); transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1); box-shadow: 4px 0 24px rgba(0,0,0,0.15); }
    .sidebar.open { transform: translateX(0); }
    .main { padding: 24px 20px; }
    .header { margin-top: 44px; }
    .header h1 { font-size: 22px; }
    tbody td, thead th { padding: 12px 14px; font-size: 13px; }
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
    <a href="audit_log.php" class="active"><span class="ico">📋</span> Audit Log</a>
    <a href="profile.php"><span class="ico">⚙️</span> Profile</a>
    <div class="spacer"></div>
    <a href="../logout.php" class="logout"><span class="ico">🚪</span> Sign Out</a>
  </aside>

  <main class="main">
    <div class="header">
      <div><h1>System Activity Log</h1><p>Recent messages, announcements, assignments and enrollments</p></div>
      <div class="user-chip">
        <div class="avatar"><?= htmlspecialchars($initial) ?></div>
        <div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Administrator</small></div>
      </div>
    </div>

    <div class="toolbar">
      <form class="search-box" method="get">
        <input type="hidden" name="type" value="<?= htmlspecialchars($typeFilter) ?>">
        <input type="text" name="q" placeholder="Search activity…" value="<?= htmlspecialchars($search) ?>">
      </form>
      <div class="filter-chips">
        <a class="chip <?= $typeFilter === 'all' ? 'active' : '' ?>" href="?type=all&q=<?= urlencode($search) ?>">
          🌐 All <span class="count"><?= $kindCounts['all'] ?></span>
        </a>
        <a class="chip <?= $typeFilter === 'message' ? 'active' : '' ?>" href="?type=message&q=<?= urlencode($search) ?>">
          💬 Messages <span class="count"><?= $kindCounts['message'] ?? 0 ?></span>
        </a>
        <a class="chip <?= $typeFilter === 'announcement' ? 'active' : '' ?>" href="?type=announcement&q=<?= urlencode($search) ?>">
          📢 Announcements <span class="count"><?= $kindCounts['announcement'] ?? 0 ?></span>
        </a>
        <a class="chip <?= $typeFilter === 'assignment' ? 'active' : '' ?>" href="?type=assignment&q=<?= urlencode($search) ?>">
          📝 Assignments <span class="count"><?= $kindCounts['assignment'] ?? 0 ?></span>
        </a>
        <a class="chip <?= $typeFilter === 'enrollment' ? 'active' : '' ?>" href="?type=enrollment&q=<?= urlencode($search) ?>">
          📋 Enrollments <span class="count"><?= $kindCounts['enrollment'] ?? 0 ?></span>
        </a>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h3>Recent Activity</h3>
        <div class="stats-line">Showing <strong><?= count($activity) ?></strong> events</div>
      </div>
      <?php if (empty($activity)): ?>
        <div class="empty">
          <span class="emoji">📋</span>
          <strong>No activity found</strong>
          <small><?= $search ? 'Try a different search term or filter.' : 'Activity will appear here as teachers and parents use the system.' ?></small>
        </div>
      <?php else: ?>
        <table>
          <thead>
            <tr>
              <th style="width:140px">Type</th>
              <th>Detail</th>
              <th style="width:120px">Actor</th>
              <th style="width:160px">When</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($activity as $a): ?>
              <tr>
                <td><span class="badge <?= $kindBadge[$a['kind']] ?? 'badge-gray' ?>"><?= ($kindEmoji[$a['kind']] ?? '') . ' ' . ucfirst($a['kind']) ?></span></td>
                <td>
                  <div class="detail-text"><?= htmlspecialchars(mb_substr($a['detail'] ?? '', 0, 120)) ?><?= mb_strlen($a['detail'] ?? '') > 120 ? '…' : '' ?></div>
                  <div class="ref-text"><?= htmlspecialchars($a['ref']) ?></div>
                </td>
                <td><span style="text-transform:capitalize"><?= htmlspecialchars($a['actor']) ?></span></td>
                <td class="time-cell" data-time="<?= htmlspecialchars($a['at']) ?>"><?= htmlspecialchars($a['at']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </main>
</div>

<script>
(function () {
  'use strict';

  const toggle = document.getElementById('mobileToggle');
  const sidebar = document.getElementById('sidebar');
  toggle.addEventListener('click', () => sidebar.classList.toggle('open'));
  document.addEventListener('click', (e) => {
    if (window.innerWidth <= 860 && sidebar.classList.contains('open') && !sidebar.contains(e.target) && !toggle.contains(e.target)) sidebar.classList.remove('open');
  });

  const searchInput = document.querySelector('.search-box input');
  let searchTimer;
  searchInput.addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => searchInput.form.submit(), 400); });

  // Relative time
  document.querySelectorAll('.time-cell').forEach((el) => {
    const raw = el.dataset.time;
    if (!raw) return;
    const d = new Date(raw.replace(' ', 'T'));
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