<?php
// index.php - CampusPulse Main Home Page
require_once __DIR__ . '/config/db.php';
sendNoCacheHeaders();

$adminUser   = getPortalAuthenticatedUser('admin');
$studentUser = getPortalAuthenticatedUser('student');

// Fetch live database stats & featured upcoming events safely
$totalEvents = 0;
$totalClubs  = 0;
$totalRegs   = 0;
$featuredEvents = [];

try {
    $totalEvents = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE is_deleted = 0 AND status != 'cancelled'")->fetchColumn();
    $totalClubs  = (int)$pdo->query("SELECT COUNT(*) FROM clubs WHERE is_deleted = 0")->fetchColumn();
    $totalRegs   = (int)$pdo->query("SELECT COUNT(*) FROM event_registrations WHERE is_deleted = 0 AND status NOT IN ('cancelled', 'expired')")->fetchColumn();

    $featuredEvents = $pdo->query("
        SELECT e.*, c.club_name, v.venue_name
        FROM events e
        JOIN clubs c ON e.club_id = c.id
        JOIN venues v ON e.venue_id = v.id
        WHERE e.is_deleted = 0 AND e.status IN ('upcoming', 'ongoing')
        ORDER BY e.event_date ASC, e.id DESC
        LIMIT 3
    ")->fetchAll();
} catch (Exception $e) {
    error_log('Home page metrics error: ' . $e->getMessage());
}
?>
<!doctype html>
<html lang="en" class="dark scroll-smooth">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CampusPulse | Smart Campus Events &amp; Student Activity Hub</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <style>
    body {
      font-family: 'DM Sans', sans-serif;
      background: #060911;
      color: #f8fbff;
    }
    h1, h2, h3, .font-heading {
      font-family: 'Plus Jakarta Sans', sans-serif;
    }
    .glass {
      background: rgba(12, 18, 36, 0.72);
      backdrop-filter: blur(18px);
      -webkit-backdrop-filter: blur(18px);
    }
    .text-gradient {
      background: linear-gradient(95deg, #22d3ee, #60a5fa, #a855f7);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
    }
  </style>
</head>
<body class="min-h-screen flex flex-col relative overflow-x-hidden selection:bg-cyan-400 selection:text-slate-950">

  <!-- Ambient Glows -->
  <div class="fixed inset-0 pointer-events-none -z-10 overflow-hidden">
    <div class="absolute -top-32 left-1/4 w-[520px] h-[340px] bg-cyan-500/15 blur-[130px] rounded-full"></div>
    <div class="absolute top-1/3 right-10 w-[420px] h-[340px] bg-purple-600/15 blur-[130px] rounded-full"></div>
  </div>

  <!-- Navbar -->
  <header class="sticky top-0 z-40 border-b border-white/10 bg-[#070b16]/85 backdrop-blur-xl">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between gap-4">
      <a href="<?= BASE_URL ?>/index.php" class="flex items-center gap-3 group">
        <div class="w-11 h-11 rounded-2xl bg-gradient-to-tr from-cyan-400 via-blue-600 to-purple-600 flex items-center justify-center text-slate-950 shadow-lg shadow-cyan-500/20 group-hover:scale-105 transition-transform">
          <i class="fa-solid fa-graduation-cap text-lg"></i>
        </div>
        <div>
          <span class="text-xl font-black tracking-tight text-white font-heading">Campus<span class="text-cyan-400">Pulse</span></span>
          <span class="block text-[10px] uppercase tracking-widest text-cyan-400/80 font-bold">Campus Activity Ecosystem</span>
        </div>
      </a>

      <div class="flex flex-wrap items-center gap-2.5">
        <?php if ($studentUser): ?>
          <a href="<?= BASE_URL ?>/student/overview.php" class="px-4 py-2.5 rounded-xl bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-300 border border-cyan-500/40 text-xs font-extrabold flex items-center gap-2 transition-all">
            <i class="fa-solid fa-user-graduate"></i>
            <span>Student: <?= htmlspecialchars($studentUser['full_name']) ?></span>
          </a>
        <?php else: ?>
          <a href="<?= BASE_URL ?>/auth/login.php?portal=student" class="px-4 py-2.5 rounded-xl bg-white/5 hover:bg-white/10 text-slate-200 border border-white/15 text-xs font-bold flex items-center gap-2 transition-all">
            <i class="fa-solid fa-right-to-bracket text-cyan-400"></i>
            <span>Student Login</span>
          </a>
        <?php endif; ?>

        <?php if ($adminUser): ?>
          <a href="<?= BASE_URL ?>/admin/dashboard.php" class="px-4 py-2.5 rounded-xl bg-purple-500/20 hover:bg-purple-500/30 text-purple-200 border border-purple-500/40 text-xs font-extrabold flex items-center gap-2 transition-all">
            <i class="fa-solid fa-shield-halved"></i>
            <span>Admin: <?= htmlspecialchars($adminUser['full_name']) ?></span>
          </a>
        <?php else: ?>
          <a href="<?= BASE_URL ?>/auth/login.php?portal=admin" class="px-4 py-2.5 rounded-xl bg-purple-600/20 hover:bg-purple-600/30 text-purple-200 border border-purple-500/35 text-xs font-bold flex items-center gap-2 transition-all">
            <i class="fa-solid fa-shield-halved text-purple-300"></i>
            <span>Admin Login</span>
          </a>
        <?php endif; ?>

        <a href="<?= BASE_URL ?>/auth/register.php" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-cyan-400 to-blue-500 hover:from-cyan-300 hover:to-blue-400 text-slate-950 text-xs font-black shadow-lg shadow-cyan-500/20 transition-all">
          Register
        </a>
      </div>
    </div>
  </header>

  <!-- Hero Section -->
  <main class="flex-1">
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-14 pb-16 text-center">
      <div class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full glass border border-cyan-500/30 text-cyan-300 text-xs font-bold uppercase tracking-wider mb-6">
        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
        Unified Student Portal &amp; Event Operations Control Center
      </div>

      <h1 class="text-4xl sm:text-6xl font-black tracking-tight leading-tight max-w-4xl mx-auto">
        Discover Campus Events.<br>
        <span class="text-gradient">Participate, Compete &amp; Achieve.</span>
      </h1>

      <p class="mt-5 text-base sm:text-lg text-slate-300 max-w-2xl mx-auto leading-relaxed">
        One unified platform for campus events, 4-digit gate passes, waitlist management, multi-round tracking, volunteer OD slips, digital certificates, and lost &amp; found resolution.
      </p>

      <!-- Dual Portal Action Buttons -->
      <div class="mt-9 flex flex-wrap items-center justify-center gap-4">
        <a href="<?= $studentUser ? BASE_URL . '/student/overview.php' : BASE_URL . '/auth/login.php?portal=student' ?>"
           class="px-7 py-3.5 rounded-2xl bg-gradient-to-r from-cyan-400 to-blue-600 hover:from-cyan-300 hover:to-blue-500 text-slate-950 font-black text-sm shadow-xl shadow-cyan-500/25 flex items-center gap-2.5 transition-all">
          <i class="fa-solid fa-graduation-cap"></i>
          <span><?= $studentUser ? 'Go to Student Dashboard' : 'Enter Student Portal' ?></span>
          <i class="fa-solid fa-arrow-right"></i>
        </a>

        <a href="<?= $adminUser ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/auth/login.php?portal=admin' ?>"
           class="px-7 py-3.5 rounded-2xl glass border border-purple-500/40 hover:border-purple-400 text-purple-200 hover:text-white font-extrabold text-sm flex items-center gap-2.5 transition-all">
          <i class="fa-solid fa-shield-halved text-purple-400"></i>
          <span><?= $adminUser ? 'Go to Admin Control Center' : 'Admin Operations Login' ?></span>
        </a>

        <a href="<?= BASE_URL ?>/auth/register.php"
           class="px-6 py-3.5 rounded-2xl glass border border-white/15 hover:border-cyan-400/50 text-slate-200 hover:text-white font-bold text-sm flex items-center gap-2 transition-all">
          <i class="fa-solid fa-user-plus text-cyan-400"></i>
          <span>Create Account</span>
        </a>
      </div>

      <!-- Live Database Metrics -->
      <div class="mt-12 grid grid-cols-1 sm:grid-cols-3 gap-4 max-w-3xl mx-auto">
        <div class="glass p-5 rounded-2xl border border-white/10">
          <div class="text-3xl font-black text-cyan-400 font-heading"><?= $totalEvents ?></div>
          <div class="text-xs text-slate-400 mt-1 uppercase tracking-wider font-bold">Active Campus Events</div>
        </div>
        <div class="glass p-5 rounded-2xl border border-white/10">
          <div class="text-3xl font-black text-purple-400 font-heading"><?= $totalClubs ?></div>
          <div class="text-xs text-slate-400 mt-1 uppercase tracking-wider font-bold">Clubs &amp; Chapters</div>
        </div>
        <div class="glass p-5 rounded-2xl border border-white/10">
          <div class="text-3xl font-black text-emerald-400 font-heading"><?= $totalRegs ?></div>
          <div class="text-xs text-slate-400 mt-1 uppercase tracking-wider font-bold">Student Passes Issued</div>
        </div>
      </div>
    </section>

    <!-- Featured Upcoming Events -->
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-16">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h2 class="text-2xl font-black text-white">Upcoming &amp; Live Events</h2>
          <p class="text-xs text-slate-400 mt-1">Live schedule synced directly from campus_events_db</p>
        </div>
        <a href="<?= $studentUser ? BASE_URL . '/student/events.php' : BASE_URL . '/auth/login.php?portal=student' ?>" class="text-xs font-bold text-cyan-400 hover:underline">
          Explore All Events &rarr;
        </a>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <?php if (empty($featuredEvents)): ?>
          <div class="md:col-span-3 glass p-8 rounded-3xl border border-white/10 text-center text-sm text-slate-400">
            No upcoming events scheduled yet. Sign in as Admin to create your first event!
          </div>
        <?php else: ?>
          <?php foreach ($featuredEvents as $ev): ?>
            <div class="glass rounded-3xl border border-white/10 hover:border-cyan-400/40 overflow-hidden flex flex-col transition-all">
              <div class="h-44 overflow-hidden relative">
                <img src="<?= htmlspecialchars(getEventImage($ev)) ?>" alt="<?= htmlspecialchars($ev['title']) ?>" class="w-full h-full object-cover">
                <span class="absolute top-3 left-3 px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-slate-950/80 text-cyan-300 border border-cyan-400/30">
                  <?= htmlspecialchars(str_replace('_', ' ', $ev['event_type'])) ?>
                </span>
              </div>
              <div class="p-5 flex-1 flex flex-col justify-between space-y-4">
                <div class="space-y-2">
                  <div class="text-[11px] text-slate-400 font-semibold">
                    <i class="fa-regular fa-calendar text-cyan-400 mr-1"></i> <?= date('d M Y', strtotime($ev['event_date'])) ?>
                    &bull; <?= htmlspecialchars($ev['club_name']) ?>
                  </div>
                  <h3 class="text-lg font-extrabold text-white leading-snug"><?= htmlspecialchars($ev['title']) ?></h3>
                  <p class="text-xs text-slate-400 line-clamp-2"><?= htmlspecialchars($ev['description']) ?></p>
                </div>
                <div class="pt-3 border-t border-white/10 flex items-center justify-between text-xs">
                  <span class="text-slate-300 truncate max-w-[60%]"><i class="fa-solid fa-location-dot text-purple-400 mr-1"></i> <?= htmlspecialchars($ev['venue_name']) ?></span>
                  <a href="<?= $studentUser ? BASE_URL . '/student/event_detail.php?id=' . (int)$ev['id'] : BASE_URL . '/auth/login.php?portal=student' ?>" class="font-bold text-cyan-400 hover:underline">
                    View &rarr;
                  </a>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>

    <!-- Platform Modules Grid -->
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-16">
      <h2 class="text-xl font-black text-white mb-5">Core Platform Modules</h2>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="glass p-5 rounded-2xl border border-white/10 space-y-2">
          <div class="w-10 h-10 rounded-xl bg-cyan-500/15 text-cyan-400 flex items-center justify-center"><i class="fa-solid fa-ticket"></i></div>
          <h3 class="text-sm font-extrabold text-white">4-Digit Pass &amp; Waitlist</h3>
          <p class="text-xs text-slate-400">Instant gate PIN passes, capacity control, and automated waitlist seat reclamation.</p>
        </div>
        <div class="glass p-5 rounded-2xl border border-white/10 space-y-2">
          <div class="w-10 h-10 rounded-xl bg-amber-500/15 text-amber-400 flex items-center justify-center"><i class="fa-solid fa-trophy"></i></div>
          <h3 class="text-sm font-extrabold text-white">Multi-Round Tracking</h3>
          <p class="text-xs text-slate-400">Draft/publish competition stages, scoreboards, feedback, and qualification progress.</p>
        </div>
        <div class="glass p-5 rounded-2xl border border-white/10 space-y-2">
          <div class="w-10 h-10 rounded-xl bg-purple-500/15 text-purple-400 flex items-center justify-center"><i class="fa-solid fa-award"></i></div>
          <h3 class="text-sm font-extrabold text-white">Certificates &amp; OD Slips</h3>
          <p class="text-xs text-slate-400">Printable Winner, Runner-Up &amp; Participation credentials plus verified volunteer OD slips.</p>
        </div>
        <div class="glass p-5 rounded-2xl border border-white/10 space-y-2">
          <div class="w-10 h-10 rounded-xl bg-emerald-500/15 text-emerald-400 flex items-center justify-center"><i class="fa-solid fa-boxes-packing"></i></div>
          <h3 class="text-sm font-extrabold text-white">Lost &amp; Found + Helpdesk</h3>
          <p class="text-xs text-slate-400">Smart item matching, security-question claims, and coordinator support ticket resolution.</p>
        </div>
      </div>
    </section>
  </main>

  <footer class="border-t border-white/10 py-6 text-center text-xs text-slate-500">
    &copy; <?= date('Y') ?> <span class="text-cyan-400 font-bold">CampusPulse</span> &bull; Campus Events &amp; Activities Management System
  </footer>

</body>
</html>
