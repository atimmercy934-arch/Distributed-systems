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
        if ($action === 'bulk_enroll') {
            $studentIds = array_filter(array_map('intval', $_POST['student_ids'] ?? []));
            $classIds   = array_filter(array_map('intval', $_POST['class_ids'] ?? []));

            if (empty($studentIds)) throw new Exception('Please select at least one student.');
            if (empty($classIds))   throw new Exception('Please select at least one class.');

            $pdo->beginTransaction();
            $inserted = 0;
            $skipped = 0;
            $transferred = 0;

            foreach ($studentIds as $sid) {
                foreach ($classIds as $cid) {
                    $check = $pdo->prepare("SELECT id FROM enrollments WHERE student_id = ? AND class_id = ? AND status = 'active'");
                    $check->execute([$sid, $cid]);
                    if ($check->fetch()) { $skipped++; continue; }

                    $deact = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE student_id = ? AND status = 'active'");
                    $deact->execute([$sid]);
                    if ($deact->fetchColumn() > 0) {
                        $pdo->prepare("UPDATE enrollments SET status = 'transferred' WHERE student_id = ? AND status = 'active'")->execute([$sid]);
                        $transferred++;
                    }

                    $pdo->prepare("INSERT INTO enrollments (student_id, class_id, enrolled_on, status) VALUES (?, ?, CURDATE(), 'active')")
                        ->execute([$sid, $cid]);
                    $inserted++;
                }
            }
            $pdo->commit();

            $parts = [];
            if ($inserted) $parts[] = "$inserted enrollment" . ($inserted === 1 ? '' : 's') . " created";
            if ($skipped)  $parts[] = "$skipped skipped (already enrolled)";
            if ($transferred) $parts[] = "$transferred previous enrollment" . ($transferred === 1 ? '' : 's') . " marked as transferred";

            $flash = [
                'type' => $inserted ? 'success' : 'warning',
                'msg'  => implode(' · ', $parts) ?: 'Nothing to do.',
            ];
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM enrollments WHERE id = ?")->execute([$id]);
            $flash = ['type' => 'success', 'msg' => 'Enrollment removed.'];
        } elseif ($action === 'status') {
            $id = (int) ($_POST['id'] ?? 0);
            $newStatus = $_POST['status'] ?? 'active';
            $pdo->prepare("UPDATE enrollments SET status = ? WHERE id = ?")->execute([$newStatus, $id]);
            $flash = ['type' => 'success', 'msg' => 'Status updated.'];
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $flash = ['type' => 'error', 'msg' => $e->getMessage()];
    }
}

