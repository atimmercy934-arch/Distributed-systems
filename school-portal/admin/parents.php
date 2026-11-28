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
            $fullName = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $lang = $_POST['preferred_lang'] ?? 'en';
            $password = $_POST['password'] ?? '';

            if ($fullName === '' || $email === '' || $password === '') {
                throw new Exception('Name, email, and password are required.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Please enter a valid email address.');
            }
            if (strlen($password) < 6) {
                throw new Exception('Password must be at least 6 characters.');
            }

            $stmt = $pdo->prepare("SELECT id FROM parents WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            if ($stmt->fetch()) throw new Exception('A parent with this email already exists.');

            $stmt = $pdo->prepare("INSERT INTO parents (full_name, email, phone, preferred_lang, password_hash) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$fullName, $email, $phone ?: null, $lang, password_hash($password, PASSWORD_DEFAULT)]);

            $flash = ['type' => 'success', 'msg' => 'Parent "' . $fullName . '" added successfully.'];
        } elseif ($action === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $fullName = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $lang = $_POST['preferred_lang'] ?? 'en';

            if (!$id || $fullName === '' || $email === '') {
                throw new Exception('Missing required fields.');
            }
            $pdo->prepare("UPDATE parents SET full_name = ?, email = ?, phone = ?, preferred_lang = ? WHERE id = ?")
                ->execute([$fullName, $email, $phone ?: null, $lang, $id]);

            if (!empty($_POST['password'])) {
                if (strlen($_POST['password']) < 6) throw new Exception('Password too short.');
                $pdo->prepare("UPDATE parents SET password_hash = ? WHERE id = ?")
                    ->execute([password_hash($_POST['password'], PASSWORD_DEFAULT), $id]);
            }

            $flash = ['type' => 'success', 'msg' => 'Parent updated successfully.'];
        } elseif ($action === 'toggle') {
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->prepare("UPDATE parents SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
            $flash = ['type' => 'success', 'msg' => 'Parent status updated.'];
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM parents WHERE id = ?")->execute([$id]);
            $flash = ['type' => 'success', 'msg' => 'Parent deleted.'];
        }
    } catch (Exception $e) {
        $flash = ['type' => 'error', 'msg' => $e->getMessage()];
    }
}

