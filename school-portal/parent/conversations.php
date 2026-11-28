<?php
session_start();
if (($_SESSION['role'] ?? '') !== 'parent') { header('Location: login.php'); exit; }
$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pid = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT cv.id, cv.subject, s.full_name AS student, t.full_name AS teacher, (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = cv.id AND m.sender_type = 'teacher' AND m.read_at IS NULL) AS unread FROM conversations cv JOIN students s ON s.id = cv.student_id JOIN teachers t ON t.id = cv.teacher_id WHERE cv.parent_id = ? ORDER BY COALESCE(cv.last_message_at, cv.created_at) DESC");
$stmt->execute([$pid]); $threads = $stmt->fetchAll();
$name = $_SESSION['user_name']; $initial = strtoupper(substr($name, 0, 1));
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Messages — Parent</title>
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
  .card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden}
  .card-header{padding:18px 22px;border-bottom:1px solid var(--border)}
  .card-header h3{font-size:15px;font-weight:700}
  table{width:100%;border-collapse:collapse}
  thead th{text-align:left;padding:13px 22px;background:#f8fafc;font-size:11.5px;text-transform:uppercase;color:var(--muted);letter-spacing:0.5px;font-weight:700;border-bottom:1px solid var(--border)}
  tbody td{padding:14px 22px;border-bottom:1px solid var(--border);font-size:14px}
  tbody tr:last-child td{border-bottom:none}
  tbody tr:hover{background:#f8fafc}
  .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:7px 14px;border:none;border-radius:8px;background:linear-gradient(135deg,#10b981,#059669);color:#fff;font-weight:600;font-size:12.5px;font-family:inherit;cursor:pointer;transition:all 0.2s;box-shadow:0 4px 12px rgba(16,185,129,0.25);text-decoration:none}
  .btn:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(16,185,129,0.35)}
  .badge{display:inline-block;padding:3px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#ef4444;color:#fff}
  .empty{padding:60px 24px;text-align:center;color:var(--muted)}
  .empty .emoji{font-size:56px;margin-bottom:16px;display:block;opacity:0.5}
  .empty strong{display:block;color:var(--text);margin-bottom:6px;font-size:16px}
  .mobile-toggle{display:none;position:fixed;top:16px;left:16px;z-index:100;width:44px;height:44px;border-radius:12px;background:#fff;border:1px solid var(--border);box-shadow:0 4px 12px rgba(15,23,42,0.1);cursor:pointer;font-size:20px;align-items:center;justify-content:center}
  @media(max-width:860px){.app{grid-template-columns:1fr}.mobile-toggle{display:flex}.sidebar{position:fixed;left:0;top:0;width:260px;transform:translateX(-100%);transition:transform 0.3s}.sidebar.open{transform:translateX(0);box-shadow:4px 0 24px rgba(0,0,0,0.15)}.main{padding:24px 20px}.header{margin-top:44px}.header h1{font-size:22px}tbody td,thead th{padding:12px 14px;font-size:13px}}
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
    <a href="conversations.php" class="active"><span class="ico">💬</span> Messages</a>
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
    <div class="header"><div><h1>Messages</h1><p>Conversations with teachers</p></div>
      <div class="user-chip"><div class="avatar"><?= htmlspecialchars($initial) ?></div><div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Parent</small></div></div>
    </div>
    <div class="card">
      <div class="card-header"><h3>All Conversations (<?= count($threads) ?>)</h3></div>
      <?php if (empty($threads)): ?>
        <div class="empty"><span class="emoji">💬</span><strong>No conversations yet</strong><small>Teachers will message you here</small></div>
      <?php else: ?>
        <table><thead><tr><th>Teacher</th><th>Student</th><th>Subject</th><th>Unread</th><th></th></tr></thead><tbody>
        <?php foreach ($threads as $t): ?>
          <tr><td><strong><?= htmlspecialchars($t['teacher']) ?></strong></td><td><?= htmlspecialchars($t['student']) ?></td><td><?= htmlspecialchars($t['subject'] ?: '—') ?></td>
            <td><?php if ($t['unread']): ?><span class="badge"><?= (int)$t['unread'] ?></span><?php else: ?>—<?php endif; ?></td>
            <td><a href="conversation_view.php?id=<?= (int)$t['id'] ?>" class="btn">Open →</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table>
      <?php endif; ?>
    </div>
  </main>
</div>
<script>
(function(){const t=document.getElementById('mobileToggle'),s=document.getElementById('sidebar');t.addEventListener('click',()=>s.classList.toggle('open'));document.addEventListener('click',(e)=>{if(window.innerWidth<=860&&s.classList.contains('open')&&!s.contains(e.target)&&!t.contains(e.target))s.classList.remove('open')});})();
</script>
</body></html>