$students = $pdo->query("
    SELECT s.id, s.full_name, s.admission_no,
           (SELECT c.name FROM enrollments e
              JOIN classes c ON c.id = e.class_id
              WHERE e.student_id = s.id AND e.status = 'active'
              LIMIT 1) AS current_class
    FROM students s
    WHERE s.is_active = 1
    ORDER BY s.full_name
")->fetchAll();

$classes = $pdo->query("
    SELECT c.id, c.name, c.academic_year,
           (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = c.id AND e.status = 'active') AS student_count
    FROM classes c
    ORDER BY c.name
")->fetchAll();

$recent = $pdo->query("
    SELECT e.id, s.full_name AS student, s.admission_no, c.name AS class_name, e.enrolled_on, e.status
    FROM enrollments e
    JOIN students s ON s.id = e.student_id
    JOIN classes c ON c.id = e.class_id
    ORDER BY e.id DESC
    LIMIT 50
")->fetchAll();

$name = $_SESSION['user_name'];
$initial = strtoupper(substr($name, 0, 1));
$statusLabels = ['active' => 'Active', 'transferred' => 'Transferred', 'completed' => 'Completed'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Enroll Students — Admin</title>
<style>
  *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
  :root{--primary:#4f46e5;--bg:#f8fafc;--card:#fff;--text:#0f172a;--muted:#64748b;--border:#e2e8f0;--success:#10b981;--danger:#ef4444;--warn:#f59e0b;--radius:16px}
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

  .main{padding:32px 40px 60px;max-width:1400px;width:100%}
  .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:24px;flex-wrap:wrap;gap:16px}
  .header h1{font-size:28px;font-weight:800;letter-spacing:-0.025em;margin-bottom:4px}
  .header p{color:var(--muted);font-size:14px}
  .user-chip{display:flex;align-items:center;gap:10px;background:#fff;border:1px solid var(--border);padding:6px 16px 6px 6px;border-radius:100px;box-shadow:0 2px 8px rgba(15,23,42,0.04)}
  .user-chip .avatar{width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#4f46e5,#7c3aed);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
  .user-chip .info{font-size:13px;line-height:1.3}
  .user-chip .info strong{display:block;font-weight:600}
  .user-chip .info small{color:var(--muted);font-size:11px}

  .bulk-card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden;margin-bottom:24px}
  .bulk-header{padding:20px 24px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px}
  .bulk-header h2{font-size:18px;font-weight:800;letter-spacing:-0.01em}
  .bulk-header p{font-size:13px;color:var(--muted);margin-top:2px}
  .bulk-count{display:inline-flex;align-items:center;gap:6px;background:#eef2ff;color:#4f46e5;padding:6px 14px;border-radius:100px;font-size:12.5px;font-weight:700}

  .section{padding:20px 24px;border-bottom:1px solid var(--border)}
  .section:last-of-type{border-bottom:none}
  .section-title{display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:10px}
  .section-title h3{font-size:14px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;color:var(--muted);display:flex;align-items:center;gap:8px}
  .section-title h3 .num{display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:#eef2ff;color:#4f46e5;font-size:11px;font-weight:800}

  .mini-search{position:relative;flex:1;min-width:200px;max-width:340px}
  .mini-search input{width:100%;padding:9px 12px 9px 38px;border:2px solid var(--border);border-radius:10px;font-size:13.5px;font-family:inherit;background:#f8fafc;transition:all 0.2s}
  .mini-search input:focus{outline:none;border-color:var(--primary);background:#fff;box-shadow:0 0 0 3px rgba(79,70,229,0.12)}
  .mini-search::before{content:'🔍';position:absolute;left:12px;top:50%;transform:translateY(-50%);font-size:14px;opacity:0.5}

  .bulk-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
  .btn-tiny{padding:7px 12px;border:1.5px solid var(--border);border-radius:8px;background:#fff;color:var(--text);font-size:12px;font-weight:600;font-family:inherit;cursor:pointer;transition:all 0.15s}
  .btn-tiny:hover{background:#f8fafc;border-color:#cbd5e1}

  .student-list{max-height:260px;overflow-y:auto;border:2px solid var(--border);border-radius:12px;background:#f8fafc}
  .student-list::-webkit-scrollbar{width:8px}
  .student-list::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:4px}
  .student-row{display:flex;align-items:center;gap:12px;padding:11px 14px;border-bottom:1px solid var(--border);transition:background 0.15s;cursor:pointer}
  .student-row:last-child{border-bottom:none}
  .student-row:hover{background:#fff}
  .student-row input[type="checkbox"]{width:18px;height:18px;cursor:pointer;flex-shrink:0;accent-color:var(--primary)}
  .student-row .avatar{width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#dbeafe,#bfdbfe);color:#1e40af;font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
  .student-row .info{flex:1;min-width:0}
  .student-row .info strong{display:block;font-size:13.5px;font-weight:600;margin-bottom:1px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .student-row .info small{display:block;font-size:11.5px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .student-row .badge-mini{font-size:10.5px;padding:2px 7px;border-radius:100px;background:#dbeafe;color:#1e40af;font-weight:600;flex-shrink:0}
  .student-row.hidden{display:none}
  .student-row.checked{background:#eef2ff}

  /* ===== FIXED CLASS CARDS ===== */
  .class-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:12px}
  .class-card{position:relative;display:block;padding:16px;padding-right:44px;border:2px solid var(--border);border-radius:14px;background:#fff;cursor:pointer;transition:all 0.2s cubic-bezier(0.4,0,0.2,1);user-select:none}
  .class-card:hover{border-color:#c7d2fe;background:#fafbff;transform:translateY(-2px);box-shadow:0 8px 20px rgba(15,23,42,0.08)}
  .class-card input[type="checkbox"]{
    position:absolute;top:14px;right:14px;
    width:22px;height:22px;margin:0;
    cursor:pointer;accent-color:var(--primary);
    z-index:2;
  }
  .class-card.checked{border-color:var(--primary);background:linear-gradient(135deg,#eef2ff,#f5f3ff);box-shadow:0 8px 24px rgba(79,70,229,0.15)}
  .class-card h4{font-size:15px;font-weight:700;margin-bottom:4px;letter-spacing:-0.01em}
  .class-card .year{font-size:12px;color:var(--muted);margin-bottom:10px}
  .class-card .count{display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:600;color:#4f46e5;background:#eef2ff;padding:3px 9px;border-radius:100px}
  .class-card.checked .count{background:#4f46e5;color:#fff}

  .submit-bar{padding:20px 24px;background:#f8fafc;display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap}
  .submit-summary{font-size:13.5px;color:var(--muted);font-weight:500}
  .submit-summary strong{color:var(--text);font-weight:700}
  .btn-main{display:inline-flex;align-items:center;gap:8px;padding:12px 26px;border:none;border-radius:10px;background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;font-weight:700;font-size:14.5px;font-family:inherit;cursor:pointer;transition:all 0.2s;box-shadow:0 4px 12px rgba(79,70,229,0.3);white-space:nowrap}
  .btn-main:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 8px 24px rgba(79,70,229,0.4)}
  .btn-main:disabled{opacity:0.5;cursor:not-allowed;box-shadow:none;transform:none}
  .btn-main .badge-count{background:rgba(255,255,255,0.25);padding:2px 8px;border-radius:100px;font-size:12px;font-weight:700}

  .list-card{background:#fff;border-radius:var(--radius);border:1px solid var(--border);box-shadow:0 2px 8px rgba(15,23,42,0.04);overflow:hidden}
  .list-card-header{padding:18px 24px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px}
  .list-card-header h3{font-size:15px;font-weight:700}
  .list-card-header p{font-size:12.5px;color:var(--muted)}
  table{width:100%;border-collapse:collapse}
  thead th{text-align:left;padding:13px 24px;background:#f8fafc;font-size:11.5px;text-transform:uppercase;color:var(--muted);letter-spacing:0.5px;font-weight:700;border-bottom:1px solid var(--border)}
  tbody td{padding:14px 24px;border-bottom:1px solid var(--border);font-size:14px}
  tbody tr:last-child td{border-bottom:none}
  tbody tr:hover{background:#f8fafc}
  .status-select{padding:5px 10px;border:1px solid var(--border);border-radius:6px;font-size:12px;background:#fff;cursor:pointer;font-family:inherit}
  .icon-btn{width:32px;height:32px;border-radius:8px;border:1px solid var(--border);background:#fff;cursor:pointer;font-size:14px;display:inline-flex;align-items:center;justify-content:center;transition:all 0.15s}
  .icon-btn:hover{background:#f1f5f9;border-color:#cbd5e1}
  .icon-btn.danger:hover{background:#fef2f2;border-color:#fecaca;color:#dc2626}

  .toast-container{position:fixed;top:20px;right:20px;z-index:300;display:flex;flex-direction:column;gap:10px}
  .toast{display:flex;align-items:center;gap:12px;padding:14px 18px;border-radius:12px;background:#fff;border:1px solid var(--border);box-shadow:0 8px 24px rgba(15,23,42,0.15);font-size:14px;font-weight:500;min-width:280px;max-width:420px;animation:toastIn 0.35s cubic-bezier(0.16,1,0.3,1)}
  @keyframes toastIn{from{opacity:0;transform:translateX(60px)}to{opacity:1;transform:translateX(0)}}
  .toast.removing{animation:toastOut 0.3s cubic-bezier(0.4,0,1,1) forwards}
  @keyframes toastOut{to{opacity:0;transform:translateX(60px)}}
  .toast-success{border-left:4px solid var(--success)}
  .toast-error{border-left:4px solid var(--danger)}
  .toast-warning{border-left:4px solid var(--warn)}
  .toast-icon{font-size:20px;flex-shrink:0}
  .toast-msg{flex:1;line-height:1.4}

  .mobile-toggle{display:none;position:fixed;top:16px;left:16px;z-index:100;width:44px;height:44px;border-radius:12px;background:#fff;border:1px solid var(--border);box-shadow:0 4px 12px rgba(15,23,42,0.1);cursor:pointer;font-size:20px;align-items:center;justify-content:center}

  @media(max-width:860px){
    .app{grid-template-columns:1fr}
    .mobile-toggle{display:flex}
    .sidebar{position:fixed;left:0;top:0;width:260px;transform:translateX(-100%);transition:transform 0.3s}
    .sidebar.open{transform:translateX(0);box-shadow:4px 0 24px rgba(0,0,0,0.15)}
    .main{padding:24px 16px}
    .header{margin-top:44px}
    .header h1{font-size:22px}
    .bulk-header{padding:16px}
    .section{padding:16px}
    .submit-bar{padding:16px;flex-direction:column;align-items:stretch}
    .btn-main{width:100%;justify-content:center}
    tbody td,thead th{padding:12px 14px;font-size:13px}
    .class-grid{grid-template-columns:repeat(auto-fill,minmax(160px,1fr))}
    .class-card{padding:12px;padding-right:40px}
    .class-card h4{font-size:13.5px}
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
    <div class="nav-label">Academics</div>
    <a href="classes.php"><span class="ico">🏫</span> Classes</a>
    <a href="assign_teachers.php"><span class="ico">🔗</span> Assign Teachers</a>
    <a href="enroll_students.php" class="active"><span class="ico">📝</span> Enroll Students</a>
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
      <div>
        <h1>Enroll Students</h1>
        <p>Select students, tick the classes, and enroll everyone in one click.</p>
      </div>
      <div class="user-chip">
        <div class="avatar"><?= htmlspecialchars($initial) ?></div>
        <div class="info"><strong><?= htmlspecialchars($name) ?></strong><small>Administrator</small></div>
      </div>
    </div>

    <form method="post" id="bulkForm">
      <input type="hidden" name="action" value="bulk_enroll">

      <div class="bulk-card">
        <div class="bulk-header">
          <div>
            <h2>🚀 Bulk Enrollment</h2>
            <p>Enroll one or many students into one or many classes at once.</p>
          </div>
          <div class="bulk-count" id="bulkCount">0 students · 0 classes</div>
        </div>

        <div class="section">
          <div class="section-title">
            <h3><span class="num">1</span> Select Students</h3>
            <div class="bulk-actions">
              <button type="button" class="btn-tiny" id="selectAllStudents">✓ Select all</button>
              <button type="button" class="btn-tiny" id="clearAllStudents">✕ Clear</button>
              <div class="mini-search">
                <input type="text" id="studentSearch" placeholder="Search by name or admission…">
              </div>
            </div>
          </div>

          <?php if (empty($students)): ?>
            <p style="color:var(--muted);padding:20px;text-align:center">No students found. <a href="students.php" style="color:var(--primary);font-weight:600">Add students first →</a></p>
          <?php else: ?>
            <div class="student-list" id="studentList">
              <?php foreach ($students as $s): ?>
                <label class="student-row" data-search="<?= strtolower(htmlspecialchars($s['full_name'] . ' ' . $s['admission_no'])) ?>">
                  <input type="checkbox" name="student_ids[]" value="<?= (int)$s['id'] ?>">
                  <span class="avatar"><?= strtoupper(substr($s['full_name'], 0, 1)) ?></span>
                  <span class="info">
                    <strong><?= htmlspecialchars($s['full_name']) ?></strong>
                    <small>Admission: <?= htmlspecialchars($s['admission_no']) ?></small>
                  </span>
                  <?php if ($s['current_class']): ?>
                    <span class="badge-mini">📚 <?= htmlspecialchars($s['current_class']) ?></span>
                  <?php endif; ?>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="section">
          <div class="section-title">
            <h3><span class="num">2</span> Select Classes</h3>
            <div class="bulk-actions">
              <button type="button" class="btn-tiny" id="selectAllClasses">✓ Select all</button>
              <button type="button" class="btn-tiny" id="clearAllClasses">✕ Clear</button>
            </div>
          </div>

          <?php if (empty($classes)): ?>
            <p style="color:var(--muted);padding:20px;text-align:center">No classes found. <a href="classes.php" style="color:var(--primary);font-weight:600">Create classes first →</a></p>
          <?php else: ?>
            <div class="class-grid" id="classGrid">
              <?php foreach ($classes as $c): ?>
                <div class="class-card" data-class-card>
                  <input type="checkbox" name="class_ids[]" value="<?= (int)$c['id'] ?>" id="class_<?= (int)$c['id'] ?>">
                  <label for="class_<?= (int)$c['id'] ?>" style="cursor:pointer;display:block">
                    <h4><?= htmlspecialchars($c['name']) ?></h4>
                    <div class="year"><?= htmlspecialchars($c['academic_year']) ?></div>
                    <span class="count">👥 <?= (int)$c['student_count'] ?> students</span>
                  </label>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="submit-bar">
          <div class="submit-summary" id="submitSummary">
            Select students and classes above, then click <strong>Enroll</strong>.
          </div>
          <button type="submit" class="btn-main" id="submitBtn" disabled>
            📝 Enroll
            <span class="badge-count" id="btnCount">0</span>
          </button>
        </div>
      </div>
    </form>

    <div class="list-card">
      <div class="list-card-header">
        <div>
          <h3>Recent Enrollments</h3>
          <p>Last 50 enrollment records</p>
        </div>
      </div>
      <?php if (empty($recent)): ?>
        <p style="padding:60px 24px;text-align:center;color:var(--muted)">No enrollments yet.</p>
      <?php else: ?>
        <table>
          <thead>
            <tr>
              <th>Student</th>
              <th>Class</th>
              <th>Enrolled</th>
              <th>Status</th>
              <th style="text-align:right">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recent as $e): ?>
              <tr>
                <td>
                  <strong><?= htmlspecialchars($e['student']) ?></strong>
                  <div style="font-size:12px;color:var(--muted)"><?= htmlspecialchars($e['admission_no']) ?></div>
                </td>
                <td><?= htmlspecialchars($e['class_name']) ?></td>
                <td><?= htmlspecialchars($e['enrolled_on']) ?></td>
                <td>
                  <form method="post" style="display:inline">
                    <input type="hidden" name="action" value="status">
                    <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                    <select name="status" class="status-select" onchange="this.form.submit()">
                      <?php foreach ($statusLabels as $k => $v): ?>
                        <option value="<?= $k ?>" <?= $e['status'] === $k ? 'selected' : '' ?>><?= $v ?></option>
                      <?php endforeach; ?>
                    </select>
                  </form>
                </td>
                <td>
                  <div style="display:flex;justify-content:flex-end">
                    <form method="post" onsubmit="return confirm('Remove this enrollment?')" style="display:inline">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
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
  </main>
</div>

<div class="toast-container" id="toastContainer"></div>

<?php if ($flash): ?><script>window.__flash = <?= json_encode($flash) ?>;</script><?php endif; ?>

<script>
(function () {
  'use strict';

  // ---- Toast ----
  const toastContainer = document.getElementById('toastContainer');
  function showToast(type, msg) {
    const t = document.createElement('div');
    t.className = 'toast toast-' + type;
    const icon = type === 'success' ? '✅' : type === 'warning' ? '⚠️' : '❌';
    t.innerHTML = `<span class="toast-icon">${icon}</span><span class="toast-msg">${msg}</span>`;
    toastContainer.appendChild(t);
    setTimeout(() => { t.classList.add('removing'); setTimeout(() => t.remove(), 300); }, 5000);
  }
  if (window.__flash) {
    showToast(window.__flash.type, window.__flash.msg);
    if (window.history.replaceState) window.history.replaceState({}, '', window.location.pathname);
  }

  // ---- References ----
  const studentChecks = document.querySelectorAll('input[name="student_ids[]"]');
  const classChecks   = document.querySelectorAll('input[name="class_ids[]"]');
  const bulkCount     = document.getElementById('bulkCount');
  const submitBtn     = document.getElementById('submitBtn');
  const btnCount      = document.getElementById('btnCount');
  const summary       = document.getElementById('submitSummary');

  // ---- Update summary & button ----
  function updateSummary() {
    const nStudents = document.querySelectorAll('input[name="student_ids[]"]:checked').length;
    const nClasses  = document.querySelectorAll('input[name="class_ids[]"]:checked').length;

    bulkCount.textContent = `${nStudents} student${nStudents === 1 ? '' : 's'} · ${nClasses} class${nClasses === 1 ? '' : 'es'}`;
    btnCount.textContent = nStudents * nClasses;

    if (nStudents > 0 && nClasses > 0) {
      submitBtn.disabled = false;
      summary.innerHTML = `Enrolling <strong>${nStudents}</strong> student${nStudents === 1 ? '' : 's'} into <strong>${nClasses}</strong> class${nClasses === 1 ? '' : 'es'}.`;
    } else {
      submitBtn.disabled = true;
      summary.innerHTML = 'Select students and classes above, then click <strong>Enroll</strong>.';
    }
  }

  // ===== FIXED: student rows =====
  document.querySelectorAll('.student-row').forEach(row => {
    const cb = row.querySelector('input[type="checkbox"]');
    row.addEventListener('click', (e) => {
      // If user clicked directly on the checkbox, let the browser handle it
      if (e.target === cb) return;
      e.preventDefault();
      cb.checked = !cb.checked;
      row.classList.toggle('checked', cb.checked);
      updateSummary();
    });
    cb.addEventListener('change', () => {
      row.classList.toggle('checked', cb.checked);
      updateSummary();
    });
  });

  // ===== FIXED: class cards =====
  // Clicking anywhere on the card (except the checkbox itself) toggles it once.
  document.querySelectorAll('[data-class-card]').forEach(card => {
    const cb = card.querySelector('input[type="checkbox"]');
    const lbl = card.querySelector('label');

    // Click on label => toggle checkbox (label handles this natively)
    // Click on card elsewhere => trigger label click (single toggle)
    card.addEventListener('click', (e) => {
      // If click landed on the checkbox or label, native behavior already handles it
      if (e.target === cb || e.target === lbl || lbl.contains(e.target)) return;
      e.preventDefault();
      lbl.click();
    });

    // Sync visual state whenever the checkbox changes
    cb.addEventListener('change', () => {
      card.classList.toggle('checked', cb.checked);
      updateSummary();
    });
  });

  // ---- Select all / clear ----
  document.getElementById('selectAllStudents').addEventListener('click', () => {
    studentChecks.forEach(cb => {
      if (!cb.closest('.student-row').classList.contains('hidden')) {
        cb.checked = true;
        cb.closest('.student-row').classList.add('checked');
      }
    });
    updateSummary();
  });
  document.getElementById('clearAllStudents').addEventListener('click', () => {
    studentChecks.forEach(cb => {
      cb.checked = false;
      cb.closest('.student-row').classList.remove('checked');
    });
    updateSummary();
  });
  document.getElementById('selectAllClasses').addEventListener('click', () => {
    classChecks.forEach(cb => {
      cb.checked = true;
      cb.closest('.class-card').classList.add('checked');
    });
    updateSummary();
  });
  document.getElementById('clearAllClasses').addEventListener('click', () => {
    classChecks.forEach(cb => {
      cb.checked = false;
      cb.closest('.class-card').classList.remove('checked');
    });
    updateSummary();
  });

  // ---- Live search ----
  const search = document.getElementById('studentSearch');
  if (search) {
    search.addEventListener('input', () => {
      const q = search.value.trim().toLowerCase();
      document.querySelectorAll('.student-row').forEach(row => {
        const haystack = row.dataset.search || '';
        row.classList.toggle('hidden', q !== '' && !haystack.includes(q));
      });
    });
  }

  // ---- Confirm ----
  document.getElementById('bulkForm').addEventListener('submit', (e) => {
    const nStudents = document.querySelectorAll('input[name="student_ids[]"]:checked').length;
    const nClasses  = document.querySelectorAll('input[name="class_ids[]"]:checked').length;
    if (nStudents === 0 || nClasses === 0) { e.preventDefault(); return; }
    if (!confirm(`Enroll ${nStudents} student(s) into ${nClasses} class(es)?\n\nThis will create ${nStudents * nClasses} enrollment record(s).`)) {
      e.preventDefault();
    }
  });

  // ---- Mobile sidebar ----
  const toggle = document.getElementById('mobileToggle');
  const sidebar = document.getElementById('sidebar');
  toggle.addEventListener('click', () => sidebar.classList.toggle('open'));
  document.addEventListener('click', (e) => {
    if (window.innerWidth <= 860 && sidebar.classList.contains('open') && !sidebar.contains(e.target) && !toggle.contains(e.target)) {
      sidebar.classList.remove('open');
    }
  });

  updateSummary();
})();
</script>
</body>
</html>