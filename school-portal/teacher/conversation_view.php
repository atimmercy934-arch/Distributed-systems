
<?php
session_start();
if (($_SESSION['role'] ?? '') !== 'teacher') { header('Location: login.php'); exit; }
$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$tid = $_SESSION['user_id']; $cid = (int)($_GET['id'] ?? 0);
$chk = $pdo->prepare("SELECT cv.*, s.full_name AS student, p.full_name AS parent FROM conversations cv JOIN students s ON s.id = cv.student_id JOIN parents p ON p.id = cv.parent_id WHERE cv.id = ? AND cv.teacher_id = ?");
$chk->execute([$cid, $tid]); $conv = $chk->fetch();
if (!$conv) die('Conversation not found.');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && trim($_POST['body'] ?? '')) {
    $pdo->prepare("INSERT INTO messages (conversation_id, sender_type, sender_id, body) VALUES (?, 'teacher', ?, ?)")->execute([$cid, $tid, trim($_POST['body'])]);
    $pdo->prepare("UPDATE conversations SET last_message_at = NOW() WHERE id = ?")->execute([$cid]);
    header("Location: conversation_view.php?id=$cid"); exit;
}
$pdo->prepare("UPDATE messages SET read_at = NOW() WHERE conversation_id = ? AND sender_type = 'parent' AND read_at IS NULL")->execute([$cid]);
$stmt = $pdo->prepare("SELECT * FROM messages WHERE conversation_id = ? ORDER BY created_at ASC"); $stmt->execute([$cid]); $msgs = $stmt->fetchAll();
$name = $_SESSION['user_name']; $initial = strtoupper(substr($name, 0, 1));
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Chat — Teacher</title>
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  :root{--primary:#0ea5e9;--bg:#f8fafc;--text:#0f172a;--muted:#64748b;--border:#e2e8f0;--radius:16px}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:15px;line-height:1.5;background:var(--bg);color:var(--text);-webkit-font-smoothing:antialiased}
  .app{display:grid;grid-template-columns:260px 1fr;min-height:100vh}
  .sidebar{background:linear-gradient(180deg,#082f49 0%,#0c4a6e 55%,#082f49 100%);color:#e0f2fe;padding:28px 18px;display:flex;flex-direction:column;gap:4px;position:sticky;top:0;height:100vh;overflow-y:auto;z-index:10}
  .sidebar::-webkit-scrollbar{width:6px}.sidebar::-webkit-scrollbar-thumb{background:rgba(255,255,255,0.15);border-radius:3px}
  .brand{display:flex;align-items:center;gap:12px;padding:0 10px 22px;margin-bottom:12px;border-bottom:1px solid rgba(255,255,255,0.1)}
  .brand-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#0ea5e9,#06b6d4);font-size:22px;box-shadow:0 8px 20px rgba(14,165,233,0.4);flex-shrink:0}
  .brand-text{display:flex;flex-direction:column;line-height:1.2}.brand-text span{font-size:16px;font-weight:700;color:#fff}.brand-text small{font-size:10.5px;color:#7dd3fc;font-weight:500;letter-spacing:0.6px;text-transform:uppercase}
  .nav-label{font-size:10.5px;font-weight:700;color:#7dd3fc;text-transform:uppercase;letter-spacing:1px;padding:16px 12px 6px}
  .sidebar a{display:flex;align-items:center;gap:12px;color:#bae6fd;text-decoration:none;padding:10px 12px;border-radius:10px;font-size:14px;font-weight:500;transition:all 0.2s}
  .sidebar a .ico{font-size:16px;width:20px;text-align:center;flex-shrink:0}
  .sidebar a:hover{background:rgba(255,255,255,0.08);color:#fff;transform:translateX(2px)}
  .sidebar a.active{background:linear-gradient(135deg,#0ea5e9,#06b6d4);color:#fff;font-weight:600;box-shadow:0 8px 20px rgba(14,165,233,0.4)}
  .sidebar .spacer{flex:1}.sidebar a.logout{background:rgba(239,68,68,0.12);color:#fca5a5;margin-top:8px}.sidebar a.logout:hover{background:rgba(239,68,68,0.25);color:#fff}
  .main{padding:32px 40px 60px;max-width:1400px;width:100%}
  .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:24px;flex-wrap:wrap;gap:16px}
  .header h1{font-size:24px;font-weight:800;letter-spacing:-0.02em;margin-bottom:4px}
  .header p{color:var(--muted);font-size:14px}
  .user-chip{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--border);padding:6px 16px 6px 6px;border-radius:100px;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .user-chip .avatar{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#0ea5e9,#06b6d4);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
  .user-chip .info{font-size:13px;line-height:1.3}.user-chip .info strong{display:block;font-weight:600}.user-chip .info small{color:var(--muted);font-size:11px}
  .back-link{display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--primary);font-weight:600;text-decoration:none;margin-bottom:16px}
  .back-link:hover{text-decoration:underline}
  .chat{background:#fff;border-radius:var(--radius);border:1px solid var(--border);display:flex;flex-direction:column;height:70vh;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .msgs{flex:1;overflow-y:auto;padding:24px;display:flex;flex-direction:column;gap:12px}
  .msg{max-width:70%;padding:12px 16px;border-radius:16px;font-size:14px;line-height:1.45;word-wrap:break-word}
  .msg.mine{align-self:flex-end;background:linear-gradient(135deg,#0ea5e9,#06b6d4);color:#fff;border-bottom-right-radius:4px}
  .msg.theirs{align-self:flex-start;background:#f1f5f9;color:var(--text);border-bottom-left-radius:4px}
  .msg small{display:block;font-size:11px;opacity:0.7;margin-top:6px}
  .composer{border-top:1px solid var(--border);padding:16px;display:flex;gap:10px}
  .composer input{flex:1;padding:12px 16px;border:2px solid var(--border);border-radius:12px;font-size:14px;font-family:inherit;background:#f8fafc}
  .composer input:focus{outline:none;border-color:var(--primary);background:#fff}
  .composer button{padding:12px 22px;border:none;border-radius:10px;background:linear-gradient(135deg,#0ea5e9,#06b6d4);color:#fff;font-weight:600;font-size:14px;font-family:inherit;cursor:pointer;transition:all 0.2s;box-shadow:0 4px 12px rgba(14,165,233,0.25)}
  .composer button:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(14,165,233,0.35)}
  .empty{padding:60px 24px;text-align:center;color:var(--muted)}
  .empty .emoji{font-size:56px;margin-bottom:16px;display:block;opacity:0.5}
  .empty strong{display:block;color:var(--text);margin-bottom:6px;font-size:16px}
  .mobile-toggle{display:none;position:fixed;top:16px;left:16px;z-index:100;width:44px;height:44px;border-radius:12px;background:#fff;border:1px solid var(--border);box-shadow:0 4px 12px rgba(15,23,42,0.1);cursor:pointer;font-size:20px;align-items:center;justify-content:center}
  @media(max-width:860px){.app{grid-template-columns:1fr}.mobile-toggle{display:flex}.sidebar{position:fixed;left:0;top:0;width:260px;transform:translateX(-100%);transition:transform 0.3s}.sidebar.open{transform:translateX(0);box-shadow:4px 0 24px rgba(0,0,0,0.15)}.main{padding:24px 20px}.header{margin-top:44px}.header h1{font-size:20px}}
  @media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:0.01ms!important;transition-duration:0.01ms!important}}
</style>
</head><body>
<button class="mobile-toggle" id="mobileToggle">☰</button>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand"><div class="brand-icon">🍎</div><div class="brand-text"><span>School Portal</span><small>Teacher</small></div></div>
    <div class="nav-label">Overview</div>
    <a href="dashboard.php"><span class="ico">📊</span> Dashboard</a>
    <a href="classes.php"><span class="ico">🏫</span> My Classes</a>
    <div class="nav-label">Engage</div>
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
    <a href="conversations.php" class="back-link">← All conversations</a>
    <div class="header">
      <div><h1><?= htmlspecialchars($conv['student']) ?> — <?= htmlspecialchars($conv['parent']) ?></h1><p><?= htmlspecialchars($conv['subject'] ?: 'No subject') ?></p></div>
      <div class="user-chip"><div class="avatar"><?= htmlspecialchars($initial) ?></div><div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Teacher</small></div></div>
    </div>
    <div class="chat">
      <div class="msgs" id="msgs">
        <?php if (empty($msgs)): ?><div class="empty"><span class="emoji">💬</span><strong>Start the conversation</strong><small>Send the first message below</small></div><?php endif; ?>
        <?php foreach ($msgs as $m): ?>
          <div class="msg <?= $m['sender_type'] === 'teacher' ? 'mine' : 'theirs' ?>">
            <?= nl2br(htmlspecialchars($m['body'])) ?>
            <small><?= htmlspecialchars($m['created_at']) ?></small>
          </div>
        <?php endforeach; ?>
      </div>
      <form class="composer" method="post">
        <input name="body" placeholder="Type a message…" required autocomplete="off">
        <button type="submit">Send →</button>
      </form>
    </div>
  </main>
</div>
<script>
(function(){const m=document.getElementById('msgs');if(m)m.scrollTop=m.scrollHeight;const t=document.getElementById('mobileToggle'),s=document.getElementById('sidebar');t.addEventListener('click',()=>s.classList.toggle('open'));document.addEventListener('click',(e)=>{if(window.innerWidth<=860&&s.classList.contains('open')&&!s.contains(e.target)&&!t.contains(e.target))s.classList.remove('open')});})();
</script>
</body></html>