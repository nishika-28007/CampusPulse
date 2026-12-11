<?php
require_once __DIR__ . '/../config/db.php';
sendNoCacheHeaders();

$portalHint = (isset($_GET['portal']) && in_array($_GET['portal'], ['admin', 'student'], true)) ? $_GET['portal'] : '';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = sanitize($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($identifier === '' || $password === '') {
        $error = 'Please enter your email/roll number and password.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? OR roll_number = ? LIMIT 1');
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            establishAuthenticatedSession($user);
            setFlash('success', 'Welcome back, ' . $user['full_name'] . '!');
            session_write_close();
            redirect($user['role'] === 'admin' ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/student/overview.php');
        }
        $error = 'Invalid email/roll number or password.';
    }
}

$activeAdmin   = getPortalAuthenticatedUser('admin');
$activeStudent = getPortalAuthenticatedUser('student');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($portalHint === 'admin' && $activeAdmin) {
        redirect(BASE_URL . '/admin/dashboard.php');
    }
    if ($portalHint === 'student' && $activeStudent) {
        redirect(BASE_URL . '/student/overview.php');
    }
}

$flash = null;
if ($portalHint === 'admin' || $portalHint === 'student') {
    startPortalSession($portalHint);
    $flash = getFlash();
} else {
    if (!empty($_COOKIE[getPortalSessionCookieName('admin')])) {
        startPortalSession('admin');
        $flash = getFlash();
    }
    if (!$flash && !empty($_COOKIE[getPortalSessionCookieName('student')])) {
        startPortalSession('student');
        $flash = getFlash();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login | CampusPulse</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
:root{--ink:#f8fbff;--muted:#a8b4c7;--cyan:#69e8ff;--violet:#9b7cff;--line:rgba(255,255,255,.14);--panel:rgba(11,18,34,.78)}
*{box-sizing:border-box;margin:0;padding:0}
body{min-height:100vh;overflow-x:hidden;color:var(--ink);font-family:'DM Sans',sans-serif;background:#070b16;display:grid;place-items:center;position:relative}

/* Background image with clear visibility overlay */
body:before{content:"";position:fixed;inset:0;background:linear-gradient(115deg,rgba(4,8,20,0.65),rgba(8,16,35,0.45)),url('https://images.unsplash.com/photo-1523240795612-9a054b0db644?auto=format&fit=crop&w=2200&q=85') center/cover;z-index:-5;transform:scale(1.05);animation:slowZoom 18s ease-in-out infinite alternate}
body:after{content:"";position:fixed;inset:0;background:linear-gradient(90deg,rgba(5,9,20,.3),transparent 55%,rgba(4,7,18,.4));z-index:-4}

.noise{position:fixed;inset:0;opacity:.08;z-index:-1;pointer-events:none;background-image:url("data:image/svg+xml,%3Csvg viewBox='0 0 180 180' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='3' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='.5'/%3E%3C/svg%3E")}
.orb{position:fixed;border-radius:50%;filter:blur(2px);pointer-events:none;z-index:-2}.orb.one{width:340px;height:340px;left:-100px;top:-90px;background:radial-gradient(circle,rgba(105,232,255,.34),transparent 68%);animation:float 9s ease-in-out infinite}.orb.two{width:420px;height:420px;right:-150px;bottom:-170px;background:radial-gradient(circle,rgba(155,124,255,.36),transparent 68%);animation:float 12s ease-in-out infinite reverse}

.shell{width:min(1080px,94vw);min-height:620px;display:grid;grid-template-columns:1.05fr .95fr;border:1px solid rgba(255,255,255,.17);border-radius:32px;overflow:hidden;background:rgba(7,12,26,.65);box-shadow:0 30px 100px rgba(0,0,0,.6),0 0 60px rgba(105,232,255,.1);backdrop-filter:blur(25px);animation:appear .8s cubic-bezier(.2,.8,.2,1)}

.visual{position:relative;padding:54px;display:flex;flex-direction:column;justify-content:center;background:linear-gradient(145deg,rgba(17,31,59,.55),rgba(9,15,31,.25));border-right:1px solid var(--line);overflow:hidden}
.visual:before{content:"";position:absolute;width:450px;height:450px;border:1px solid rgba(105,232,255,.15);border-radius:50%;right:-160px;top:50%;transform:translateY(-50%);box-shadow:0 0 0 30px rgba(105,232,255,.02);animation:spin 25s linear infinite}

.eyebrow{color:var(--cyan);font-size:12px;font-weight:700;letter-spacing:2px;text-transform:uppercase}
.visual h1{max-width:420px;margin-top:16px;font:700 clamp(30px,3.5vw,50px)/1.08 'Space Grotesk',sans-serif;letter-spacing:-1.5px}
.visual h1 span{color:var(--cyan)}
.visual p{max-width:380px;margin-top:18px;color:var(--muted);line-height:1.6;font-size:14px}

.form-area{padding:48px 56px;display:flex;align-items:center;background:rgba(11,18,34,0.85)}
.form-box{width:100%;max-width:390px;margin:auto}

.brand{display:flex;align-items:center;gap:13px;margin-bottom:32px}
.logo{width:45px;height:45px;border-radius:14px;display:grid;place-items:center;color:#06111c;background:linear-gradient(135deg,var(--cyan),var(--violet));box-shadow:0 0 25px rgba(105,232,255,.3);font-size:20px;animation:pulse 3s infinite}
.brand strong{font:700 20px 'Space Grotesk',sans-serif}
.brand small{display:block;color:var(--muted);font-size:11px;margin-top:2px}

.heading{font:700 30px 'Space Grotesk',sans-serif;letter-spacing:-0.5px}
.subheading{color:var(--muted);margin:8px 0 24px;font-size:13px}

.alert{display:flex;gap:10px;align-items:center;padding:12px 14px;border-radius:12px;margin-bottom:16px;font-size:13px;background:rgba(255,74,105,.12);border:1px solid rgba(255,74,105,.3);color:#ffb4c0}
.alert.success{background:rgba(55,228,155,.1);border-color:rgba(55,228,155,.3);color:#9fffd4}

.field{position:relative;margin-bottom:16px}
.field i.fa-regular, .field i.fa-solid:not(.toggle i){position:absolute;left:16px;top:50%;transform:translateY(-50%);color:#738199;transition:.25s}
.field input{width:100%;height:52px;padding:0 45px;border:1px solid var(--line);border-radius:14px;outline:0;color:var(--ink);font:500 14px 'DM Sans',sans-serif;background:rgba(255,255,255,.04);transition:.25s}
.field input::placeholder{color:#77849a}
.field input:focus{border-color:var(--cyan);background:rgba(105,232,255,.06);box-shadow:0 0 0 4px rgba(105,232,255,.08),0 8px 25px rgba(0,0,0,.15)}
.field:focus-within i:not(.toggle i){color:var(--cyan)}

/* Password toggle button perfectly inside the right side of input box */
.toggle{position:absolute;right:16px;top:50%;transform:translateY(-50%);border:0;background:none;color:#738199;cursor:pointer;padding:8px;z-index:10;display:grid;place-items:center;transition:color 0.2s}
.toggle:hover{color:var(--cyan)}
.toggle i{font-size:15px;position:relative !important;left:unset !important;top:unset !important;transform:none !important;}

.submit{width:100%;height:52px;border:0;border-radius:14px;color:#06111c;cursor:pointer;font-weight:800;letter-spacing:.6px;background:linear-gradient(100deg,var(--cyan),#a4f5ff 45%,var(--violet));box-shadow:0 12px 28px rgba(105,232,255,.25);transition:.25s;position:relative;overflow:hidden;margin-top:6px}
.submit:before{content:"";position:absolute;inset:0;background:linear-gradient(110deg,transparent 25%,rgba(255,255,255,.55),transparent 75%);transform:translateX(-120%);transition:.6s}
.submit:hover{transform:translateY(-2px);box-shadow:0 16px 35px rgba(105,232,255,.4)}
.submit:hover:before{transform:translateX(120%)}
.submit span,.submit i{position:relative}

.links{text-align:center;color:var(--muted);font-size:13px;margin-top:22px}
.links a{color:var(--cyan);font-weight:700;text-decoration:none}
.links a:hover{text-decoration:underline}
.home{display:inline-block;margin-top:16px;color:#8996ab!important;font-size:12px}
.home:hover{color:var(--ink)!important}

@keyframes appear{from{opacity:0;transform:translateY(20px) scale(.98)}to{opacity:1;transform:none}}
@keyframes slowZoom{from{transform:scale(1.05)}to{transform:scale(1.1)}
@keyframes float{50%{transform:translate(20px,25px) scale(1.05)}}
@keyframes spin{to{transform:rotate(360deg)}}
@keyframes pulse{50%{box-shadow:0 0 35px rgba(155,124,255,.6);transform:scale(1.03)}}

@media(max-width:800px){.shell{grid-template-columns:1fr;min-height:auto}.visual{min-height:260px;padding:30px;border-right:0;border-bottom:1px solid var(--line)}.visual h1{font-size:32px}.form-area{padding:35px 24px}}
</style>
</head>
<body>
<div class="noise"></div>
<div class="orb one"></div>
<div class="orb two"></div>
<main class="shell">
  <section class="visual">
    <div>
      <div class="eyebrow">⚡ Campus Intelligence Hub 🚀</div>
      <h1>Unlock your <span>campus</span> experience.</h1>
      <p>Sign in to discover events, manage OD leaves, download verified certificates and stay connected with your college community effortlessly.</p>
    </div>
  </section>
  <section class="form-area">
    <div class="form-box">
      <div class="brand">
        <div class="logo"><i class="fa-solid fa-graduation-cap"></i></div>
        <div><strong>CampusPulse</strong><small>Smart campus portal</small></div>
      </div>
      <h2 class="heading">Welcome back 👋</h2>
      <p class="subheading">Enter your credentials to access your account.</p>

      <?php if ($flash): ?>
        <div class="alert <?= $flash['type'] === 'success' ? 'success' : '' ?>">
          <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
          <span><?= htmlspecialchars($flash['message']) ?></span>
        </div>
      <?php endif; ?>

      <?php if ($activeAdmin || $activeStudent): ?>
        <div style="margin-bottom:16px;padding:12px 14px;border-radius:12px;background:rgba(105,232,255,.08);border:1px solid rgba(105,232,255,.28);font-size:12px;color:#e2e8f0;display:flex;flex-direction:column;gap:8px;">
          <strong style="color:#69e8ff;font-size:11px;text-transform:uppercase;letter-spacing:.6px;">Active Browser Sessions</strong>
          <?php if ($activeAdmin): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
              <span>Admin: <strong><?= htmlspecialchars($activeAdmin['full_name']) ?></strong></span>
              <a href="<?= BASE_URL ?>/admin/dashboard.php" style="color:#69e8ff;font-weight:700;text-decoration:none;">Open Admin &rarr;</a>
            </div>
          <?php endif; ?>
          <?php if ($activeStudent): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
              <span>Student: <strong><?= htmlspecialchars($activeStudent['full_name']) ?></strong></span>
              <a href="<?= BASE_URL ?>/student/overview.php" style="color:#69e8ff;font-weight:700;text-decoration:none;">Open Student &rarr;</a>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert">
          <i class="fa-solid fa-circle-exclamation"></i>
          <span><?= htmlspecialchars($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" action="" id="loginForm">
        <div class="field">
          <i class="fa-regular fa-user"></i>
          <input type="text" name="identifier" placeholder="Email or roll number" value="<?= htmlspecialchars($_POST['identifier'] ?? '') ?>" autocomplete="username" required>
        </div>
        <div class="field">
          <i class="fa-solid fa-lock"></i>
          <input type="password" name="password" id="password" placeholder="Enter your password" autocomplete="current-password" required>
          <button class="toggle" type="button" aria-label="Show password" onclick="togglePassword()">
            <i class="fa-regular fa-eye" id="eye"></i>
          </button>
        </div>
        <button class="submit" type="submit">
          <span>Sign in to portal &rarr;</span>
        </button>
      </form>

      <div class="links">
        Don't have an account? <a href="<?= BASE_URL ?>/auth/register.php">Create one</a><br>
        <a class="home" href="<?= BASE_URL ?>/index.php"><i class="fa-solid fa-arrow-left"></i> Back to home</a>
      </div>
    </div>
  </section>
</main>
<script>
function togglePassword(){
  const p = document.getElementById('password');
  const e = document.getElementById('eye');
  const show = p.type === 'password';
  p.type = show ? 'text' : 'password';
  e.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
}
document.getElementById('loginForm').addEventListener('submit', () => {
  const btn = document.querySelector('.submit');
  btn.style.opacity = '0.8';
  btn.style.pointerEvents = 'none';
});
</script>
</body>
</html>