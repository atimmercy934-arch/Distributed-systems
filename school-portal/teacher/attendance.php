<?php
session_start();
if (($_SESSION['role'] ?? '') !== 'teacher') { header('Location: login.php'); exit; }
$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$tid = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT c.id, c.name FROM classes c JOIN class_teachers ct ON ct.class_id = c.id WHERE ct.teacher_id = ?"); $stmt->execute([$tid]); $myClasses = $stmt->fetchAll();
$classId = (int)($_GET['class_id'] ?? ($myClasses[0]['id'] ?? 0)); $date = $_GET['date'] ?? date('Y-m-d');
if ($classId) {
    $chk = $pdo->prepare("SELECT 1 FROM class_teachers WHERE class_id = ? AND teacher_id = ?"); $chk->execute([$classId, $tid]);
    if (!$chk->fetch()) die('Access denied.');
}
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $stmt = $pdo->prepare("INSERT INTO attendance (student_id, class_id, attendance_date, status, recorded_by) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), recorded_by = VALUES(recorded_by)");
    foreach ($_POST['status'] ?? [] as $sid => $status) {
        $stmt->execute([(int)$sid, $classId, $date, $status, $tid]);
    }
    $msg = 'Attendance saved successfully.';
}
$stmt = $pdo->prepare("SELECT s.id, s.full_name, (SELECT status FROM attendance a WHERE a.student_id = s.id AND a.attendance_date = ? AND a.class_id = ?) AS status FROM students s JOIN enrollments e ON e.student_id = s.id WHERE e.class_id = ? AND e.status = 'active' AND s.is_active = 1 ORDER BY s.full_name");
$stmt->execute([$date, $classId, $classId]); $students = $stmt->fetchAll();
$name = $_SESSION['user_name']; $initial = strtoupper(substr($name, 0, 1));
$statusOptions = ['present' => '✅', 'absent' => '❌', 'late' => '⏰', 'excused' => '📝'];
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Attendance — Teacher</title>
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
  .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:32px;flex-wrap:wrap;gap:16px}
  .header h1{font-size:28px;font-weight:800;letter-spacing:-0.025em;margin-bottom:4px}
  .header p{color:var(--muted);font-size:14px}
  .user-chip{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--border);padding:6px 16px 6px 6px;border-radius:100px;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .user-chip .avatar{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#0ea5e9,#06b6d4);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
  .user-chip .info{font-size:13px;line-height:1.3}.user-chip .info strong{display:block;font-weight:600}.user-chip .info small{color:var(--muted);font-size:11px}
  .filter-card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);padding:20px;margin-bottom:20px;display:flex;gap:14px;align-items:end;flex-wrap:wrap;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .field{flex:1;min-width:180px}
  .field label{display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:#334155}
  .field select,.field input{width:100%;padding:11px 14px;border:2px solid var(--border);border-radius:10px;font-size:14px;font-family:inherit;background:#f8fafc;transition:all 0.2s}
  .field select:focus,.field input:focus{outline:none;border-color:var(--primary);background:#fff;box-shadow:0 0 0 4px rgba(14,165,233,0.12)}
  .card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden}
  table{width:100%;border-collapse:collapse}
  thead th{text-align:left;padding:13px 22px;background:#f8fafc;font-size:11.5px;text-transform:uppercase;color:var(--muted);letter-spacing:0.5px;font-weight:700;border-bottom:1px solid var(--border)}
  tbody td{padding:14px 22px;border-bottom:1px solid var(--border);font-size:14px}
  tbody tr:last-child td{border-bottom:none}
  tbody tr:hover{background:#f8fafc}
  .radios{display:flex;gap:10px;flex-wrap:wrap}
  .radios label{display:flex;align-items:center;gap:5px;font-size:13px;cursor:pointer;padding:6px 12px;border:2px solid var(--border);border-radius:8px;background:#f8fafc;transition:all 0.15s;font-weight:500}
  .radios label:hover{border-color:#cbd5e1;background:#fff}
  .radios input[type="radio"]{display:none}
  .radios input[type="radio"]:checked + span{font-weight:700}
  .radios label:has(input:checked){border-color:var(--primary);background:#e0f2fe;color:#0284c7}
  .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 22px;border:none;border-radius:10px;background:linear-gradient(135deg,#0ea5e9,#06b6d4);color:#fff;font-weight:600;font-size:14px;font-family:inherit;cursor:pointer;transition:all 0.2s;box-shadow:0 4px 12px rgba(14,165,233,0.25);margin-top:18px}
  .btn:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(14,165,233,0.35)}
  .alert-success{background:#d1fae5;color:#065f46;border:1px solid #a7f3d0;padding:14px 18px;border-radius:12px;font-size:14px;margin-bottom:20px}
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
    <div class="brand"><div class="brand-icon">🍎</div><div class="brand-text"><span>School Portal</span><small>Teacher</small></div></div>
    <div class="nav-label">Overview</div>
    <a href="dashboard.php"><span class="ico">📊</span> Dashboard</a>
    <a href="classes.php"><span class="ico">🏫</span> My Classes</a>
    <div class="nav-label">Engage</div>
    <a href="conversations.php"><span class="ico">💬</span> Messages</a>
    <a href="announcements.php"><span class="ico">📢</span> Announcements</a>
    <a href="assignments.php"><span class="ico">📝</span> Assignments</a>
    <a href="attendance.php" class="active"><span class="ico">✅</span> Attendance</a>
    <div class="nav-label">Account</div>
    <a href="notifications.php"><span class="ico">🔔</span> Notifications</a>
    <a href="profile.php"><span class="ico">⚙️</span> Profile</a>
    <div class="spacer"></div>
    <a href="../logout.php" class="logout"><span class="ico">🚪</span> Sign Out</a>
  </aside>
  <main class="main">
    <div class="header"><div><h1>Take Attendance</h1><p>Record daily presence</p></div>
      <div class="user-chip"><div class="avatar"><?= htmlspecialchars($initial) ?></div><div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Teacher</small></div></div>
    </div>
    <?php if ($msg): ?><div class="alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <form method="get" class="filter-card">
      <div class="field"><label>Class</label><select name="class_id" onchange="this.form.submit()">
        <?php foreach ($myClasses as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $c['id'] == $classId ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?>
      </select></div>
      <div class="field"><label>Date</label><input type="date" name="date" value="<?= htmlspecialchars($date) ?>" onchange="this.form.submit()"></div>
    </form>
    <?php if (empty($students)): ?>
      <div class="card"><div class="empty"><span class="emoji">✅</span><strong>No students</strong><small>No students enrolled in this class</small></div></div>
    <?php else: ?>
      <form method="post">
        <div class="card">
          <table><thead><tr><th>Student</th><th>Status</th></tr></thead><tbody>
          <?php foreach ($students as $s): $cur = $s['status'] ?? 'present'; ?>
            <tr>
              <td><strong><?= htmlspecialchars($s['full_name']) ?></strong></td>
              <td><div class="radios">
                <?php foreach ($statusOptions as $opt => $emoji): ?>
                  <label><input type="radio" name="status[<?= (int)$s['id'] ?>]" value="<?= $opt ?>" <?= $cur === $opt ? 'checked' : '' ?>><span><?= $emoji ?> <?= ucfirst($opt) ?></span></label>
                <?php endforeach; ?>
              </div></td>
            </tr>
          <?php endforeach; ?>
          </tbody></table>
        </div>
        <button class="btn" type="submit">✅ Save Attendance</button>
      </form>
    <?php endif; ?>
  </main>
</div>
<script>
(function(){const t=document.getElementById('mobileToggle'),s=document.getElementById('sidebar');t.addEventListener('click',()=>s.classList.toggle('open'));document.addEventListener('click',(e)=>{if(window.innerWidth<=860&&s.classList.contains('open')&&!s.contains(e.target)&&!t.contains(e.target))s.classList.remove('open')});})();
</script>
</body></html>