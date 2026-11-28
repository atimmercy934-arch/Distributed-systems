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

// --- Delete a single grade ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    try {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM grades WHERE id = ?")->execute([$id]);
        $flash = ['type' => 'success', 'msg' => 'Grade deleted.'];
    } catch (Exception $e) {
        $flash = ['type' => 'error', 'msg' => 'Could not delete grade.'];
    }
}

// --- Build filter query ---
$filterClass   = (int) ($_GET['class_id'] ?? 0);
$filterTeacher = (int) ($_GET['teacher_id'] ?? 0);
$filterSubject = trim($_GET['subject'] ?? '');
$search        = trim($_GET['q'] ?? '');

$sql = "
    SELECT g.id, g.score, g.max_score, g.subject, g.assessment_name, g.term, g.recorded_at,
           s.full_name AS student_name, s.admission_no,
           c.name AS class_name, c.academic_year,
           t.full_name AS teacher_name
    FROM grades g
    JOIN students s ON s.id = g.student_id
    JOIN classes c ON c.id = g.class_id
    JOIN teachers t ON t.id = g.teacher_id
    WHERE 1=1
";
$params = [];

if ($filterClass > 0)   { $sql .= " AND g.class_id = ?";   $params[] = $filterClass; }
if ($filterTeacher > 0) { $sql .= " AND g.teacher_id = ?"; $params[] = $filterTeacher; }
if ($filterSubject !== '') { $sql .= " AND g.subject = ?"; $params[] = $filterSubject; }
if ($search !== '') {
    $sql .= " AND (s.full_name LIKE ? OR s.admission_no LIKE ? OR g.assessment_name LIKE ?)";
    $like = "%$search%";
    $params[] = $like; $params[] = $like; $params[] = $like;
}
$sql .= " ORDER BY g.recorded_at DESC LIMIT 500";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$grades = $stmt->fetchAll();

// --- Filter dropdown options ---
$classes  = $pdo->query("SELECT id, name FROM classes ORDER BY name")->fetchAll();
$teachers = $pdo->query("SELECT id, full_name FROM teachers WHERE is_active=1 ORDER BY full_name")->fetchAll();
$subjects = $pdo->query("SELECT DISTINCT subject FROM grades WHERE subject IS NOT NULL AND subject <> '' ORDER BY subject")->fetchAll();

// --- School-wide stats ---
$statTotal = (int) $pdo->query("SELECT COUNT(*) FROM grades")->fetchColumn();

