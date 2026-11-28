<?php
session_start();
if (($_SESSION['role'] ?? '') !== 'teacher') { header('Location: login.php'); exit; }

$pdo = new PDO("mysql:host=localhost;dbname=school_portal;charset=utf8mb4", 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$tid = $_SESSION['user_id'];

$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $classId = (int)($_POST['class_id'] ?? 0);
            $subject = trim($_POST['subject'] ?? '');
            $assessment = trim($_POST['assessment_name'] ?? '');
            $maxScore = (float)($_POST['max_score'] ?? 100);
            $term = trim($_POST['term'] ?? '');
            $scores = $_POST['scores'] ?? [];

            if (!$classId || $subject === '' || $assessment === '') throw new Exception('Class, subject and assessment name are required.');
            if ($maxScore <= 0) throw new Exception('Max score must be greater than 0.');

            // Verify teacher teaches this class
            $chk = $pdo->prepare("SELECT 1 FROM class_teachers WHERE class_id = ? AND teacher_id = ?");
            $chk->execute([$classId, $tid]);
            if (!$chk->fetch()) throw new Exception('You do not teach this class.');

            $pdo->beginTransaction();
            $inserted = 0;
            foreach ($scores as $sid => $scoreVal) {
                if ($scoreVal === '' || !is_numeric($scoreVal)) continue;
                $score = (float)$scoreVal;
                if ($score < 0 || $score > $maxScore) continue;
                $pdo->prepare("INSERT INTO grades (student_id, class_id, teacher_id, subject, assessment_name, score, max_score, term) VALUES (?,?,?,?,?,?,?,?)")
                    ->execute([(int)$sid, $classId, $tid, $subject, $assessment, $score, $maxScore, $term ?: null]);
                $inserted++;
            }
            $pdo->commit();

            $flash = ['type' => 'success', 'msg' => "Grades saved for $inserted student(s)."];
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM grades WHERE id = ? AND teacher_id = ?")->execute([$id, $tid]);
            $flash = ['type' => 'success', 'msg' => 'Grade deleted.'];
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $flash = ['type' => 'error', 'msg' => $e->getMessage()];
    }
}

$myClasses = $pdo->prepare("SELECT c.id, c.name, c.academic_year FROM classes c JOIN class_teachers ct ON ct.class_id = c.id WHERE ct.teacher_id = ? ORDER BY c.name");
$myClasses->execute([$tid]); $myClasses = $myClasses->fetchAll();

$classId = (int)($_GET['class_id'] ?? ($myClasses[0]['id'] ?? 0));
$students = [];
if ($classId) {
    $chk = $pdo->prepare("SELECT 1 FROM class_teachers WHERE class_id = ? AND teacher_id = ?");
    $chk->execute([$classId, $tid]);
    if ($chk->fetch()) {
        $stmt = $pdo->prepare("SELECT s.id, s.full_name, s.admission_no FROM students s JOIN enrollments e ON e.student_id = s.id WHERE e.class_id = ? AND e.status = 'active' AND s.is_active = 1 ORDER BY s.full_name");
        $stmt->execute([$classId]); $students = $stmt->fetchAll();
    }
}

