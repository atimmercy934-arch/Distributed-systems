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

$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'broadcast') {
            $title = trim($_POST['title'] ?? '');
            $body = trim($_POST['body'] ?? '');
            $target = $_POST['target'] ?? 'all';
            $channel = $_POST['channel'] ?? 'in_app';

            if ($title === '' || $body === '') throw new Exception('Title and message are required.');

            $recipients = [];
            if ($target === 'teachers' || $target === 'all') {
                foreach ($pdo->query("SELECT id FROM teachers WHERE is_active = 1") as $r) {
                    $recipients[] = ['teacher', (int)$r['id']];
                }
            }
            if ($target === 'parents' || $target === 'all') {
                foreach ($pdo->query("SELECT id FROM parents WHERE is_active = 1") as $r) {
                    $recipients[] = ['parent', (int)$r['id']];
                }
            }

            if (empty($recipients)) throw new Exception('No recipients matched your selection.');

            $stmt = $pdo->prepare("INSERT INTO notifications (recipient_type, recipient_id, channel, title, body, status) VALUES (?, ?, ?, ?, ?, 'pending')");
            $pdo->beginTransaction();
            foreach ($recipients as [$type, $id]) {
                $stmt->execute([$type, $id, $channel, $title, $body]);
            }
            $pdo->commit();

            $flash = ['type' => 'success', 'msg' => 'Notification queued to ' . count($recipients) . ' recipients.'];
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM notifications WHERE id = ?")->execute([$id]);
            $flash = ['type' => 'success', 'msg' => 'Notification deleted.'];
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $flash = ['type' => 'error', 'msg' => $e->getMessage()];
    }
}