$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $stmt = $pdo->prepare("SELECT * FROM parents WHERE full_name LIKE ? OR email LIKE ? ORDER BY id DESC");
    $like = "%$search%";
    $stmt->execute([$like, $like]);
    $parents = $stmt->fetchAll();
} else {
    $parents = $pdo->query("
        SELECT p.*, (SELECT COUNT(*) FROM parent_student ps WHERE ps.parent_id = p.id) AS children_count
        FROM parents p ORDER BY p.id DESC
    ")->fetchAll();
}

$name = $_SESSION['user_name'];
$initial = strtoupper(substr($name, 0, 1));
$total = count($parents);
$activeCount = count(array_filter($parents, fn($p) => $p['is_active']));
$langLabels = ['en' => '🇬🇧 English', 'fr' => '🇫🇷 French', 'es' => '🇪🇸 Spanish', 'sw' => '🇰🇪 Swahili'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Parents — Admin</title>
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  :root {
    --primary: #4f46e5; --bg: #f8fafc; --card: #fff;
    --text: #0f172a; --muted: #64748b; --border: #e2e8f0;
    --success: #10b981; --danger: #ef4444; --radius: 16px;
  }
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
  .header-actions { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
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

  .btn { display: inline-flex; align-items: center; gap: 8px; padding: 11px 20px; border: none; border-radius: 10px; background: linear-gradient(135deg, #4f46e5, #7c3aed); color: #fff; font-weight: 600; font-size: 14px; font-family: inherit; cursor: pointer; transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1); box-shadow: 0 4px 12px rgba(79,70,229,0.25); text-decoration: none; white-space: nowrap; }
  .btn:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(79,70,229,0.35); }
  .btn:active { transform: translateY(0); }
  .btn:focus-visible { outline: 3px solid rgba(79,70,229,0.4); outline-offset: 2px; }
  .btn-ghost { background: #fff; color: var(--text); border: 1px solid var(--border); box-shadow: 0 2px 8px rgba(15,23,42,0.04); }
  .btn-ghost:hover { background: #f8fafc; border-color: #cbd5e1; }

  .card { background: #fff; border-radius: var(--radius); border: 1px solid var(--border); box-shadow: 0 2px 8px rgba(15,23,42,0.04); overflow: hidden; }
  .card-header { padding: 18px 22px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
  .card-header h3 { font-size: 15px; font-weight: 700; }
  .stats-line { font-size: 13px; color: var(--muted); }
  .stats-line strong { color: var(--text); }

  table { width: 100%; border-collapse: collapse; }
  thead th { text-align: left; padding: 13px 22px; background: #f8fafc; font-size: 11.5px; text-transform: uppercase; color: var(--muted); letter-spacing: 0.5px; font-weight: 700; border-bottom: 1px solid var(--border); cursor: pointer; user-select: none; position: relative; }
  thead th[data-sort]:hover { background: #eef2ff; }
  thead th .sort-arrow { display: inline-block; margin-left: 4px; opacity: 0.3; font-size: 10px; }
  thead th.sorted .sort-arrow { opacity: 1; color: var(--primary); }
  tbody td { padding: 14px 22px; border-bottom: 1px solid var(--border); font-size: 14px; }
  tbody tr:last-child td { border-bottom: none; }
  tbody tr { transition: background 0.15s; }
  tbody tr:hover { background: #f8fafc; }
  .parent-cell { display: flex; align-items: center; gap: 12px; }
  .parent-cell .avatar { width: 40px; height: 40px; border-radius: 10px; background: linear-gradient(135deg, #d1fae5, #a7f3d0); color: #047857; font-weight: 700; font-size: 15px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
  .parent-cell .name { font-weight: 600; margin-bottom: 2px; }
  .parent-cell .email { font-size: 12.5px; color: var(--muted); }

  .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
  .badge-green { background: #d1fae5; color: #065f46; }
  .badge-red { background: #fee2e2; color: #991b1b; }
  .badge-blue { background: #dbeafe; color: #1e40af; }
  .children-count { display: inline-flex; align-items: center; gap: 4px; font-size: 13px; color: var(--muted); }

  .row-actions { display: flex; gap: 6px; }
  .icon-btn { width: 32px; height: 32px; border-radius: 8px; border: 1px solid var(--border); background: #fff; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; justify-content: center; transition: all 0.15s; }
  .icon-btn:hover { background: #f1f5f9; border-color: #cbd5e1; }
  .icon-btn.danger:hover { background: #fef2f2; border-color: #fecaca; color: #dc2626; }

  .empty { padding: 60px 24px; text-align: center; color: var(--muted); }
  .empty .emoji { font-size: 56px; margin-bottom: 16px; display: block; opacity: 0.5; }
  .empty strong { display: block; color: var(--text); margin-bottom: 6px; font-size: 16px; }
  .empty small { font-size: 13.5px; }
  .empty .btn { margin-top: 18px; }

  .modal-backdrop { position: fixed; inset: 0; background: rgba(15,23,42,0.5); backdrop-filter: blur(4px); z-index: 200; display: none; align-items: center; justify-content: center; padding: 20px; }
  .modal-backdrop.show { display: flex; animation: fadeIn 0.2s ease; }
  @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
  .modal { background: #fff; border-radius: 20px; width: 100%; max-width: 500px; max-height: 90vh; overflow-y: auto; box-shadow: 0 32px 80px rgba(15,23,42,0.3); animation: modalIn 0.3s cubic-bezier(0.16, 1, 0.3, 1); }
  @keyframes modalIn { from { opacity: 0; transform: translateY(20px) scale(0.96); } to { opacity: 1; transform: translateY(0) scale(1); } }
  .modal-header { padding: 22px 24px 16px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
  .modal-header h3 { font-size: 17px; font-weight: 700; }
  .modal-close { width: 32px; height: 32px; border-radius: 8px; border: none; background: #f1f5f9; cursor: pointer; font-size: 16px; color: var(--muted); display: flex; align-items: center; justify-content: center; transition: all 0.15s; }
  .modal-close:hover { background: #e2e8f0; color: var(--text); }
  .modal-body { padding: 24px; }

  .field { margin-bottom: 16px; }
  .field label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #334155; }
  .field label .req { color: #ef4444; }
  .field input, .field select { width: 100%; padding: 11px 14px; border: 2px solid var(--border); border-radius: 10px; font-size: 14px; font-family: inherit; background: #f8fafc; transition: all 0.2s; }
  .field input:focus, .field select:focus { outline: none; border-color: var(--primary); background: #fff; box-shadow: 0 0 0 4px rgba(79,70,229,0.12); }
  .field small { display: block; font-size: 12px; color: var(--muted); margin-top: 5px; }
  .modal-actions { display: flex; gap: 10px; justify-content: flex-end; padding: 16px 24px; border-top: 1px solid var(--border); background: #f8fafc; }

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

  @media (max-width: 860px) {
    .app { grid-template-columns: 1fr; }
    .mobile-toggle { display: flex; }
    .sidebar { position: fixed; left: 0; top: 0; width: 260px; transform: translateX(-100%); transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1); box-shadow: 4px 0 24px rgba(0,0,0,0.15); }
    .sidebar.open { transform: translateX(0); }
    .main { padding: 24px 20px; }
    .header { margin-top: 44px; }
    .header h1 { font-size: 22px; }
    tbody td, thead th { padding: 12px 14px; font-size: 13px; }
    .parent-cell .email { display: none; }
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
    <a href="parents.php" class="active"><span class="ico">👨‍👩‍👧</span> Parents</a>
    <a href="students.php"><span class="ico">🧑‍🎓</span> Students</a>
    <div class="nav-label">Academics</div>
    <a href="classes.php"><span class="ico">🏫</span> Classes</a>
    <a href="assign_teachers.php"><span class="ico">🔗</span> Assign Teachers</a>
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
      <div><h1>Parents</h1><p>Manage registered parent accounts</p></div>
      <div class="header-actions">
        <div class="user-chip">
          <div class="avatar"><?= htmlspecialchars($initial) ?></div>
          <div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Administrator</small></div>
        </div>
      </div>
    </div>

    <div class="toolbar">
      <form class="search-box" method="get">
        <input type="text" name="q" placeholder="Search by name or email…" value="<?= htmlspecialchars($search) ?>">
      </form>
      <button class="btn" id="openCreate"><span>➕</span> Add Parent</button>
    </div>

    <div class="card">
      <div class="card-header">
        <h3>All Parents</h3>
        <div class="stats-line"><strong><?= $activeCount ?></strong> active · <strong><?= $total ?></strong> total</div>
      </div>

      <?php if (empty($parents)): ?>
        <div class="empty">
          <span class="emoji">👨‍👩‍👧</span>
          <strong><?= $search ? 'No parents match your search' : 'No parents yet' ?></strong>
          <small><?= $search ? 'Try a different query' : 'Add your first parent to get started' ?></small>
          <?php if (!$search): ?>
            <button class="btn" onclick="document.getElementById('openCreate').click()">➕ Add Parent</button>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <table id="parentsTable">
          <thead>
            <tr>
              <th data-sort="name">Parent <span class="sort-arrow">⇅</span></th>
              <th data-sort="phone">Phone <span class="sort-arrow">⇅</span></th>
              <th data-sort="children">Children <span class="sort-arrow">⇅</span></th>
              <th data-sort="lang">Language <span class="sort-arrow">⇅</span></th>
              <th data-sort="status">Status <span class="sort-arrow">⇅</span></th>
              <th style="text-align:right">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($parents as $p): ?>
              <tr>
                <td>
                  <div class="parent-cell">
                    <div class="avatar"><?= strtoupper(substr($p['full_name'], 0, 1)) ?></div>
                    <div>
                      <div class="name"><?= htmlspecialchars($p['full_name']) ?></div>
                      <div class="email"><?= htmlspecialchars($p['email']) ?></div>
                    </div>
                  </div>
                </td>
                <td><?= htmlspecialchars($p['phone'] ?: '—') ?></td>
                <td><span class="children-count">👶 <?= (int)($p['children_count'] ?? 0) ?></span></td>
                <td><span class="badge badge-blue"><?= $langLabels[$p['preferred_lang']] ?? $p['preferred_lang'] ?></span></td>
                <td><span class="badge <?= $p['is_active'] ? 'badge-green' : 'badge-red' ?>"><?= $p['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                <td>
                  <div class="row-actions" style="justify-content:flex-end">
                    <button class="icon-btn" onclick='openEdit(<?= json_encode([
                        "id" => (int)$p["id"],
                        "full_name" => $p["full_name"],
                        "email" => $p["email"],
                        "phone" => $p["phone"] ?? "",
                        "preferred_lang" => $p["preferred_lang"]
                    ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Edit">✏️</button>
                    <form method="post" style="display:inline" onsubmit="return confirm('Toggle status?')">
                      <input type="hidden" name="action" value="toggle">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <button class="icon-btn" type="submit" title="Toggle status">🔄</button>
                    </form>
                    <form method="post" style="display:inline" onsubmit="return confirm('Permanently delete this parent?')">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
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
  </main>
</div>

<div class="modal-backdrop" id="modal">
  <div class="modal" role="dialog" aria-modal="true">
    <div class="modal-header">
      <h3 id="modalTitle">Add Parent</h3>
      <button class="modal-close" id="modalClose" aria-label="Close">✕</button>
    </div>
    <form method="post" id="modalForm">
      <input type="hidden" name="action" id="formAction" value="create">
      <input type="hidden" name="id" id="formId" value="">
      <div class="modal-body">
        <div class="field"><label>Full Name <span class="req">*</span></label><input type="text" id="fullName" name="full_name" required placeholder="John Smith"></div>
        <div class="field"><label>Email <span class="req">*</span></label><input type="email" id="email" name="email" required placeholder="john@example.com"></div>
        <div class="field"><label>Phone</label><input type="text" id="phone" name="phone" placeholder="+1 555 0100"></div>
        <div class="field">
          <label>Preferred Language</label>
          <select id="preferredLang" name="preferred_lang">
            <option value="en">🇬🇧 English</option>
            <option value="fr">🇫🇷 French</option>
            <option value="es">🇪🇸 Spanish</option>
            <option value="sw">🇰🇪 Swahili</option>
          </select>
        </div>
        <div class="field">
          <label>Password <span id="pwHint" class="req">*</span></label>
          <input type="password" id="password" name="password" placeholder="Min 6 characters">
          <small id="pwHelp">Required for new parents. Leave blank to keep current password.</small>
        </div>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" id="cancelBtn">Cancel</button>
        <button type="submit" class="btn" id="saveBtn">Save</button>
      </div>
    </form>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<?php if ($flash): ?>
<script>window.__flash = <?= json_encode($flash) ?>;</script>
<?php endif; ?>

<script>
(function () {
  'use strict';

  const modal = document.getElementById('modal');
  const modalTitle = document.getElementById('modalTitle');
  const modalForm = document.getElementById('modalForm');
  const formAction = document.getElementById('formAction');
  const formId = document.getElementById('formId');
  const fullName = document.getElementById('fullName');
  const email = document.getElementById('email');
  const phone = document.getElementById('phone');
  const preferredLang = document.getElementById('preferredLang');
  const password = document.getElementById('password');
  const pwHint = document.getElementById('pwHint');
  const pwHelp = document.getElementById('pwHelp');
  const openCreate = document.getElementById('openCreate');
  const modalClose = document.getElementById('modalClose');
  const cancelBtn = document.getElementById('cancelBtn');
  const toastContainer = document.getElementById('toastContainer');

  function showToast(type, msg) {
    const toast = document.createElement('div');
    toast.className = 'toast toast-' + type;
    toast.innerHTML = `<span class="toast-icon">${type === 'success' ? '✅' : '⚠️'}</span><span class="toast-msg">${msg}</span>`;
    toastContainer.appendChild(toast);
    setTimeout(() => { toast.classList.add('removing'); setTimeout(() => toast.remove(), 300); }, 4000);
  }

  if (window.__flash) {
    showToast(window.__flash.type, window.__flash.msg);
    if (window.history.replaceState) window.history.replaceState({}, '', window.location.pathname + window.location.search);
  }

  function openModal(mode, data) {
    if (mode === 'create') {
      modalTitle.textContent = 'Add Parent';
      formAction.value = 'create';
      formId.value = '';
      modalForm.reset();
      password.required = true;
      pwHint.style.display = 'inline';
      pwHelp.textContent = 'Required for new parents.';
    } else {
      modalTitle.textContent = 'Edit Parent';
      formAction.value = 'update';
      formId.value = data.id;
      fullName.value = data.full_name;
      email.value = data.email;
      phone.value = data.phone;
      preferredLang.value = data.preferred_lang;
      password.value = '';
      password.required = false;
      pwHint.style.display = 'none';
      pwHelp.textContent = 'Leave blank to keep current password.';
    }
    modal.classList.add('show');
    setTimeout(() => fullName.focus(), 100);
  }

  function closeModal() { modal.classList.remove('show'); }

  openCreate.addEventListener('click', () => openModal('create'));
  modalClose.addEventListener('click', closeModal);
  cancelBtn.addEventListener('click', closeModal);
  modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeModal(); });
  window.openEdit = (data) => openModal('edit', data);

  modalForm.addEventListener('submit', (e) => {
    if (formAction.value === 'create' && password.value.length < 6) {
      e.preventDefault(); showToast('error', 'Password must be at least 6 characters.'); password.focus(); return;
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value)) {
      e.preventDefault(); showToast('error', 'Please enter a valid email address.'); email.focus();
    }
  });

  const toggle = document.getElementById('mobileToggle');
  const sidebar = document.getElementById('sidebar');
  toggle.addEventListener('click', () => sidebar.classList.toggle('open'));
  document.addEventListener('click', (e) => {
    if (window.innerWidth <= 860 && sidebar.classList.contains('open') && !sidebar.contains(e.target) && !toggle.contains(e.target)) sidebar.classList.remove('open');
  });

  const searchInput = document.querySelector('.search-box input');
  let searchTimer;
  searchInput.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => searchInput.form.submit(), 400);
  });

  // Sortable table
  const table = document.getElementById('parentsTable');
  if (table) {
    const tbody = table.querySelector('tbody');
    let sortState = { key: null, dir: 1 };
    table.querySelectorAll('th[data-sort]').forEach((th) => {
      th.addEventListener('click', () => {
        const key = th.dataset.sort;
        sortState.dir = sortState.key === key ? -sortState.dir : 1;
        sortState.key = key;
        table.querySelectorAll('th').forEach((h) => h.classList.remove('sorted'));
        th.classList.add('sorted');
        th.querySelector('.sort-arrow').textContent = sortState.dir > 0 ? '↑' : '↓';
        const rows = Array.from(tbody.querySelectorAll('tr'));
        rows.sort((a, b) => {
          const A = getVal(a, key), B = getVal(b, key);
          if (A < B) return -1 * sortState.dir;
          if (A > B) return 1 * sortState.dir;
          return 0;
        });
        rows.forEach((r) => tbody.appendChild(r));
      });
    });
    function getVal(row, key) {
      const idx = { name: 0, phone: 1, children: 2, lang: 3, status: 4 }[key];
      const cell = row.children[idx];
      return (cell.textContent || '').trim().toLowerCase();
    }
  }
})();
</script>
</body>
</html>