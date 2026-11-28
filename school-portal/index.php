<?php
// index.php — Landing / role picker
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>School Portal — Welcome</title>
<style>
  /* ============ RESET ============ */
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  html { -webkit-text-size-adjust: 100%; scroll-behavior: smooth; }
  body {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    font-size: 15px;
    line-height: 1.55;
    color: #0f172a;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px;
    overflow-x: hidden;
    background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 35%, #ec4899 70%, #f59e0b 100%);
    background-size: 300% 300%;
    animation: bgShift 22s ease infinite;
    position: relative;
  }
  @keyframes bgShift {
    0%, 100% { background-position: 0% 50%; }
    50% { background-position: 100% 50%; }
  }

  /* ============ DECORATIVE BLOBS ============ */
  .blob {
    position: absolute;
    border-radius: 50%;
    filter: blur(90px);
    opacity: 0.45;
    z-index: 0;
    pointer-events: none;
  }
  .blob-1 {
    width: 520px; height: 520px;
    background: #6366f1;
    top: -220px; left: -180px;
    animation: float1 20s ease-in-out infinite;
  }
  .blob-2 {
    width: 620px; height: 620px;
    background: #ec4899;
    bottom: -260px; right: -240px;
    animation: float2 26s ease-in-out infinite;
  }
  .blob-3 {
    width: 400px; height: 400px;
    background: #f59e0b;
    top: 40%; left: 40%;
    animation: float1 32s ease-in-out infinite reverse;
  }
  @keyframes float1 {
    0%, 100% { transform: translate(0, 0) scale(1); }
    50% { transform: translate(60px, 40px) scale(1.15); }
  }
  @keyframes float2 {
    0%, 100% { transform: translate(0, 0) scale(1); }
    50% { transform: translate(-60px, -40px) scale(1.1); }
  }

  /* ============ CARD ============ */
  .hero {
    position: relative;
    z-index: 1;
    width: 100%;
    max-width: 580px;
    background: rgba(255, 255, 255, 0.96);
    backdrop-filter: blur(24px) saturate(180%);
    -webkit-backdrop-filter: blur(24px) saturate(180%);
    border: 1px solid rgba(255, 255, 255, 0.7);
    border-radius: 32px;
    padding: 56px 48px 48px;
    box-shadow:
      0 32px 90px rgba(15, 23, 42, 0.32),
      0 8px 24px rgba(15, 23, 42, 0.12);
    text-align: center;
    animation: cardIn 0.8s cubic-bezier(0.16, 1, 0.3, 1);
  }
  @keyframes cardIn {
    from { opacity: 0; transform: translateY(30px) scale(0.96); }
    to { opacity: 1; transform: translateY(0) scale(1); }
  }

  /* ============ LOGO ============ */
  .logo {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 84px;
    height: 84px;
    border-radius: 24px;
    background: linear-gradient(135deg, #4f46e5, #7c3aed 50%, #ec4899);
    font-size: 42px;
    margin-bottom: 28px;
    box-shadow: 0 16px 40px rgba(124, 58, 237, 0.45);
    animation: logoPop 0.6s 0.2s cubic-bezier(0.34, 1.56, 0.64, 1) backwards;
  }
  @keyframes logoPop {
    from { opacity: 0; transform: scale(0.3) rotate(-20deg); }
    to { opacity: 1; transform: scale(1) rotate(0); }
  }

  /* ============ TYPOGRAPHY ============ */
  h1 {
    font-size: 34px;
    font-weight: 800;
    letter-spacing: -0.03em;
    line-height: 1.15;
    margin-bottom: 10px;
    background: linear-gradient(135deg, #4f46e5 0%, #ec4899 100%);
    -webkit-background-clip: text;
    background-clip: text;
    -webkit-text-fill-color: transparent;
  }
  .subtitle {
    font-size: 15px;
    color: #64748b;
    margin-bottom: 38px;
    max-width: 360px;
    margin-left: auto;
    margin-right: auto;
  }

  /* ============ ROLE BUTTONS ============ */
  .roles {
    display: grid;
    gap: 14px;
    margin-bottom: 28px;
  }
  .role {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 18px 22px;
    border-radius: 18px;
    background: #ffffff;
    border: 2px solid #e2e8f0;
    text-decoration: none;
    color: #0f172a;
    font-weight: 600;
    font-size: 15px;
    text-align: left;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    position: relative;
    overflow: hidden;
    cursor: pointer;
    animation: btnIn 0.5s cubic-bezier(0.16, 1, 0.3, 1) backwards;
  }
  .role:nth-child(1) { animation-delay: 0.3s; }
  .role:nth-child(2) { animation-delay: 0.4s; }
  .role:nth-child(3) { animation-delay: 0.5s; }
  @keyframes btnIn {
    from { opacity: 0; transform: translateX(-20px); }
    to { opacity: 1; transform: translateX(0); }
  }
  .role::before {
    content: '';
    position: absolute;
    inset: 0;
    background: var(--accent-grad);
    opacity: 0;
    transition: opacity 0.3s;
    z-index: 0;
  }
  .role:hover {
    transform: translateY(-3px);
    border-color: var(--accent);
    box-shadow: 0 16px 40px var(--accent-shadow);
  }
  .role:hover::before { opacity: 0.06; }
  .role:hover .arrow { transform: translateX(6px); color: var(--accent); }
  .role:active { transform: translateY(-1px) scale(0.99); }
  .role:focus-visible {
    outline: 3px solid var(--accent);
    outline-offset: 3px;
  }

  .emoji-box {
    position: relative;
    z-index: 1;
    width: 54px;
    height: 54px;
    border-radius: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 26px;
    background: var(--tint);
    flex-shrink: 0;
    transition: transform 0.3s;
  }
  .role:hover .emoji-box { transform: scale(1.08) rotate(-4deg); }
  .role-body {
    flex: 1;
    position: relative;
    z-index: 1;
  }
  .role-body strong {
    display: block;
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 3px;
    letter-spacing: -0.01em;
  }
  .role-body small {
    display: block;
    font-size: 13px;
    font-weight: 400;
    color: #64748b;
    line-height: 1.4;
  }
  .arrow {
    position: relative;
    z-index: 1;
    font-size: 22px;
    color: #94a3b8;
    transition: all 0.3s;
    flex-shrink: 0;
  }

  .role-admin { --accent: #4f46e5; --tint: #eef2ff; --accent-grad: linear-gradient(135deg, #4f46e5, #7c3aed); --accent-shadow: rgba(79, 70, 229, 0.22); }
  .role-teacher { --accent: #0ea5e9; --tint: #e0f2fe; --accent-grad: linear-gradient(135deg, #0ea5e9, #06b6d4); --accent-shadow: rgba(14, 165, 233, 0.22); }
  .role-parent { --accent: #10b981; --tint: #d1fae5; --accent-grad: linear-gradient(135deg, #10b981, #059669); --accent-shadow: rgba(16, 185, 129, 0.22); }

  /* ============ FOOTER ============ */
  .footer {
    font-size: 13px;
    color: #64748b;
    padding-top: 24px;
    border-top: 1px solid #e2e8f0;
  }
  .footer a {
    color: #4f46e5;
    font-weight: 600;
    text-decoration: none;
    position: relative;
  }
  .footer a::after {
    content: '';
    position: absolute;
    left: 0; bottom: -2px;
    width: 0; height: 2px;
    background: #4f46e5;
    transition: width 0.25s;
  }
  .footer a:hover::after { width: 100%; }

  /* ============ RESPONSIVE ============ */
  @media (max-width: 560px) {
    .hero { padding: 40px 26px 34px; border-radius: 24px; }
    h1 { font-size: 26px; }
    .logo { width: 68px; height: 68px; font-size: 34px; margin-bottom: 22px; }
    .role { padding: 15px 16px; gap: 12px; }
    .emoji-box { width: 46px; height: 46px; font-size: 22px; border-radius: 12px; }
    .role-body strong { font-size: 15px; }
    .role-body small { font-size: 12px; }
  }

  /* ============ ACCESSIBILITY ============ */
  @media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
      animation-duration: 0.01ms !important;
      animation-iteration-count: 1 !important;
      transition-duration: 0.01ms !important;
    }
  }
</style>
</head>
<body>
  <div class="blob blob-1" aria-hidden="true"></div>
  <div class="blob blob-2" aria-hidden="true"></div>
  <div class="blob blob-3" aria-hidden="true"></div>

  <main class="hero">
    <div class="logo" aria-hidden="true">🎓</div>
    <h1>School Portal</h1>
    <p class="subtitle">Connecting teachers, parents &amp; students in one seamless experience.</p>

    <nav class="roles" aria-label="Choose your role">
      <a href="admin/login.php" class="role role-admin">
        <span class="emoji-box" aria-hidden="true">👑</span>
        <span class="role-body">
          <strong>Administrator</strong>
          <small>Manage users, classes &amp; system</small>
        </span>
        <span class="arrow" aria-hidden="true">→</span>
      </a>

      <a href="teacher/login.php" class="role role-teacher">
        <span class="emoji-box" aria-hidden="true">🍎</span>
        <span class="role-body">
          <strong>Teacher</strong>
          <small>Classes, messages &amp; assignments</small>
        </span>
        <span class="arrow" aria-hidden="true">→</span>
      </a>

      <a href="parent/login.php" class="role role-parent">
        <span class="emoji-box" aria-hidden="true">👨‍👩‍👧</span>
        <span class="role-body">
          <strong>Parent</strong>
          <small>Your child's progress &amp; messages</small>
        </span>
        <span class="arrow" aria-hidden="true">→</span>
      </a>
    </nav>

    <p class="footer">
      New parent? <a href="parent/register.php">Create an account →</a>
    </p>
  </main>

  <script>
    // Keyboard navigation for role buttons
    document.querySelectorAll('.role').forEach((btn, i, all) => {
      btn.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown') {
          e.preventDefault();
          all[(i + 1) % all.length].focus();
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          all[(i - 1 + all.length) % all.length].focus();
        }
      });
    });

    // Parallax blob effect on mouse move
    const blobs = document.querySelectorAll('.blob');
    document.addEventListener('mousemove', (e) => {
      const x = (e.clientX / window.innerWidth - 0.5) * 30;
      const y = (e.clientY / window.innerHeight - 0.5) * 30;
      blobs.forEach((blob, i) => {
        const factor = (i + 1) * 0.5;
        blob.style.transform = `translate(${x * factor}px, ${y * factor}px)`;
      });
    });
  </script>
</body>
</html>