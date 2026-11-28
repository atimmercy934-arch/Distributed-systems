
<?php
session_start();
if (($_SESSION['role'] ?? '') !== 'teacher') { header('Location: login.php'); exit; }
$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$tid = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT DISTINCT s.id, s.full_name, (SELECT GROUP_CONCAT(CONCAT(p.id, ':', p.full_name) SEPARATOR '|') FROM parent_student ps JOIN parents p ON p.id = ps.parent_id WHERE ps.student_id = s.id) AS parents FROM students s JOIN enrollments e ON e.student_id = s.id JOIN class_teachers ct ON ct.class_id = e.class_id WHERE ct.teacher_id = ? AND e.status = 'active' ORDER BY s.full_name");
$stmt->execute([$tid]); $eligible = $stmt->fetchAll();

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->prepare("INSERT INTO conversations (student_id, teacher_id, parent_id, subject) VALUES (?, ?, ?, ?)")->execute([(int)$_POST['student_id'], $tid, (int)$_POST['parent_id'], trim($_POST['subject'] ?? '')]);
        header('Location: conversations.php'); exit;
    } catch (PDOException $e) { $err = 'A conversation with this parent already exists.'; }
}
$stmt = $pdo->prepare("SELECT cv.id, cv.subject, s.full_name AS student, p.full_name AS parent, (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = cv.id AND m.sender_type = 'parent' AND m.read_at IS NULL) AS unread FROM conversations cv JOIN students s ON s.id = cv.student_id JOIN parents p ON p.id = cv.parent_id WHERE cv.teacher_id = ? ORDER BY COALESCE(cv.last_message_at, cv.created_at) DESC");
$stmt->execute([$tid]); $threads = $stmt->fetchAll();
$name = $_SESSION['user_name']; $initial = strtoupper(substr($name, 0, 1));
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Messages — Teacher</title>
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  :root{--primary:#0ea5e9;--bg:#f8fafc;--text:#0f172a;--muted:#64748b;--border:#e2e8f0;--success:#10b981;--danger:#ef4444;--radius:16px}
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
  .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:32px;flex-wrap:wrap;gap:16px}
  .header h1{font-size:28px;font-weight:800;letter-spacing:-0.025em;margin-bottom:4px}
  .header p{color:var(--muted);font-size:14px}
  .user-chip{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--border);padding:6px 16px 6px 6px;border-radius:100px;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .user-chip .avatar{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#0ea5e9,#06b6d4);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
  .user-chip .info{font-size:13px;line-height:1.3}.user-chip .info strong{display:block;font-weight:600}.user-chip .info small{color:var(--muted);font-size:11px}
  .grid{display:grid;grid-template-columns:360px 1fr;gap:24px;align-items:start}
  .card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden}
  .card-header{padding:18px 22px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center}
  .card-header h3{font-size:15px;font-weight:700}
  .card-body{padding:22px}
  .field{margin-bottom:16px}
  .field label{display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:#334155}
  .field label .req{color:#ef4444}
  .field input,.field select{width:100%;padding:11px 14px;border:2px solid var(--border);border-radius:10px;font-size:14px;font-family:inherit;background:#f8fafc;transition:all 0.2s}
  .field input:focus,.field select:focus{outline:none;border-color:var(--primary);background:#fff;box-shadow:0 0 0 4px rgba(14,165,233,0.12)}
  .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:11px 20px;border:none;border-radius:10px;background:linear-gradient(135deg,#0ea5e9,#06b6d4);color:#fff;font-weight:600;font-size:14px;font-family:inherit;cursor:pointer;transition:all 0.2s;box-shadow:0 4px 12px rgba(14,165,233,0.25);text-decoration:none}
  .btn:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(14,165,233,0.35)}
  .btn-sm{padding:7px 14px;font-size:12.5px;border-radius:8px;width:auto}
  table{width:100%;border-collapse:collapse}
  thead th{text-align:left;padding:13px 22px;background:#f8fafc;font-size:11.5px;text-transform:uppercase;color:var(--muted);letter-spacing:0.5px;font-weight:700;border-bottom:1px solid var(--border)}
  tbody td{padding:14px 22px;border-bottom:1px solid var(--border);font-size:14px}
  tbody tr:last-child td{border-bottom:none}
  tbody tr{transition:background 0.15s}
  tbody tr:hover{background:#f8fafc}
  .badge{display:inline-block;padding:3px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#ef4444;color:#fff}
  .alert-error{background:#fee2e2;color:#991b1b;border:1px solid #fecaca;padding:14px 18px;border-radius:12px;font-size:14px;margin-bottom:20px}
  .empty{padding:60px 24px;text-align:center;color:var(--muted)}
  .empty .emoji{font-size:56px;margin-bottom:16px;display:block;opacity:0.5}
  .empty strong{display:block;color:var(--text);margin-bottom:6px;font-size:16px}
  .mobile-toggle{display:none;position:fixed;top:16px;left:16px;z-index:100;width:44px;height:44px;border-radius:12px;background:#fff;border:1px solid var(--border);box-shadow:0 4px 12px rgba(15,23,42,0.1);cursor:pointer;font-size:20px;align-items:center;justify-content:center}
  @media(max-width:1000px){.grid{grid-template-columns:1fr}}
  @media(max-width:860px){.app{grid-template-columns:1fr}.mobile-toggle{display:flex}.sidebar{position:fixed;left:0;top:0;width:260px;transform:translateX(-100%);transition:transform 0.3s}.sidebar.open{transform:translateX(0);box-shadow:4px 0 24px rgba(0,0,0,0.15)}.main{padding:24px 20px}.header{margin-top:44px}.header h1{font-size:22px}tbody td,thead th{padding:12px 14px;font-size:13px}}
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
    <div class="header"><div><h1>Messages</h1><p>Conversations with parents</p></div>
      <div class="user-chip"><div class="avatar"><?= htmlspecialchars($initial) ?></div><div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Teacher</small></div></div>
    </div>
    <?php if ($err): ?><div class="alert-error"><?= htmlspecialchars($err) ?></div><?php endif; ?>
    <div class="grid">
      <div class="card">
        <div class="card-header"><h3>New Conversation</h3></div>
        <div class="card-body">
          <form method="post">
            <div class="field"><label>Student <span class="req">*</span></label>
              <select name="student_id" id="studentSel" required onchange="updateParents()"><option value="">— choose student —</option>
                <?php foreach ($eligible as $s): ?><option value="<?= (int)$s['id'] ?>" data-parents="<?= htmlspecialchars($s['parents'] ?? '') ?>"><?= htmlspecialchars($s['full_name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="field"><label>Parent <span class="req">*</span></label>
              <select name="parent_id" id="parentSel" required><option value="">— pick student first —</option></select>
            </div>
            <div class="field"><label>Subject</label><input name="subject" placeholder="e.g. Homework question"></div>
            <button class="btn" type="submit">➕ Start Conversation</button>
          </form>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><h3>Conversations (<?= count($threads) ?>)</h3></div>
        <?php if (empty($threads)): ?>
          <div class="empty"><span class="emoji">💬</span><strong>No conversations yet</strong><small>Start one to message a parent</small></div>
        <?php else: ?>
          <table><thead><tr><th>Student</th><th>Parent</th><th>Subject</th><th>Unread</th><th></th></tr></thead><tbody>
          <?php foreach ($threads as $t): ?>
            <tr><td><strong><?= htmlspecialchars($t['student']) ?></strong></td><td><?= htmlspecialchars($t['parent']) ?></td><td><?= htmlspecialchars($t['subject'] ?: '—') ?></td>
              <td><?php if ($t['unread']): ?><span class="badge"><?= (int)$t['unread'] ?></span><?php else: ?>—<?php endif; ?></td>
              <td><a href="conversation_view.php?id=<?= (int)$t['id'] ?>" class="btn btn-sm">Open →</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody></table>
        <?php endif; ?>
      </div>
    </div>
  </main>
</div>
<script>
function updateParents(){
  const sel=document.getElementById('studentSel'); const opt=sel.options[sel.selectedIndex];
  const parents=(opt.dataset.parents||'').split('|').filter(Boolean);
  const target=document.getElementById('parentSel'); target.innerHTML='';
  if(!parents.length){target.innerHTML='<option value="">No parents linked</option>';return;}
  parents.forEach(p=>{const [id,name]=p.split(':');const o=document.createElement('option');o.value=id;o.textContent=name;target.appendChild(o);});
}
(function(){const t=document.getElementById('mobileToggle'),s=document.getElementById('sidebar');t.addEventListener('click',()=>s.classList.toggle('open'));document.addEventListener('click',(e)=>{if(window.innerWidth<=860&&s.classList.contains('open')&&!s.contains(e.target)&&!t.contains(e.target))s.classList.remove('open')});})();
</script>
</body></html>