$recentGrades = $pdo->prepare("
    SELECT g.*, s.full_name AS student_name, c.name AS class_name
    FROM grades g
    JOIN students s ON s.id = g.student_id
    JOIN classes c ON c.id = g.class_id
    WHERE g.teacher_id = ?
    ORDER BY g.recorded_at DESC
    LIMIT 30
");
$recentGrades->execute([$tid]); $recentGrades = $recentGrades->fetchAll();

$name = $_SESSION['user_name']; $initial = strtoupper(substr($name, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Grades — Teacher</title>
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  :root{--primary:#0ea5e9;--bg:#f8fafc;--text:#0f172a;--muted:#64748b;--border:#e2e8f0;--success:#10b981;--danger:#ef4444;--radius:16px}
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
  .sidebar a{display:flex;align-items:center;gap:12px;color:#bae6fd;text-decoration:none;padding:10px 12px;border-radius:10px;font-size:14px;font-weight:500;transition:all 0.2s}
  .sidebar a .ico{font-size:16px;width:20px;text-align:center;flex-shrink:0}
  .sidebar a:hover{background:rgba(255,255,255,0.08);color:#fff;transform:translateX(2px)}
  .sidebar a.active{background:linear-gradient(135deg,#0ea5e9,#06b6d4);color:#fff;font-weight:600;box-shadow:0 8px 20px rgba(14,165,233,0.4)}
  .sidebar .spacer{flex:1}
  .sidebar a.logout{background:rgba(239,68,68,0.12);color:#fca5a5;margin-top:8px}
  .sidebar a.logout:hover{background:rgba(239,68,68,0.25);color:#fff}
  .main{padding:32px 40px 60px;max-width:1400px;width:100%}
  .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:24px;flex-wrap:wrap;gap:16px}
  .header h1{font-size:28px;font-weight:800;letter-spacing:-0.025em;margin-bottom:4px}
  .header p{color:var(--muted);font-size:14px}
  .user-chip{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--border);padding:6px 16px 6px 6px;border-radius:100px;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .user-chip .avatar{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#0ea5e9,#06b6d4);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
  .user-chip .info{font-size:13px;line-height:1.3}
  .user-chip .info strong{display:block;font-weight:600}
  .user-chip .info small{color:var(--muted);font-size:11px}
  .card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden;margin-bottom:24px}
  .card-header{padding:18px 22px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center}
  .card-header h3{font-size:15px;font-weight:700}
  .card-body{padding:22px}
  .field{margin-bottom:16px}
  .field label{display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:#334155}
  .field label .req{color:#ef4444}
  .field input,.field select{width:100%;padding:11px 14px;border:2px solid var(--border);border-radius:10px;font-size:14px;font-family:inherit;background:#f8fafc;transition:all 0.2s}
  .field input:focus,.field select:focus{outline:none;border-color:var(--primary);background:#fff;box-shadow:0 0 0 4px rgba(14,165,233,0.12)}
  .form-row{display:grid;grid-template-columns:1fr 1fr;gap:14px}
  .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:11px 22px;border:none;border-radius:10px;background:linear-gradient(135deg,#0ea5e9,#06b6d4);color:#fff;font-weight:600;font-size:14px;font-family:inherit;cursor:pointer;transition:all 0.2s;box-shadow:0 4px 12px rgba(14,165,233,0.25);text-decoration:none;white-space:nowrap}
  .btn:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(14,165,233,0.35)}
  .btn-block{width:100%}
  .btn-sm{padding:7px 14px;font-size:12.5px;border-radius:8px}
  .btn-ghost{background:#fff;color:var(--text);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .btn-ghost:hover{background:#f8fafc;border-color:#cbd5e1}
  .alert{padding:14px 18px;border-radius:12px;font-size:14px;margin-bottom:20px}
  .alert-success{background:#d1fae5;color:#065f46;border:1px solid #a7f3d0}
  .alert-error{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
  table{width:100%;border-collapse:collapse}
  thead th{text-align:left;padding:13px 22px;background:#f8fafc;font-size:11.5px;text-transform:uppercase;color:var(--muted);letter-spacing:0.5px;font-weight:700;border-bottom:1px solid var(--border)}
  tbody td{padding:14px 22px;border-bottom:1px solid var(--border);font-size:14px;vertical-align:middle}
  tbody tr:last-child td{border-bottom:none}
  tbody tr:hover{background:#f8fafc}
  .score-input{width:90px;padding:7px 10px;border:2px solid var(--border);border-radius:8px;font-size:14px;font-family:inherit;background:#f8fafc;text-align:center;font-weight:600}
  .score-input:focus{outline:none;border-color:var(--primary);background:#fff;box-shadow:0 0 0 3px rgba(14,165,233,0.12)}
  .grade-badge{display:inline-block;padding:4px 10px;border-radius:8px;font-size:12px;font-weight:700}
  .g-a{background:#d1fae5;color:#065f46}
  .g-b{background:#dbeafe;color:#1e40af}
  .g-c{background:#fef3c7;color:#92400e}
  .g-d{background:#fed7aa;color:#9a3412}
  .g-f{background:#fee2e2;color:#991b1b}
  .icon-btn{width:32px;height:32px;border-radius:8px;border:1px solid var(--border);background:#fff;cursor:pointer;font-size:14px;display:inline-flex;align-items:center;justify-content:center;transition:all 0.15s}
  .icon-btn:hover{background:#f1f5f9;border-color:#cbd5e1}
  .icon-btn.danger:hover{background:#fef2f2;border-color:#fecaca;color:#dc2626}
  .empty{padding:60px 24px;text-align:center;color:var(--muted)}
  .empty .emoji{font-size:56px;margin-bottom:16px;display:block;opacity:0.5}
  .empty strong{display:block;color:var(--text);margin-bottom:6px;font-size:16px}
  .empty small{font-size:13.5px}
  .mobile-toggle{display:none;position:fixed;top:16px;left:16px;z-index:100;width:44px;height:44px;border-radius:12px;background:#fff;border:1px solid var(--border);box-shadow:0 4px 12px rgba(15,23,42,0.1);cursor:pointer;font-size:20px;align-items:center;justify-content:center}
  @media(max-width:860px){
    .app{grid-template-columns:1fr}
    .mobile-toggle{display:flex}
    .sidebar{position:fixed;left:0;top:0;width:260px;transform:translateX(-100%);transition:transform 0.3s}
    .sidebar.open{transform:translateX(0);box-shadow:4px 0 24px rgba(0,0,0,0.15)}
    .main{padding:24px 20px}
    .header{margin-top:44px}
    .header h1{font-size:22px}
    .form-row{grid-template-columns:1fr}
    tbody td,thead th{padding:12px 14px;font-size:13px}
  }
  @media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:0.01ms!important;transition-duration:0.01ms!important}}
</style>
</head>
<body>
<button class="mobile-toggle" id="mobileToggle" aria-label="Toggle sidebar">☰</button>

<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <div class="brand-icon">🍎</div>
      <div class="brand-text"><span>School Portal</span><small>Teacher</small></div>
    </div>
    <div class="nav-label">Overview</div>
    <a href="dashboard.php"><span class="ico">📊</span> Dashboard</a>
    <a href="classes.php"><span class="ico">🏫</span> My Classes</a>
    <div class="nav-label">Engage</div>
    <a href="conversations.php"><span class="ico">💬</span> Messages</a>
    <a href="announcements.php"><span class="ico">📢</span> Announcements</a>
    <a href="assignments.php"><span class="ico">📝</span> Assignments</a>
    <a href="attendance.php"><span class="ico">✅</span> Attendance</a>
    <a href="grades.php" class="active"><span class="ico">🎯</span> Grades</a>
    <div class="nav-label">Account</div>
    <a href="notifications.php"><span class="ico">🔔</span> Notifications</a>
    <a href="profile.php"><span class="ico">⚙️</span> Profile</a>
    <div class="spacer"></div>
    <a href="../logout.php" class="logout"><span class="ico">🚪</span> Sign Out</a>
  </aside>

  <main class="main">
    <div class="header">
      <div><h1>Grades &amp; Marks</h1><p>Upload and manage student scores</p></div>
      <div class="user-chip">
        <div class="avatar"><?= htmlspecialchars($initial) ?></div>
        <div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Teacher</small></div>
      </div>
    </div>

    <?php if ($flash): ?>
      <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($flash['msg']) ?></div>
    <?php endif; ?>

    <!-- Upload form -->
    <div class="card">
      <div class="card-header"><h3>📝 Upload Grades</h3></div>
      <div class="card-body">
        <?php if (empty($myClasses)): ?>
          <div class="empty"><span class="emoji">🏫</span><strong>No classes assigned</strong></div>
        <?php else: ?>
          <form method="get" style="margin-bottom:16px">
            <div class="field" style="max-width:400px">
              <label>Select Class</label>
              <select name="class_id" onchange="this.form.submit()">
                <?php foreach ($myClasses as $c): ?>
                  <option value="<?= (int)$c['id'] ?>" <?= $c['id'] == $classId ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['name'] . ' · ' . $c['academic_year']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </form>

          <?php if (empty($students)): ?>
            <div class="empty"><span class="emoji">🧑‍🎓</span><strong>No students in this class</strong></div>
          <?php else: ?>
            <form method="post">
              <input type="hidden" name="action" value="create">
              <input type="hidden" name="class_id" value="<?= $classId ?>">
              <div class="form-row">
                <div class="field"><label>Subject <span class="req">*</span></label><input name="subject" required placeholder="e.g. Mathematics"></div>
                <div class="field"><label>Assessment <span class="req">*</span></label><input name="assessment_name" required placeholder="e.g. Mid-term Test"></div>
              </div>
              <div class="form-row">
                <div class="field"><label>Max Score</label><input type="number" name="max_score" value="100" min="1" step="0.01" required></div>
                <div class="field"><label>Term</label><input name="term" placeholder="e.g. Term 1 2025"></div>
              </div>

              <table style="margin-top:16px">
                <thead><tr><th>Student</th><th>Admission No</th><th>Score</th></tr></thead>
                <tbody>
                <?php foreach ($students as $s): ?>
                  <tr>
                    <td><strong><?= htmlspecialchars($s['full_name']) ?></strong></td>
                    <td><?= htmlspecialchars($s['admission_no']) ?></td>
                    <td><input type="number" name="scores[<?= (int)$s['id'] ?>]" class="score-input" min="0" step="0.01" placeholder="—"></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>

              <button class="btn" style="margin-top:20px" type="submit">💾 Save All Grades</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- Recent grades -->
    <div class="card">
      <div class="card-header"><h3>Recent Grades</h3></div>
      <?php if (empty($recentGrades)): ?>
        <div class="empty"><span class="emoji">🎯</span><strong>No grades recorded yet</strong><small>Upload your first set of scores above</small></div>
      <?php else: ?>
        <table>
          <thead><tr><th>Student</th><th>Class</th><th>Subject</th><th>Assessment</th><th>Score</th><th>Grade</th><th>Date</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($recentGrades as $g):
            $pct = $g['max_score'] > 0 ? ($g['score'] / $g['max_score']) * 100 : 0;
            $letter = $pct >= 90 ? 'A' : ($pct >= 80 ? 'B' : ($pct >= 70 ? 'C' : ($pct >= 60 ? 'D' : 'F')));
            $cls = strtolower($letter);
          ?>
            <tr>
              <td><strong><?= htmlspecialchars($g['student_name']) ?></strong></td>
              <td><?= htmlspecialchars($g['class_name']) ?></td>
              <td><?= htmlspecialchars($g['subject']) ?></td>
              <td><?= htmlspecialchars($g['assessment_name']) ?></td>
              <td><strong><?= number_format($g['score'], 1) ?></strong> / <?= number_format($g['max_score'], 1) ?></td>
              <td><span class="grade-badge g-<?= $cls ?>"><?= $letter ?> · <?= round($pct) ?>%</span></td>
              <td><?= date('M j', strtotime($g['recorded_at'])) ?></td>
              <td>
                <form method="post" onsubmit="return confirm('Delete this grade?')" style="display:inline">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                  <button class="icon-btn danger" type="submit" title="Delete">🗑️</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </main>
</div>

<script>
(function(){
  const t = document.getElementById('mobileToggle'), s = document.getElementById('sidebar');
  t.addEventListener('click', () => s.classList.toggle('open'));
  document.addEventListener('click', (e) => {
    if (window.innerWidth <= 860 && s.classList.contains('open') && !s.contains(e.target) && !t.contains(e.target)) s.classList.remove('open');
  });
})();
</script>
</body>
</html>