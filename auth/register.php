<?php
require_once __DIR__ . '/../config/db.php';
$error = '';
$registered = false;
$selectedDepartment = $_POST['department'] ?? '';
$selectedSemester = $_POST['semester'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = sanitize($_POST['full_name'] ?? '');
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $rollNumber = strtoupper(sanitize($_POST['roll_number'] ?? ''));
    $department = sanitize($_POST['department'] ?? 'BCA');
    $semester = sanitize($_POST['semester'] ?? 'Semester 5');
    $phone = sanitize($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPass = $_POST['confirm_password'] ?? '';

    if (!$fullName || !$email || !$rollNumber || !$password || !$department || !$semester) {
        $error = 'Please complete all required fields.';
    } elseif ($phone !== '' && !preg_match('/^\d{10}$/', $phone)) {
        $error = 'Phone number must contain exactly 10 digits.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid academic email address.';
    } elseif ($password !== $confirmPass) {
        $error = 'Passwords do not match. Please re-enter carefully.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? OR roll_number = ? LIMIT 1');
        $stmt->execute([$email, $rollNumber]);
        if ($stmt->fetch()) {
            $error = 'An account with this email or roll number already exists. Please sign in.';
        } else {
            $insert = $pdo->prepare("INSERT INTO users (full_name, email, password, roll_number, department, semester, phone, role) VALUES (?, ?, ?, ?, ?, ?, ?, 'student')");
            $insert->execute([$fullName, $email, password_hash($password, PASSWORD_BCRYPT), $rollNumber, $department, $semester, $phone]);
            $registered = true;
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Registration | CampusPulse</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
:root {
    --ink: #f8fbff;
    --muted: #a8b4c7;
    --cyan: #69e8ff;
    --violet: #9b7cff;
    --line: rgba(255, 255, 255, .14);
    --panel: rgba(11, 18, 34, 0.88);
}
* { box-sizing: border-box; margin: 0; padding: 0; }
body {
    min-height: 100vh;
    overflow-x: hidden;
    color: var(--ink);
    font-family: 'DM Sans', sans-serif;
    background: #070b16;
    display: grid;
    place-items: center;
    position: relative;
    padding: 20px;
}
body:before {
    content: "";
    position: fixed;
    inset: 0;
    /* Background image par shadow/dark overlay yahan increase kiya gaya hai */
    background: linear-gradient(115deg, rgba(4, 8, 20, 0.85), rgba(8, 16, 35, 0.70)), url('https://images.unsplash.com/photo-1523240795612-9a054b0db644?auto=format&fit=crop&w=2200&q=85') center/cover;
    z-index: -5;
    transform: scale(1.05);
}
.noise {
    position: fixed;
    inset: 0;
    opacity: .08;
    z-index: -1;
    pointer-events: none;
    background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 180 180' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='3' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='.5'/%3E%3C/svg%3E");
}
.orb {
    position: fixed;
    border-radius: 50%;
    filter: blur(2px);
    pointer-events: none;
    z-index: -2;
}
.orb.one { width: 340px; height: 340px; left: -100px; top: -90px; background: radial-gradient(circle, rgba(105, 232, 255, .34), transparent 68%); }
.orb.two { width: 420px; height: 420px; right: -150px; bottom: -170px; background: radial-gradient(circle, rgba(155, 124, 255, .36), transparent 68%); }

.shell {
    width: 100%;
    max-width: 680px;
    border: 1px solid rgba(255, 255, 255, .17);
    border-radius: 32px;
    background: var(--panel);
    box-shadow: 0 30px 100px rgba(0, 0, 0, .6), 0 0 60px rgba(105, 232, 255, .1);
    backdrop-filter: blur(25px);
    padding: 42px;
    animation: appear .8s cubic-bezier(.2, .8, .2, 1);
}

.registration-complete { text-align: center; padding: 50px 30px; }
.registration-complete > section { display: none; }
.done { display: grid; place-content: center; animation: doneIn .5s ease; }
.done-icon { width: 78px; height: 78px; margin: 0 auto 18px; display: grid; place-items: center; border-radius: 50%; background: #37e49b; color: #06111c; font-size: 34px; box-shadow: 0 0 0 10px rgba(55, 228, 155, .15), 0 0 35px rgba(55, 228, 155, .5); animation: donePulse 1.3s infinite; }
.done h3 { font: 700 24px 'Space Grotesk', sans-serif; }
.done p { color: var(--muted); font-size: 13px; margin-top: 6px; }
.done small { display: block; color: var(--cyan); margin-top: 16px; font-size: 12px; }

.top { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; }
.brand { display: flex; align-items: center; gap: 12px; font: 700 18px 'Space Grotesk', sans-serif; }
.brand i { width: 38px; height: 38px; display: grid; place-items: center; border-radius: 12px; color: #06111c; background: linear-gradient(135deg, var(--cyan), var(--violet)); box-shadow: 0 0 20px rgba(105, 232, 255, .3); }

.top small { font-size: 14px; color: var(--muted); }
.top small a { color: var(--cyan); font-weight: 700; text-decoration: none; font-size: 14px; }
.top small a:hover { text-decoration: underline; }

.title-row { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 20px; }
.title { font: 700 24px 'Space Grotesk', sans-serif; letter-spacing: -0.5px; }
.title-row p { font-size: 12px; color: var(--muted); }

.steps { display: flex; align-items: center; margin-bottom: 22px; }
.step { display: flex; align-items: center; gap: 8px; font-size: 11px; color: var(--muted); font-weight: 700; }
.step b { width: 26px; height: 26px; display: grid; place-items: center; border: 1px solid var(--line); border-radius: 50%; background: rgba(255, 255, 255, .04); }
.step.active { color: var(--ink); }
.step.active b { border-color: var(--cyan); background: rgba(105, 232, 255, .15); color: var(--cyan); box-shadow: 0 0 10px rgba(105, 232, 255, .2); }
.step.completed { color: #37e49b; }
.step.completed b { border-color: #37e49b; background: rgba(55, 228, 155, .15); color: #37e49b; }
.line { flex: 1; height: 1px; background: var(--line); margin: 0 8px; }

.alert { padding: 12px 14px; margin-bottom: 16px; border: 1px solid rgba(255, 74, 105, .3); border-radius: 12px; background: rgba(255, 74, 105, .12); color: #ffb4c0; font-size: 12px; }

.page { display: none; }
.page.active { display: block; animation: slide .35s ease; }
.page-heading { margin-bottom: 16px; }
.page-heading strong { font-size: 15px; }
.page-heading span { display: block; margin-top: 2px; color: var(--muted); font-size: 12px; }

.grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.field { margin-bottom: 14px; }
.full { grid-column: 1 / -1; }
.label { display: flex; justify-content: space-between; margin-bottom: 6px; font-size: 11px; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; color: var(--muted); }

.input { position: relative; }
.input > i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #738199; z-index: 1; transition: .25s; }
.input input, .input select { width: 100%; height: 48px; padding: 0 40px 0 42px; border: 1px solid var(--line); border-radius: 12px; background: rgba(255, 255, 255, .04); color: var(--ink); outline: none; font: 500 13px 'DM Sans', sans-serif; transition: .25s; }
.input select { padding-left: 14px; cursor: pointer; }
.input select option { background: #0b1222; color: var(--ink); }
.input input::placeholder { color: #77849a; }
.input input:focus, .input select:focus { border-color: var(--cyan); background: rgba(105, 232, 255, .06); box-shadow: 0 0 0 4px rgba(105, 232, 255, .08), 0 8px 20px rgba(0, 0, 0, .15); }
.field:focus-within .input > i { color: var(--cyan); }

.eye { position: absolute; right: 14px; top: 50%; transform: translateY(-50%); border: 0; background: none; color: #738199; cursor: pointer; padding: 6px; z-index: 10; transition: color .2s; }
.eye:hover { color: var(--cyan); }
.eye i { font-size: 14px; }

.meter { height: 4px; margin-top: 6px; background: rgba(255, 255, 255, .08); border-radius: 10px; overflow: hidden; }
.meter span { display: block; width: 0; height: 100%; background: var(--cyan); transition: .3s; }
.meter-text { display: block; margin-top: 4px; font-size: 10px; color: var(--muted); }

.actions { display: flex; gap: 10px; margin-top: 18px; }
.btn { height: 48px; border: 0; border-radius: 12px; padding: 0 20px; font: 700 13px 'DM Sans', sans-serif; cursor: pointer; transition: .25s; }
.btn.next, .btn.create { flex: 1; color: #06111c; background: linear-gradient(100deg, var(--cyan), #a4f5ff 45%, var(--violet)); box-shadow: 0 10px 25px rgba(105, 232, 255, .25); }
.btn.next:hover, .btn.create:hover { transform: translateY(-2px); box-shadow: 0 14px 30px rgba(105, 232, 255, .4); }
.btn.back-btn { background: rgba(255, 255, 255, .06); border: 1px solid var(--line); color: var(--ink); }
.btn.back-btn:hover { background: rgba(255, 255, 255, .1); }

.review { padding: 12px 14px; margin-top: 12px; border: 1px dashed var(--line); border-radius: 12px; background: rgba(255, 255, 255, .02); font-size: 12px; color: var(--muted); line-height: 1.5; }
.review strong { display: block; color: var(--ink); font-size: 13px; margin-bottom: 2px; }

.home-link { text-align: center; margin-top: 16px; }
.home-link a { color: var(--muted); font-size: 12px; text-decoration: none; }
.home-link a:hover { color: var(--cyan); }

@keyframes appear { from { opacity: 0; transform: translateY(20px) scale(.98); } to { opacity: 1; transform: none; } }
@keyframes slide { from { opacity: 0; transform: translateX(10px); } to { opacity: 1; transform: none; } }
@keyframes doneIn { from { opacity: 0; transform: scale(.9); } to { opacity: 1; transform: none; } }
@keyframes donePulse { 50% { transform: scale(1.06); } }

@media(max-width: 600px) {
    .shell { padding: 25px; border-radius: 20px; }
    .grid { grid-template-columns: 1fr; }
}
</style>
</head>
<body>
<div class="noise"></div>
<div class="orb one"></div>
<div class="orb two"></div>

<main class="shell <?= $registered ? 'registration-complete' : '' ?>">
  <?php if ($registered): ?>
    <div class="done">
      <div class="done-icon"><i class="fa-solid fa-check"></i></div>
      <h3>Registration complete! 🎉</h3>
      <p>Your CampusPulse account was created successfully.</p>
      <small>Redirecting to login...</small>
      <script>setTimeout(() => { window.location.href = <?= json_encode(BASE_URL . '/auth/login.php') ?>; }, 1800);</script>
    </div>
  <?php endif; ?>

  <section>
    <div class="top">
      <div class="brand"><i class="fa-solid fa-graduation-cap"></i> CampusPulse</div>
      <small>Already joined? <a href="<?= BASE_URL ?>/auth/login.php">Sign in</a></small>
    </div>

    <div class="title-row">
      <h2 class="title">Create profile 👋</h2>
      <p id="counter">Step 1 of 3</p>
    </div>

    <div class="steps">
      <div class="step active" id="s1"><b>1</b><span>About you</span></div>
      <div class="line"></div>
      <div class="step" id="s2"><b>2</b><span>Academics</span></div>
      <div class="line"></div>
      <div class="step" id="s3"><b>3</b><span>Security</span></div>
    </div>

    <?php if ($error): ?>
      <div class="alert"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="" id="registration">
      <!-- Page 1 -->
      <div class="page active" data-page="1">
        <div class="page-heading">
          <strong>Let’s start with the basics</strong>
          <span>Tell us a little about yourself.</span>
        </div>
        <div class="grid">
          <div class="field full">
            <label class="label">Full Name</label>
            <div class="input">
              <i class="fa-regular fa-user"></i>
              <input name="full_name" data-required placeholder="e.g. Rahul Sharma" value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>">
            </div>
          </div>
          <div class="field">
            <label class="label">Email Address</label>
            <div class="input">
              <i class="fa-regular fa-envelope"></i>
              <input type="email" name="email" data-required placeholder="you@student.edu" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>
          </div>
          <div class="field">
            <label class="label">Phone <small style="color:var(--muted);">(optional)</small></label>
            <div class="input">
              <i class="fa-solid fa-phone"></i>
              <input type="tel" name="phone" inputmode="numeric" maxlength="10" pattern="[0-9]{10}" placeholder="10-digit number" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
            </div>
          </div>
        </div>
        <div class="actions">
          <button type="button" class="btn next" onclick="nextPage()">Continue &rarr;</button>
        </div>
      </div>

      <!-- Page 2 -->
      <div class="page" data-page="2">
        <div class="page-heading">
          <strong>Set your academic details</strong>
          <span>Help us personalize your campus experience.</span>
        </div>
        <div class="grid">
          <div class="field full">
            <label class="label">Roll Number</label>
            <div class="input">
              <i class="fa-solid fa-id-card"></i>
              <input name="roll_number" data-required placeholder="e.g. 23BCA101" value="<?= htmlspecialchars($_POST['roll_number'] ?? '') ?>">
            </div>
          </div>
          <div class="field">
            <label class="label">Department</label>
            <div class="input">
              <select name="department" data-required>
                <option value="" <?= $selectedDepartment === '' ? 'selected' : '' ?> disabled>Select department</option>
                <option <?= $selectedDepartment === 'BCA' ? 'selected' : '' ?>>BCA</option>
                <option <?= $selectedDepartment === 'B.Tech CS/IT' ? 'selected' : '' ?>>B.Tech CS/IT</option>
                <option <?= $selectedDepartment === 'BBA' ? 'selected' : '' ?>>BBA</option>
                <option <?= $selectedDepartment === 'B.Sc IT' ? 'selected' : '' ?>>B.Sc IT</option>
                <option <?= $selectedDepartment === 'MCA' ? 'selected' : '' ?>>MCA</option>
              </select>
            </div>
          </div>
          <div class="field">
            <label class="label">Semester</label>
            <div class="input">
              <select name="semester" data-required>
                <option value="" <?= $selectedSemester === '' ? 'selected' : '' ?> disabled>Select semester</option>
                <option <?= $selectedSemester === 'Semester 1' ? 'selected' : '' ?>>Semester 1</option>
                <option <?= $selectedSemester === 'Semester 2' ? 'selected' : '' ?>>Semester 2</option>
                <option <?= $selectedSemester === 'Semester 3' ? 'selected' : '' ?>>Semester 3</option>
                <option <?= $selectedSemester === 'Semester 4' ? 'selected' : '' ?>>Semester 4</option>
                <option <?= $selectedSemester === 'Semester 5' ? 'selected' : '' ?>>Semester 5</option>
                <option <?= $selectedSemester === 'Semester 6' ? 'selected' : '' ?>>Semester 6</option>
              </select>
            </div>
          </div>
        </div>
        <div class="actions">
          <button type="button" class="btn back-btn" onclick="prevPage()"><i class="fa-solid fa-arrow-left"></i> Back</button>
          <button type="button" class="btn next" onclick="nextPage()">Continue &rarr;</button>
        </div>
      </div>

      <!-- Page 3 -->
      <div class="page" data-page="3">
        <div class="page-heading">
          <strong>Secure your account</strong>
          <span>Create a password to finish your profile.</span>
        </div>
        <div class="grid">
          <div class="field">
            <label class="label">Password</label>
            <div class="input">
              <i class="fa-solid fa-lock"></i>
              <input type="password" name="password" id="password" data-required minlength="6" placeholder="Min. 6 chars">
              <button type="button" class="eye" onclick="toggle('password','eye1')">
                <i id="eye1" class="fa-regular fa-eye"></i>
              </button>
            </div>
            <div class="meter"><span id="meter"></span></div>
            <small id="meterText" class="meter-text">Use 6+ characters</small>
          </div>
          <div class="field">
            <label class="label">Confirm Password</label>
            <div class="input">
              <i class="fa-solid fa-shield-halved"></i>
              <input type="password" name="confirm_password" id="confirm" data-required placeholder="Re-type password">
              <button type="button" class="eye" onclick="toggle('confirm','eye2')">
                <i id="eye2" class="fa-regular fa-eye"></i>
              </button>
            </div>
          </div>
        </div>
        <div class="review">
          <strong>🎉 Almost done!</strong> Your account will unlock events, certificates and campus opportunities.
        </div>
        <div class="actions">
          <button type="button" class="btn back-btn" onclick="prevPage()"><i class="fa-solid fa-arrow-left"></i> Back</button>
          <button type="submit" class="btn create">Create account 🚀</button>
        </div>
      </div>
    </form>
  </section>

  <div class="home-link">
    <a href="<?= BASE_URL ?>/index.php"><i class="fa-solid fa-arrow-left"></i> Back to home</a>
  </div>
</main>

<script>
let page = 1, pages = [...document.querySelectorAll('.page')];
function update() {
  pages.forEach((x, i) => x.classList.toggle('active', i === page - 1));
  for (let i = 1; i <= 3; i++) {
    let s = document.getElementById('s' + i);
    s.classList.toggle('active', i === page);
    s.classList.toggle('completed', i < page);
    s.querySelector('b').innerHTML = i < page ? '✓' : i;
  }
  document.getElementById('counter').textContent = 'Step ' + page + ' of 3';
}
function check() {
  let ok = true;
  pages[page - 1].querySelectorAll('[data-required]').forEach(x => {
    if (!x.value.trim()) {
      x.style.borderColor = '#ff4b69';
      ok = false;
    } else {
      x.style.borderColor = 'var(--line)';
    }
  });
  return ok;
}
function nextPage() { if (page < 3 && check()) { page++; update(); } }
function prevPage() { if (page > 1) { page--; update(); } }
function toggle(id, e) {
  let x = document.getElementById(id), i = document.getElementById(e), show = x.type === 'password';
  x.type = show ? 'text' : 'password';
  i.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
}
const phoneInput = document.querySelector('[name="phone"]');
if (phoneInput) {
  phoneInput.addEventListener('input', () => {
    phoneInput.value = phoneInput.value.replace(/\D/g, '').slice(0, 10);
  });
}
document.getElementById('password').addEventListener('input', e => {
  let n = e.target.value.length, c = n >= 10 ? '#37e49b' : n >= 6 ? '#ffd166' : '#ff4b69';
  document.getElementById('meter').style.width = Math.min(100, n * 16.6) + '%';
  document.getElementById('meter').style.background = c;
  document.getElementById('meterText').textContent = n >= 10 ? 'Strong password' : n >= 6 ? 'Good password' : 'Use 6+ characters';
});
document.getElementById('registration').addEventListener('submit', e => {
  let p = document.getElementById('password').value, c = document.getElementById('confirm').value;
  if (!check() || p !== c) {
    e.preventDefault();
    alert('Please check all required fields and confirm your password.');
  }
});
</script>
</body>
</html>