$statAvg = $pdo->query("
    SELECT AVG(score / NULLIF(max_score,0) * 100) FROM grades WHERE max_score > 0
")->fetchColumn();
$statAvg = $statAvg !== null ? round((float)$statAvg, 1) : 0;

$statStudents = (int) $pdo->query("
    SELECT COUNT(DISTINCT student_id) FROM grades
")->fetchColumn();

$statSubjects = (int) $pdo->query("
    SELECT COUNT(DISTINCT subject) FROM grades WHERE subject IS NOT NULL AND subject <> ''
")->fetchColumn();

// Subject averages for top-N chart
$subjectAverages = $pdo->query("
    SELECT subject, COUNT(*) AS n, AVG(score / NULLIF(max_score,0) * 100) AS avg_pct
    FROM grades
    WHERE subject IS NOT NULL AND subject <> '' AND max_score > 0
    GROUP BY subject
    ORDER BY avg_pct DESC
    LIMIT 8
")->fetchAll();

// Grade distribution (A/B/C/D/F counts)
$distribution = ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'F' => 0];
foreach ($pdo->query("SELECT score, max_score FROM grades WHERE max_score > 0") as $r) {
    $pct = ((float)$r['score'] / (float)$r['max_score']) * 100;
    if ($pct >= 90) $distribution['A']++;
    elseif ($pct >= 80) $distribution['B']++;
    elseif ($pct >= 70) $distribution['C']++;
    elseif ($pct >= 60) $distribution['D']++;
    else $distribution['F']++;
}

$name = $_SESSION['user_name'];
$initial = strtoupper(substr($name, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Grades Overview — Admin</title>
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  :root{--primary:#4f46e5;--bg:#f8fafc;--text:#0f172a;--muted:#64748b;--border:#e2e8f0;--success:#10b981;--danger:#ef4444;--radius:16px}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:15px;line-height:1.5;background:var(--bg);color:var(--text);-webkit-font-smoothing:antialiased}

  .app{display:grid;grid-template-columns:260px 1fr;min-height:100vh}
  .sidebar{background:linear-gradient(180deg,#1e1b4b 0%,#312e81 55%,#1e1b4b 100%);color:#e0e7ff;padding:28px 18px;display:flex;flex-direction:column;gap:4px;position:sticky;top:0;height:100vh;overflow-y:auto;z-index:10}
  .sidebar::-webkit-scrollbar{width:6px}
  .sidebar::-webkit-scrollbar-thumb{background:rgba(255,255,255,0.15);border-radius:3px}
  .brand{display:flex;align-items:center;gap:12px;padding:0 10px 22px;margin-bottom:12px;border-bottom:1px solid rgba(255,255,255,0.1)}
  .brand-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#6366f1,#8b5cf6);font-size:22px;box-shadow:0 8px 20px rgba(99,102,241,0.4);flex-shrink:0}
  .brand-text{display:flex;flex-direction:column;line-height:1.2}
  .brand-text span{font-size:16px;font-weight:700;color:#fff}
  .brand-text small{font-size:10.5px;color:#a5b4fc;font-weight:500;letter-spacing:0.6px;text-transform:uppercase}
  .nav-label{font-size:10.5px;font-weight:700;color:#818cf8;text-transform:uppercase;letter-spacing:1px;padding:16px 12px 6px}
  .sidebar a{display:flex;align-items:center;gap:12px;color:#c7d2fe;text-decoration:none;padding:10px 12px;border-radius:10px;font-size:14px;font-weight:500;transition:all 0.2s}
  .sidebar a .ico{font-size:16px;width:20px;text-align:center;flex-shrink:0}
  .sidebar a:hover{background:rgba(255,255,255,0.08);color:#fff;transform:translateX(2px)}
  .sidebar a.active{background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;font-weight:600;box-shadow:0 8px 20px rgba(79,70,229,0.4)}
  .sidebar .spacer{flex:1}
  .sidebar a.logout{background:rgba(239,68,68,0.12);color:#fca5a5;margin-top:8px}
  .sidebar a.logout:hover{background:rgba(239,68,68,0.25);color:#fff}

  .main{padding:32px 40px 60px;max-width:1500px;width:100%}
  .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:24px;flex-wrap:wrap;gap:16px}
  .header h1{font-size:28px;font-weight:800;letter-spacing:-0.025em;margin-bottom:4px}
  .header p{color:var(--muted);font-size:14px}
  .user-chip{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--border);padding:6px 16px 6px 6px;border-radius:100px;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .user-chip .avatar{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#4f46e5,#7c3aed);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
  .user-chip .info{font-size:13px;line-height:1.3}
  .user-chip .info strong{display:block;font-weight:600}
  .user-chip .info small{color:var(--muted);font-size:11px}

  /* Stats row */
  .stats-row{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:24px}
  .mini-stat{background:#fff;border-radius:14px;padding:18px 20px;border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);position:relative;overflow:hidden;transition:all 0.2s}
  .mini-stat::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:var(--tint)}
  .mini-stat:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(15,23,42,0.08)}
  .mini-stat .lbl{font-size:11.5px;color:var(--muted);font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px}
  .mini-stat .val{font-size:28px;font-weight:800;letter-spacing:-0.02em;line-height:1;font-variant-numeric:tabular-nums}
  .mini-stat.a{--tint:linear-gradient(90deg,#4f46e5,#7c3aed)}
  .mini-stat.b{--tint:linear-gradient(90deg,#0ea5e9,#06b6d4)}
  .mini-stat.c{--tint:linear-gradient(90deg,#10b981,#059669)}
  .mini-stat.d{--tint:linear-gradient(90deg,#f43f5e,#e11d48)}

  /* Two-column mini analytics */
  .analytics{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px}
  .card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden}
  .card-header{padding:16px 20px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center}
  .card-header h3{font-size:14.5px;font-weight:700}
  .card-body{padding:18px 20px}

  /* Bar chart (subject averages) */
  .bar-row{margin-bottom:14px}
  .bar-row:last-child{margin-bottom:0}
  .bar-head{display:flex;justify-content:space-between;font-size:12.5px;margin-bottom:6px}
  .bar-head strong{font-weight:600;color:var(--text)}
  .bar-head span{color:var(--muted);font-weight:600}
  .bar-track{height:8px;background:#f1f5f9;border-radius:100px;overflow:hidden}
  .bar-fill{height:100%;background:linear-gradient(90deg,#4f46e5,#7c3aed);border-radius:100px;transition:width 0.8s cubic-bezier(0.16,1,0.3,1)}

  /* Grade distribution */
  .dist-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:8px}
  .dist-cell{text-align:center;padding:14px 6px;border-radius:10px;background:#f8fafc;border:1px solid var(--border)}
  .dist-cell .letter{font-size:20px;font-weight:800;line-height:1;margin-bottom:4px}
  .dist-cell .count{font-size:14px;font-weight:700;color:var(--muted)}
  .dist-cell.a{background:#d1fae5;border-color:#a7f3d0}.dist-cell.a .letter{color:#065f46}
  .dist-cell.b{background:#dbeafe;border-color:#bfdbfe}.dist-cell.b .letter{color:#1e40af}
  .dist-cell.c{background:#fef3c7;border-color:#fde68a}.dist-cell.c .letter{color:#92400e}
  .dist-cell.d{background:#fed7aa;border-color:#fdba74}.dist-cell.d .letter{color:#9a3412}
  .dist-cell.f{background:#fee2e2;border-color:#fecaca}.dist-cell.f .letter{color:#991b1b}

  /* Filters */
  .filters{background:#fff;border-radius:var(--radius);border:1px solid var(--border);padding:18px 20px;margin-bottom:20px;box-shadow:0 2px 8px rgba(15,23,42,0.04);display:grid;grid-template-columns:1fr 1fr 1fr 2fr auto;gap:12px;align-items:end}
  .f-field label{display:block;font-size:12px;font-weight:600;margin-bottom:5px;color:#334155;text-transform:uppercase;letter-spacing:0.3px}
  .f-field select,.f-field input{width:100%;padding:10px 12px;border:2px solid var(--border);border-radius:10px;font-size:13.5px;font-family:inherit;background:#f8fafc;transition:all 0.2s}
  .f-field select:focus,.f-field input:focus{outline:none;border-color:var(--primary);background:#fff;box-shadow:0 0 0 3px rgba(79,70,229,0.12)}
  .btn-clear{display:inline-flex;align-items:center;gap:6px;padding:10px 16px;border:1.5px solid var(--border);border-radius:10px;background:#fff;color:var(--muted);font-size:13px;font-weight:600;font-family:inherit;cursor:pointer;transition:all 0.15s;text-decoration:none;white-space:nowrap}
  .btn-clear:hover{background:#f8fafc;border-color:#cbd5e1;color:var(--text)}

  /* Table */
  .table-card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden}
  .table-card-header{padding:16px 22px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px}
  .table-card-header h3{font-size:15px;font-weight:700}
  .table-card-header .count{font-size:13px;color:var(--muted)}
  .table-card-header .count strong{color:var(--text)}

  table{width:100%;border-collapse:collapse}
  thead th{text-align:left;padding:12px 16px;background:#f8fafc;font-size:11.5px;text-transform:uppercase;color:var(--muted);letter-spacing:0.5px;font-weight:700;border-bottom:1px solid var(--border);cursor:pointer;user-select:none;position:relative;transition:background 0.15s}
  thead th[data-sort]:hover{background:#eef2ff}
  thead th .sort-arrow{display:inline-block;margin-left:4px;opacity:0.3;font-size:10px}
  thead th.sorted .sort-arrow{opacity:1;color:var(--primary)}
  tbody td{padding:12px 16px;border-bottom:1px solid var(--border);font-size:13.5px;vertical-align:middle}
  tbody tr:last-child td{border-bottom:none}
  tbody tr{transition:background 0.15s}
  tbody tr:hover{background:#f8fafc}

  .student-cell{display:flex;align-items:center;gap:10px}
  .student-cell .avatar{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,#dbeafe,#bfdbfe);color:#1e40af;font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
  .student-cell strong{font-weight:600;display:block;font-size:13.5px}
  .student-cell small{color:var(--muted);font-size:11.5px}

  .grade-badge{display:inline-block;padding:3px 9px;border-radius:7px;font-size:11.5px;font-weight:700}
  .g-a{background:#d1fae5;color:#065f46}
  .g-b{background:#dbeafe;color:#1e40af}
  .g-c{background:#fef3c7;color:#92400e}
  .g-d{background:#fed7aa;color:#9a3412}
  .g-f{background:#fee2e2;color:#991b1b}

  .score-cell{font-variant-numeric:tabular-nums}
  .score-cell strong{font-weight:700;color:var(--text)}
  .score-cell small{color:var(--muted)}

  .icon-btn{width:30px;height:30px;border-radius:7px;border:1px solid var(--border);background:#fff;cursor:pointer;font-size:13px;display:inline-flex;align-items:center;justify-content:center;transition:all 0.15s}
  .icon-btn.danger:hover{background:#fef2f2;border-color:#fecaca;color:#dc2626}

  .empty{padding:60px 24px;text-align:center;color:var(--muted)}
  .empty .emoji{font-size:56px;margin-bottom:16px;display:block;opacity:0.5}
  .empty strong{display:block;color:var(--text);margin-bottom:6px;font-size:16px}
  .empty small{font-size:13.5px}

  /* Toast */
  .toast-container{position:fixed;top:20px;right:20px;z-index:300;display:flex;flex-direction:column;gap:10px}
  .toast{display:flex;align-items:center;gap:12px;padding:14px 18px;border-radius:12px;background:#fff;border:1px solid var(--border);box-shadow:0 8px 24px rgba(15,23,42,0.15);font-size:14px;font-weight:500;min-width:280px;max-width:400px;animation:toastIn 0.35s cubic-bezier(0.16,1,0.3,1)}
  @keyframes toastIn{from{opacity:0;transform:translateX(60px)}to{opacity:1;transform:translateX(0)}}
  .toast.removing{animation:toastOut 0.3s cubic-bezier(0.4,0,1,1) forwards}
  @keyframes toastOut{to{opacity:0;transform:translateX(60px)}}
  .toast-success{border-left:4px solid var(--success)}
  .toast-error{border-left:4px solid var(--danger)}
  .toast-icon{font-size:20px;flex-shrink:0}

  .mobile-toggle{display:none;position:fixed;top:16px;left:16px;z-index:100;width:44px;height:44px;border-radius:12px;background:#fff;border:1px solid var(--border);box-shadow:0 4px 12px rgba(15,23,42,0.1);cursor:pointer;font-size:20px;align-items:center;justify-content:center}

  @media(max-width:1200px){
    .filters{grid-template-columns:1fr 1fr 1fr}
    .analytics{grid-template-columns:1fr}
  }
  @media(max-width:900px){
    .stats-row{grid-template-columns:repeat(2,1fr)}
  }
  @media(max-width:860px){
    .app{grid-template-columns:1fr}
    .mobile-toggle{display:flex}
    .sidebar{position:fixed;left:0;top:0;width:260px;transform:translateX(-100%);transition:transform 0.3s}
    .sidebar.open{transform:translateX(0);box-shadow:4px 0 24px rgba(0,0,0,0.15)}
    .main{padding:24px 16px}
    .header{margin-top:44px}
    .header h1{font-size:22px}
    .filters{grid-template-columns:1fr 1fr}
    thead th,tbody td{padding:10px 12px;font-size:12.5px}
    .student-cell small{display:none}
    .dist-grid{grid-template-columns:repeat(5,1fr);gap:4px}
    .dist-cell{padding:10px 4px}
    .dist-cell .letter{font-size:16px}
    .dist-cell .count{font-size:12px}
  }
  @media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:0.01ms!important;transition-duration:0.01ms!important}}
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
    <a href="link_parents.php"><span class="ico">👪</span> Link Parents</a>
    <div class="nav-label">Academics</div>
    <a href="classes.php"><span class="ico">🏫</span> Classes</a>
    <a href="assign_teachers.php"><span class="ico">🔗</span> Assign Teachers</a>
    <a href="enroll_students.php"><span class="ico">📝</span> Enroll Students</a>
    <a href="grades_overview.php" class="active"><span class="ico">🎯</span> Grades Overview</a>
    <div class="nav-label">System</div>
    <a href="notifications.php"><span class="ico">🔔</span> Notifications</a>
    <a href="audit_log.php"><span class="ico">📋</span> Audit Log</a>
    <a href="profile.php"><span class="ico">⚙️</span> Profile</a>
    <div class="spacer"></div>
    <a href="../logout.php" class="logout"><span class="ico">🚪</span> Sign Out</a>
  </aside>

  <main class="main">
    <div class="header">
      <div>
        <h1>Grades Overview</h1>
        <p>Every grade across the school in one place</p>
      </div>
      <div class="user-chip">
        <div class="avatar"><?= htmlspecialchars($initial) ?></div>
        <div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Administrator</small></div>
      </div>
    </div>

    <!-- Top stats -->
    <div class="stats-row">
      <div class="mini-stat a"><div class="lbl">Total Grades</div><div class="val"><?= number_format($statTotal) ?></div></div>
      <div class="mini-stat b"><div class="lbl">School Average</div><div class="val"><?= $statAvg ?>%</div></div>
      <div class="mini-stat c"><div class="lbl">Students Graded</div><div class="val"><?= number_format($statStudents) ?></div></div>
      <div class="mini-stat d"><div class="lbl">Subjects</div><div class="val"><?= number_format($statSubjects) ?></div></div>
    </div>

    <!-- Analytics cards -->
    <div class="analytics">
      <div class="card">
        <div class="card-header"><h3>📊 Subject Averages</h3></div>
        <div class="card-body">
          <?php if (empty($subjectAverages)): ?>
            <p style="color:var(--muted);text-align:center;padding:20px;font-size:13px">No grades recorded yet.</p>
          <?php else: foreach ($subjectAverages as $s): ?>
            <div class="bar-row">
              <div class="bar-head">
                <strong><?= htmlspecialchars($s['subject']) ?></strong>
                <span><?= round((float)$s['avg_pct']) ?>% (<?= (int)$s['n'] ?>)</span>
              </div>
              <div class="bar-track"><div class="bar-fill" style="width: <?= round((float)$s['avg_pct']) ?>%"></div></div>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>

      <div class="card">
        <div class="card-header"><h3>🎓 Grade Distribution</h3></div>
        <div class="card-body">
          <div class="dist-grid">
            <div class="dist-cell a"><div class="letter">A</div><div class="count"><?= $distribution['A'] ?></div></div>
            <div class="dist-cell b"><div class="letter">B</div><div class="count"><?= $distribution['B'] ?></div></div>
            <div class="dist-cell c"><div class="letter">C</div><div class="count"><?= $distribution['C'] ?></div></div>
            <div class="dist-cell d"><div class="letter">D</div><div class="count"><?= $distribution['D'] ?></div></div>
            <div class="dist-cell f"><div class="letter">F</div><div class="count"><?= $distribution['F'] ?></div></div>
          </div>
          <p style="font-size:12px;color:var(--muted);margin-top:14px;line-height:1.5">
            <strong style="color:var(--text)">A</strong> ≥ 90% ·
            <strong style="color:var(--text)">B</strong> ≥ 80% ·
            <strong style="color:var(--text)">C</strong> ≥ 70% ·
            <strong style="color:var(--text)">D</strong> ≥ 60% ·
            <strong style="color:var(--text)">F</strong> &lt; 60%
          </p>
        </div>
      </div>
    </div>

    <!-- Filters -->
    <form class="filters" method="get">
      <div class="f-field">
        <label>Class</label>
        <select name="class_id">
          <option value="0">All classes</option>
          <?php foreach ($classes as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $c['id'] == $filterClass ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="f-field">
        <label>Teacher</label>
        <select name="teacher_id">
          <option value="0">All teachers</option>
          <?php foreach ($teachers as $t): ?>
            <option value="<?= (int)$t['id'] ?>" <?= $t['id'] == $filterTeacher ? 'selected' : '' ?>><?= htmlspecialchars($t['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="f-field">
        <label>Subject</label>
        <select name="subject">
          <option value="">All subjects</option>
          <?php foreach ($subjects as $s): ?>
            <option value="<?= htmlspecialchars($s['subject']) ?>" <?= $s['subject'] === $filterSubject ? 'selected' : '' ?>><?= htmlspecialchars($s['subject']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="f-field">
        <label>Search</label>
        <input type="text" name="q" placeholder="Student name, admission no, or assessment…" value="<?= htmlspecialchars($search) ?>">
      </div>
      <button type="submit" class="btn-clear" style="background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;border:none;font-weight:700">
        🔍 Filter
      </button>
    </form>

    <!-- Table -->
    <div class="table-card">
      <div class="table-card-header">
        <h3>All Grades</h3>
        <div class="count">Showing <strong><?= count($grades) ?></strong> records</div>
      </div>
      <?php if (empty($grades)): ?>
        <div class="empty">
          <span class="emoji">🎯</span>
          <strong>No grades found</strong>
          <small>Try adjusting your filters or wait for teachers to upload grades</small>
        </div>
      <?php else: ?>
        <table id="gradesTable">
          <thead>
            <tr>
              <th data-sort="student">Student <span class="sort-arrow">⇅</span></th>
              <th data-sort="class">Class <span class="sort-arrow">⇅</span></th>
              <th data-sort="subject">Subject <span class="sort-arrow">⇅</span></th>
              <th data-sort="assessment">Assessment <span class="sort-arrow">⇅</span></th>
              <th data-sort="teacher">Teacher <span class="sort-arrow">⇅</span></th>
              <th data-sort="score">Score <span class="sort-arrow">⇅</span></th>
              <th data-sort="grade">Grade <span class="sort-arrow">⇅</span></th>
              <th data-sort="date">Date <span class="sort-arrow">⇅</span></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($grades as $g):
              $pct = (float)$g['max_score'] > 0 ? ((float)$g['score'] / (float)$g['max_score']) * 100 : 0;
              $letter = $pct >= 90 ? 'A' : ($pct >= 80 ? 'B' : ($pct >= 70 ? 'C' : ($pct >= 60 ? 'D' : 'F')));
            ?>
              <tr>
                <td>
                  <div class="student-cell">
                    <div class="avatar"><?= strtoupper(substr($g['student_name'], 0, 1)) ?></div>
                    <div>
                      <strong><?= htmlspecialchars($g['student_name']) ?></strong>
                      <small><?= htmlspecialchars($g['admission_no']) ?></small>
                    </div>
                  </div>
                </td>
                <td><?= htmlspecialchars($g['class_name']) ?></td>
                <td><strong><?= htmlspecialchars($g['subject']) ?></strong></td>
                <td>
                  <?= htmlspecialchars($g['assessment_name']) ?>
                  <?php if ($g['term']): ?><br><small style="color:var(--muted);font-size:11.5px"><?= htmlspecialchars($g['term']) ?></small><?php endif; ?>
                </td>
                <td><?= htmlspecialchars($g['teacher_name']) ?></td>
                <td class="score-cell"><strong><?= number_format((float)$g['score'], 1) ?></strong><small> / <?= number_format((float)$g['max_score'], 1) ?></small></td>
                <td><span class="grade-badge g-<?= strtolower($letter) ?>"><?= $letter ?> · <?= round($pct) ?>%</span></td>
                <td><?= date('M j, Y', strtotime($g['recorded_at'])) ?></td>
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

<div class="toast-container" id="toastContainer"></div>

<?php if ($flash): ?><script>window.__flash = <?= json_encode($flash) ?>;</script><?php endif; ?>

<script>
(function () {
  'use strict';

  // Toast
  const toastContainer = document.getElementById('toastContainer');
  function showToast(type, msg) {
    const t = document.createElement('div');
    t.className = 'toast toast-' + type;
    t.innerHTML = `<span class="toast-icon">${type === 'success' ? '✅' : '⚠️'}</span><span>${msg}</span>`;
    toastContainer.appendChild(t);
    setTimeout(() => { t.classList.add('removing'); setTimeout(() => t.remove(), 300); }, 4000);
  }
  if (window.__flash) {
    showToast(window.__flash.type, window.__flash.msg);
    if (window.history.replaceState) window.history.replaceState({}, '', window.location.pathname);
  }

  // Mobile sidebar
  const toggle = document.getElementById('mobileToggle');
  const sidebar = document.getElementById('sidebar');
  toggle.addEventListener('click', () => sidebar.classList.toggle('open'));
  document.addEventListener('click', (e) => {
    if (window.innerWidth <= 860 && sidebar.classList.contains('open') && !sidebar.contains(e.target) && !toggle.contains(e.target)) sidebar.classList.remove('open');
  });

  // Sortable table
  const table = document.getElementById('gradesTable');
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
          if (key === 'score' || key === 'grade' || key === 'date') {
            const na = parseFloat(A), nb = parseFloat(B);
            if (!isNaN(na) && !isNaN(nb)) return (na - nb) * sortState.dir;
          }
          if (A < B) return -1 * sortState.dir;
          if (A > B) return 1 * sortState.dir;
          return 0;
        });
        rows.forEach((r) => tbody.appendChild(r));
      });
    });

    function getVal(row, key) {
      const idxMap = { student: 0, class: 1, subject: 2, assessment: 3, teacher: 4, score: 5, grade: 6, date: 7 };
      const idx = idxMap[key];
      const cell = row.children[idx];
      let text = (cell.textContent || '').trim().toLowerCase();
      if (key === 'score') {
        const m = text.match(/[\d.]+/);
        return m ? m[0] : '0';
      }
      if (key === 'grade') {
        const m = text.match(/\d+/);
        return m ? m[0] : '0';
      }
      if (key === 'date') {
        const d = new Date(cell.textContent.trim());
        return isNaN(d.getTime()) ? 0 : d.getTime();
      }
      return text;
    }
  }
})();
</script>
</body>
</html>