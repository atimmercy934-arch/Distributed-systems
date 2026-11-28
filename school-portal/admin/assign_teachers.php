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
        if ($action === 'create') {
            $classId = (int) ($_POST['class_id'] ?? 0);
            $teacherId = (int) ($_POST['teacher_id'] ?? 0);
            $subject = trim($_POST['subject'] ?? '') ?: null;
            $homeroom = !empty($_POST['is_homeroom']) ? 1 : 0;

            if (!$classId || !$teacherId) throw new Exception('Please select both class and teacher.');

            $pdo->prepare("INSERT INTO class_teachers (class_id, teacher_id, subject, is_homeroom) VALUES (?, ?, ?, ?)")
                ->execute([$classId, $teacherId, $subject, $homeroom]);

            $flash = ['type' => 'success', 'msg' => 'Teacher assigned successfully.'];
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM class_teachers WHERE id = ?")->execute([$id]);
            $flash = ['type' => 'success', 'msg' => 'Assignment removed.'];
        }
    } catch (PDOException $e) {
        $flash = ['type' => 'error', 'msg' => 'This teacher is already assigned to that class/subject.'];
    } catch (Exception $e) {
        $flash = ['type' => 'error', 'msg' => $e->getMessage()];
    }
}

$classes = $pdo->query("SELECT id, name FROM classes ORDER BY name")->fetchAll();
$teachers = $pdo->query("SELECT id, full_name FROM teachers WHERE is_active = 1 ORDER BY full_name")->fetchAll();
$assignments = $pdo->query("
    SELECT ct.id, c.name AS class_name, t.full_name AS teacher_name, ct.subject, ct.is_homeroom, ct.created_at
    FROM class_teachers ct
    JOIN classes c ON c.id = ct.class_id
    JOIN teachers t ON t.id = ct.teacher_id
    ORDER BY c.name, t.full_name
")->fetchAll();

$name = $_SESSION['user_name'];
$initial = strtoupper(substr($name, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Assign Teachers — Admin</title>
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
  .header-actions { display: flex; gap: 12px; align-items: center; }
  .user-chip { display: flex; align-items: center; gap: 10px; background: #fff; border: 1px solid var(--border); padding: 6px 16px 6px 6px; border-radius: 100px; box-shadow: 0 2px 8px rgba(15,23,42,0.04); }
  .user-chip .avatar { width: 38px; height: 38px; border-radius: 50%; background: linear-gradient(135deg, #4f46e5, #7c3aed); display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; font-size: 14px; flex-shrink: 0; }
  .user-chip .info { font-size: 13px; line-height: 1.3; }
  .user-chip .info strong { display: block; font-weight: 600; }
  .user-chip .info small { color: var(--muted); font-size: 11px; }

  .grid { display: grid; grid-template-columns: 380px 1fr; gap: 24px; align-items: start; }
  .card { background: #fff; border-radius: var(--radius); border: 1px solid var(--border); box-shadow: 0 2px 8px rgba(15,23,42,0.04); overflow: hidden; }
  .card-header { padding: 18px 22px; border-bottom: 1px solid var(--border); }
  .card-header h3 { font-size: 15px; font-weight: 700; }
  .card-body { padding: 22px; }

  .field { margin-bottom: 16px; }
  .field label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #334155; }
  .field label .req { color: #ef4444; }
  .field input, .field select { width: 100%; padding: 11px 14px; border: 2px solid var(--border); border-radius: 10px; font-size: 14px; font-family: inherit; background: #f8fafc; transition: all 0.2s; }
  .field input:focus, .field select:focus { outline: none; border-color: var(--primary); background: #fff; box-shadow: 0 0 0 4px rgba(79,70,229,0.12); }
  .field-check { display: flex; align-items: center; gap: 10px; padding: 12px 14px; border: 2px solid var(--border); border-radius: 10px; background: #f8fafc; cursor: pointer; transition: all 0.2s; }
  .field-check:hover { border-color: #cbd5e1; }
  .field-check input[type="checkbox"] { width: auto; margin: 0; cursor: pointer; }
  .field-check label { margin: 0; cursor: pointer; font-weight: 500; font-size: 14px; }

  .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 12px 22px; border: none; border-radius: 10px; background: linear-gradient(135deg, #4f46e5, #7c3aed); color: #fff; font-weight: 600; font-size: 14px; font-family: inherit; cursor: pointer; transition: all 0.2s; box-shadow: 0 4px 12px rgba(79,70,229,0.25); text-decoration: none; white-space: nowrap; }
  .btn:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(79,70,229,0.35); }
  .btn-block { width: 100%; }

  table { width: 100%; border-collapse: collapse; }
  thead th { text-align: left; padding: 13px 22px; background: #f8fafc; font-size: 11.5px; text-transform: uppercase; color: var(--muted); letter-spacing: 0.5px; font-weight: 700; border-bottom: 1px solid var(--border); }
  tbody td { padding: 14px 22px; border-bottom: 1px solid var(--border); font-size: 14px; }
  tbody tr:last-child td { border-bottom: none; }
  tbody tr { transition: background 0.15s; }
  tbody tr:hover { background: #f8fafc; }
  .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
  .badge-blue { background: #dbeafe; color: #1e40af; }
  .badge-amber { background: #fef3c7; color: #92400e; }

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

  @media (max-width: 1000px) { .grid { grid-template-columns: 1fr; } }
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
    <a href="assign_teachers.php" class="active"><span class="ico">🔗</span> Assign Teachers</a>
    <a href="enroll_students.php"><span class="ico">📝</span> Enroll Students</a>
    <a href="link_parents.php"><span class="ico">👪</span> Link Parents</a>
    <div class="nav-label">System</div>
    <a href="notifications.php"><span class="ico">🔔</span> Notifications</a>
    <a href="audit_log.php"><span class="ico">📋</span> Audit Log</a>
    <a href="profile.php"><span class="ico">⚙️</span> Profile</a>
    <div class="spacer"></div>
    <a href="../logout.php" class="logout"><span class="ico">🚪</span> Sign Out</a>
  </aside>

  <main class="main">
    <div class="header">
      <div><h1>Assign Teachers</h1><p>Link teachers to classes and subjects</p></div>
      <div class="header-actions">
        <div class="user-chip">
          <div class="avatar"><?= htmlspecialchars($initial) ?></div>
          <div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Administrator</small></div>
        </div>
      </div>
    </div>

    <div class="grid">
      <div class="card">
        <div class="card-header"><h3>New Assignment</h3></div>
        <div class="card-body">
          <form method="post">
            <input type="hidden" name="action" value="create">
            <div class="field">
              <label>Class <span class="req">*</span></label>
              <select name="class_id" required>
                <option value="">— Select class —</option>
                <?php foreach ($classes as $c): ?>
                  <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label>Teacher <span class="req">*</span></label>
              <select name="teacher_id" required>
                <option value="">— Select teacher —</option>
                <?php foreach ($teachers as $t): ?>
                  <option value="<?= (int)$t['id'] ?>"><?= htmlspecialchars($t['full_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label>Subject (optional)</label>
              <input type="text" name="subject" placeholder="e.g. Mathematics">
            </div>
            <div class="field">
              <div class="field-check">
                <input type="checkbox" name="is_homeroom" id="isHomeroom">
                <label for="isHomeroom">🏠 Homeroom teacher</label>
              </div>
            </div>
            <button class="btn btn-block" type="submit">🔗 Assign Teacher</button>
          </form>
        </div>
      </div>

      <div class="card">
        <div class="card-header"><h3>Existing Assignments (<?= count($assignments) ?>)</h3></div>
        <?php if (empty($assignments)): ?>
          <div class="empty">
            <span class="emoji">🔗</span>
            <strong>No assignments yet</strong>
            <small>Assign a teacher to a class to get started</small>
          </div>
        <?php else: ?>
          <table>
            <thead>
              <tr>
                <th>Class</th>
                <th>Teacher</th>
                <th>Subject</th>
                <th>Role</th>
                <th style="text-align:right">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($assignments as $a): ?>
                <tr>
                  <td><strong><?= htmlspecialchars($a['class_name']) ?></strong></td>
                  <td><?= htmlspecialchars($a['teacher_name']) ?></td>
                  <td><?= htmlspecialchars($a['subject'] ?: '—') ?></td>
                  <td>
                    <?php if ($a['is_homeroom']): ?>
                      <span class="badge badge-amber">🏠 Homeroom</span>
                    <?php else: ?>
                      <span class="badge badge-blue">Subject</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div style="display:flex;justify-content:flex-end">
                      <form method="post" onsubmit="return confirm('Remove this assignment?')" style="display:inline">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                        <button class="icon-btn danger" type="submit" title="Remove">🗑️</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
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
})();
</script>
</body>
</html>