$summary = $pdo->query("
    SELECT recipient_type, channel, status, COUNT(*) AS n
    FROM notifications
    GROUP BY recipient_type, channel, status
")->fetchAll();

$totals = ['all' => 0, 'teachers' => 0, 'parents' => 0, 'sent' => 0, 'pending' => 0];
foreach ($summary as $row) {
    $totals['all'] += $row['n'];
    if ($row['recipient_type'] === 'teacher') $totals['teachers'] += $row['n'];
    if ($row['recipient_type'] === 'parent') $totals['parents'] += $row['n'];
    if ($row['status'] === 'sent' || $row['status'] === 'read') $totals['sent'] += $row['n'];
    if ($row['status'] === 'pending') $totals['pending'] += $row['n'];
}

$recent = $pdo->query("
    SELECT n.*,
      CASE
        WHEN n.recipient_type = 'teacher' THEN (SELECT full_name FROM teachers WHERE id = n.recipient_id)
        WHEN n.recipient_type = 'parent'  THEN (SELECT full_name FROM parents  WHERE id = n.recipient_id)
        ELSE 'Unknown'
      END AS recipient_name
    FROM notifications n
    ORDER BY n.created_at DESC
    LIMIT 30
")->fetchAll();

$name = $_SESSION['user_name'];
$initial = strtoupper(substr($name, 0, 1));
$channelEmoji = ['in_app' => '💬', 'email' => '✉️', 'sms' => '📱', 'push' => '🔔'];
$statusClass = ['pending' => 'badge-amber', 'sent' => 'badge-blue', 'read' => 'badge-green', 'failed' => 'badge-red'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Notifications — Admin</title>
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

  .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 24px; }
  .mini-stat { background: #fff; border: 1px solid var(--border); border-radius: 14px; padding: 18px 20px; box-shadow: 0 2px 8px rgba(15,23,42,0.04); position: relative; overflow: hidden; transition: all 0.2s; }
  .mini-stat:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(15,23,42,0.08); }
  .mini-stat::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px; background: var(--tint); }
  .mini-stat strong { display: block; font-size: 26px; font-weight: 800; letter-spacing: -0.02em; line-height: 1; margin-bottom: 4px; font-variant-numeric: tabular-nums; }
  .mini-stat small { font-size: 12.5px; color: var(--muted); font-weight: 500; }
  .mini-stat.a { --tint: linear-gradient(90deg, #4f46e5, #7c3aed); }
  .mini-stat.b { --tint: linear-gradient(90deg, #0ea5e9, #06b6d4); }
  .mini-stat.c { --tint: linear-gradient(90deg, #10b981, #059669); }
  .mini-stat.d { --tint: linear-gradient(90deg, #f59e0b, #f97316); }

  .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 11px 20px; border: none; border-radius: 10px; background: linear-gradient(135deg, #4f46e5, #7c3aed); color: #fff; font-weight: 600; font-size: 14px; font-family: inherit; cursor: pointer; transition: all 0.2s; box-shadow: 0 4px 12px rgba(79,70,229,0.25); text-decoration: none; white-space: nowrap; }
  .btn:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(79,70,229,0.35); }
  .btn-block { width: 100%; }

  .grid { display: grid; grid-template-columns: 1fr 380px; gap: 24px; align-items: start; }
  .card { background: #fff; border-radius: var(--radius); border: 1px solid var(--border); box-shadow: 0 2px 8px rgba(15,23,42,0.04); overflow: hidden; }
  .card-header { padding: 18px 22px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
  .card-header h3 { font-size: 15px; font-weight: 700; }
  .card-body { padding: 22px; }

  .field { margin-bottom: 16px; }
  .field label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #334155; }
  .field label .req { color: #ef4444; }
  .field input, .field select, .field textarea { width: 100%; padding: 11px 14px; border: 2px solid var(--border); border-radius: 10px; font-size: 14px; font-family: inherit; background: #f8fafc; transition: all 0.2s; }
  .field input:focus, .field select:focus, .field textarea:focus { outline: none; border-color: var(--primary); background: #fff; box-shadow: 0 0 0 4px rgba(79,70,229,0.12); }
  .field textarea { resize: vertical; min-height: 110px; }

  .audience-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-bottom: 16px; }
  .audience-btn { position: relative; }
  .audience-btn input { position: absolute; opacity: 0; pointer-events: none; }
  .audience-btn label { display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 14px 8px; border: 2px solid var(--border); border-radius: 12px; background: #f8fafc; cursor: pointer; transition: all 0.2s; font-size: 12px; font-weight: 600; text-align: center; }
  .audience-btn label .emoji { font-size: 24px; }
  .audience-btn input:checked + label { border-color: var(--primary); background: #eef2ff; color: var(--primary); box-shadow: 0 0 0 4px rgba(79,70,229,0.12); }

  table { width: 100%; border-collapse: collapse; }
  thead th { text-align: left; padding: 13px 22px; background: #f8fafc; font-size: 11.5px; text-transform: uppercase; color: var(--muted); letter-spacing: 0.5px; font-weight: 700; border-bottom: 1px solid var(--border); }
  tbody td { padding: 14px 22px; border-bottom: 1px solid var(--border); font-size: 14px; }
  tbody tr:last-child td { border-bottom: none; }
  tbody tr { transition: background 0.15s; }
  tbody tr:hover { background: #f8fafc; }

  .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
  .badge-blue { background: #dbeafe; color: #1e40af; }
  .badge-green { background: #d1fae5; color: #065f46; }
  .badge-amber { background: #fef3c7; color: #92400e; }
  .badge-red { background: #fee2e2; color: #991b1b; }
  .badge-purple { background: #ede9fe; color: #6d28d9; }

  .icon-btn { width: 32px; height: 32px; border-radius: 8px; border: 1px solid var(--border); background: #fff; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; justify-content: center; transition: all 0.15s; }
  .icon-btn:hover { background: #f1f5f9; border-color: #cbd5e1; }
  .icon-btn.danger:hover { background: #fef2f2; border-color: #fecaca; color: #dc2626; }

  .empty { padding: 60px 24px; text-align: center; color: var(--muted); }
  .empty .emoji { font-size: 56px; margin-bottom: 16px; display: block; opacity: 0.5; }
  .empty strong { display: block; color: var(--text); margin-bottom: 6px; font-size: 16px; }
  .empty small { font-size: 13.5px; }

  .toast-container { position: fixed; top: 20px; right: 20px; z-index: 300; display: flex; flex-direction: column; gap: 10px; }
  .toast { display: flex; align-items: center; gap: 12px; padding: 14px 18px; border-radius: 12px; background: #fff; border: 1px solid var(--border); box-shadow: 0 8px 24px rgba(15,23,42,0.15); font-size: 14px; font-weight: 500; min-width: 280px; max-width: 400px; animation: toastIn 0.35s cubic-bezier(0.16, 1, 0.3, 1); }
  @keyframes toastIn { from { opacity: 0; transform: translateX(60px); } to { opacity: 1; transform: translateX(0); } }
  .toast.removing { animation: toastOut 0.3s cubic-bezier(0.4, 0, 1, 1) forwards; }
  @keyframes toastOut { to { opacity: 0; transform: translateX(60px); } }
  .toast-success { border-left: 4px solid var(--success); }
  .toast-error { border-left: 4px solid var(--danger); }
  .toast-icon { font-size: 20px; flex-shrink: 0; }
  .toast-msg { flex: 1; }

  .mobile-toggle { display: none; position: fixed; top: 16px; left: 16px; z-index: 100; width: 44px; height: 44px; border-radius: 12px; background: #fff; border: 1px solid var(--border); box-shadow: 0 4px 12px rgba(15,23,42,0.1); cursor: pointer; font-size: 20px; align-items: center; justify-content: center; }

  @media (max-width: 1000px) { .grid { grid-template-columns: 1fr; } .stats-grid { grid-template-columns: repeat(2, 1fr); } }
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
    <a href="notifications.php" class="active"><span class="ico">🔔</span> Notifications</a>
    <a href="audit_log.php"><span class="ico">📋</span> Audit Log</a>
    <a href="profile.php"><span class="ico">⚙️</span> Profile</a>
    <div class="spacer"></div>
    <a href="../logout.php" class="logout"><span class="ico">🚪</span> Sign Out</a>
  </aside>

  <main class="main">
    <div class="header">
      <div><h1>Broadcast Notifications</h1><p>Send messages to teachers and parents</p></div>
      <div class="user-chip">
        <div class="avatar"><?= htmlspecialchars($initial) ?></div>
        <div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Administrator</small></div>
      </div>
    </div>

    <div class="stats-grid">
      <div class="mini-stat a"><strong><?= $totals['all'] ?></strong><small>Total queued</small></div>
      <div class="mini-stat b"><strong><?= $totals['teachers'] ?></strong><small>To teachers</small></div>
      <div class="mini-stat c"><strong><?= $totals['parents'] ?></strong><small>To parents</small></div>
      <div class="mini-stat d"><strong><?= $totals['pending'] ?></strong><small>Pending delivery</small></div>
    </div>

    <div class="grid">
      <div class="card">
        <div class="card-header"><h3>Recent Notifications</h3></div>
        <?php if (empty($recent)): ?>
          <div class="empty">
            <span class="emoji">🔔</span>
            <strong>No notifications yet</strong>
            <small>Compose your first broadcast on the right</small>
          </div>
        <?php else: ?>
          <table>
            <thead>
              <tr>
                <th>Recipient</th>
                <th>Title</th>
                <th>Channel</th>
                <th>Status</th>
                <th style="text-align:right">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($recent as $n): ?>
                <tr>
                  <td>
                    <strong><?= htmlspecialchars($n['recipient_name']) ?></strong>
                    <div style="font-size:12px;color:var(--muted);text-transform:capitalize"><?= htmlspecialchars($n['recipient_type']) ?></div>
                  </td>
                  <td>
                    <strong><?= htmlspecialchars($n['title']) ?></strong>
                    <div style="font-size:12px;color:var(--muted)"><?= htmlspecialchars(mb_substr($n['body'], 0, 50)) ?><?= mb_strlen($n['body']) > 50 ? '…' : '' ?></div>
                  </td>
                  <td><span class="badge badge-purple"><?= ($channelEmoji[$n['channel']] ?? '') . ' ' . ucfirst(str_replace('_', ' ', $n['channel'])) ?></span></td>
                  <td><span class="badge <?= $statusClass[$n['status']] ?? 'badge-gray' ?>"><?= ucfirst($n['status']) ?></span></td>
                  <td>
                    <div style="display:flex;justify-content:flex-end">
                      <form method="post" onsubmit="return confirm('Delete this notification?')" style="display:inline">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                        <button class="icon-btn danger" type="submit" title="Delete">🗑️</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

      <div class="card">
        <div class="card-header"><h3>Compose Notification</h3></div>
        <div class="card-body">
          <form method="post">
            <input type="hidden" name="action" value="broadcast">
            <div class="field">
              <label>Send To</label>
              <div class="audience-grid">
                <div class="audience-btn">
                  <input type="radio" name="target" id="t-all" value="all" checked>
                  <label for="t-all"><span class="emoji">🌐</span>Everyone</label>
                </div>
                <div class="audience-btn">
                  <input type="radio" name="target" id="t-teachers" value="teachers">
                  <label for="t-teachers"><span class="emoji">👩‍🏫</span>Teachers</label>
                </div>
                <div class="audience-btn">
                  <input type="radio" name="target" id="t-parents" value="parents">
                  <label for="t-parents"><span class="emoji">👨‍👩‍👧</span>Parents</label>
                </div>
              </div>
            </div>
            <div class="field">
              <label>Channel</label>
              <select name="channel">
                <option value="in_app">💬 In-app</option>
                <option value="email">✉️ Email</option>
                <option value="sms">📱 SMS</option>
                <option value="push">🔔 Push</option>
              </select>
            </div>
            <div class="field">
              <label>Title <span class="req">*</span></label>
              <input type="text" name="title" required placeholder="e.g. School closed Monday" maxlength="200">
            </div>
            <div class="field">
              <label>Message <span class="req">*</span></label>
              <textarea name="body" required placeholder="Write your message…" maxlength="2000"></textarea>
            </div>
            <button class="btn btn-block" type="submit">📢 Send Notification</button>
          </form>
        </div>
      </div>
    </div>
  </main>
</div>

<div class="toast-container" id="toastContainer"></div>

<?php if ($flash): ?><script>window.__flash = <?= json_encode($flash) ?>;</script><?php endif; ?>

<script>
(function () {
  'use strict';
  const toastContainer = document.getElementById('toastContainer');
  function showToast(type, msg) {
    const t = document.createElement('div');
    t.className = 'toast toast-' + type;
    t.innerHTML = `<span class="toast-icon">${type === 'success' ? '✅' : '⚠️'}</span><span class="toast-msg">${msg}</span>`;
    toastContainer.appendChild(t);
    setTimeout(() => { t.classList.add('removing'); setTimeout(() => t.remove(), 300); }, 4000);
  }
  if (window.__flash) {
    showToast(window.__flash.type, window.__flash.msg);
    if (window.history.replaceState) window.history.replaceState({}, '', window.location.pathname + window.location.search);
  }

  const toggle = document.getElementById('mobileToggle');
  const sidebar = document.getElementById('sidebar');
  toggle.addEventListener('click', () => sidebar.classList.toggle('open'));
  document.addEventListener('click', (e) => {
    if (window.innerWidth <= 860 && sidebar.classList.contains('open') && !sidebar.contains(e.target) && !toggle.contains(e.target)) sidebar.classList.remove('open');
  });

  // Character counters
  const titleInput = document.querySelector('input[name="title"]');
  const bodyInput = document.querySelector('textarea[name="body"]');
  function addCounter(el, max) {
    if (!el) return;
    const counter = document.createElement('div');
    counter.style.cssText = 'text-align:right;font-size:11.5px;color:#94a3b8;margin-top:4px';
    counter.textContent = '0 / ' + max;
    el.parentNode.appendChild(counter);
    el.addEventListener('input', () => { counter.textContent = el.value.length + ' / ' + max; });
  }
  addCounter(titleInput, 200);
  addCounter(bodyInput, 2000);
})();
</script>
</body>
</html>