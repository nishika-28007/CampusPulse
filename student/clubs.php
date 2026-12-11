<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

// Handle Action: Toggle Follow Club
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_toggle_follow'])) {
    $clubId = (int)$_POST['club_id'];
    $chk = $pdo->prepare("SELECT id FROM club_follows WHERE club_id = ? AND user_id = ?");
    $chk->execute([$clubId, $currentUser['id']]);
    $follow = $chk->fetch();

    if ($follow) {
        $del = $pdo->prepare("DELETE FROM club_follows WHERE id = ?");
        $del->execute([$follow['id']]);
        setFlash('info', 'Unfollowed club. You will no longer receive live announcements in your feed.');
    } else {
        $ins = $pdo->prepare("INSERT INTO club_follows (club_id, user_id) VALUES (?, ?)");
        $ins->execute([$clubId, $currentUser['id']]);
        setFlash('success', '⭐ Following club! New announcements and events will appear in your Overview activity feed.');
    }
    redirect(BASE_URL . '/student/clubs.php');
}

// Handle Action: Apply for Club Membership / Audition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_join_club'])) {
    $clubId = (int)$_POST['club_id'];
    $role   = sanitize($_POST['applied_role'] ?? 'Core Member');
    $sop    = sanitize($_POST['statement_of_purpose'] ?? '');

    $chk = $pdo->prepare("SELECT id FROM club_memberships WHERE club_id = ? AND user_id = ?");
    $chk->execute([$clubId, $currentUser['id']]);

    if ($chk->fetch()) {
        setFlash('info', 'You have already submitted a membership application for this club.');
    } else {
        $ins = $pdo->prepare("INSERT INTO club_memberships (club_id, user_id, applied_role, statement_of_purpose, status) VALUES (?, ?, ?, ?, 'pending')");
        $ins->execute([$clubId, $currentUser['id'], $role, $sop]);
        setFlash('success', 'Application submitted successfully! The club coordinator and faculty advisor will review your profile.');
    }
    redirect(BASE_URL . '/student/clubs.php');
}

// Fetch All Clubs with followers count and user's follow state
$stmt = $pdo->prepare("
    SELECT c.*,
           (SELECT COUNT(*) FROM events WHERE club_id = c.id AND is_deleted = 0 AND status != 'cancelled') AS total_events_hosted,
           (SELECT COUNT(*) FROM club_follows WHERE club_id = c.id) AS followers_count,
           (SELECT COUNT(*) FROM club_follows WHERE club_id = c.id AND user_id = ?) AS is_following,
           (SELECT status FROM club_memberships WHERE club_id = c.id AND user_id = ?) AS user_membership_status,
           (SELECT applied_role FROM club_memberships WHERE club_id = c.id AND user_id = ?) AS user_applied_role
    FROM clubs c
    WHERE c.is_deleted = 0
    ORDER BY c.club_name ASC
");
$stmt->execute([$currentUser['id'], $currentUser['id'], $currentUser['id']]);
$clubs = $stmt->fetchAll();

// Fetch Latest Club Announcements (Campus-Wide Broadcast)
$annStmt = $pdo->query("
    SELECT ca.*, c.club_name 
    FROM club_announcements ca 
    JOIN clubs c ON ca.club_id = c.id 
    WHERE ca.is_deleted = 0 AND c.is_deleted = 0
    ORDER BY ca.created_at DESC 
    LIMIT 3
");
$announcements = $annStmt->fetchAll();

// Fetch all announcements indexed by club_id for club-specific notice view
$clubNoticesMap = [];
$allAnnStmt = $pdo->query("
    SELECT id, club_id, title, content, created_at 
    FROM club_announcements 
    WHERE is_deleted = 0
    ORDER BY created_at DESC
");
while ($ann = $allAnnStmt->fetch(PDO::FETCH_ASSOC)) {
    $cId = (int)$ann['club_id'];
    if (!isset($clubNoticesMap[$cId])) {
        $clubNoticesMap[$cId] = [];
    }
    $clubNoticesMap[$cId][] = [
        'id'             => (int)$ann['id'],
        'title'          => $ann['title'],
        'content'        => $ann['content'],
        'created_at'     => $ann['created_at'],
        'formatted_date' => date('d M Y, h:i A', strtotime($ann['created_at']))
    ];
}

// Fetch upcoming events per club lookup
$eventsByClub = [];
$clubEventsStmt = $pdo->query("
    SELECT id, club_id, title, event_date, start_time, event_type 
    FROM events 
    WHERE event_date >= CURDATE() AND is_deleted = 0 AND status != 'cancelled'
    ORDER BY event_date ASC
");
foreach ($clubEventsStmt->fetchAll() as $ce) {
    $eventsByClub[$ce['club_id']][] = $ce;
}

$pageTitle = "Clubs & Chapters";
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Header Banner -->
<div class="glass-card p-6 sm:p-8 space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
        <div>
            <div class="flex items-center gap-3">
                <span class="px-3 py-1 bg-indigo-500/20 text-indigo-300 rounded-xl text-xs font-black uppercase tracking-wider border border-indigo-500/30">Student Life</span>
                <span class="text-xs text-slate-400 font-bold flex items-center gap-1"><i class="fa-solid fa-star text-amber-400"></i> Active Chapters</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-white mt-2 flex items-center gap-3">
                <i class="fa-solid fa-people-roof text-cyan-400"></i>
                <span>Campus Clubs & Student Societies</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-400 mt-1">Follow societies for live updates, audition for core teams, and participate in club bootcamps</p>
        </div>

        <div class="flex items-center gap-3">
            <a href="<?= BASE_URL ?>/student/events.php" class="px-5 py-3 btn-cyan-gradient font-black text-xs uppercase tracking-wider rounded-2xl shadow-lg shadow-cyan-500/30 flex items-center gap-2">
                <i class="fa-solid fa-calendar-days"></i>
                <span>Club Events Explorer</span>
            </a>
        </div>
    </div>
</div>

<!-- ==========================================
     CLUB ANNOUNCEMENTS FEED (Campus-Wide Broadcast)
     ========================================== -->
<?php if (!empty($announcements)): ?>
    <div class="luxe-card p-6 border border-indigo-500/30 bg-gradient-to-r from-[#0c1024] via-[#101736] to-[#0c1024] space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-indigo-500/20">
            <div>
                <h2 class="text-xs sm:text-sm font-black text-indigo-300 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-bullhorn text-amber-400 animate-bounce"></i>
                    <span>Campus-Wide Announcements & Society Broadcasts</span>
                </h2>
                <p class="text-[11px] text-slate-400 mt-0.5">Latest notices across all student clubs. Click any society badge to view its notices.</p>
            </div>
            <span class="text-[10px] text-cyan-400 font-mono px-2.5 py-1 rounded-full bg-cyan-950/60 border border-cyan-500/30 w-fit">
                <i class="fa-solid fa-satellite-dish mr-1 text-cyan-300"></i> Live Broadcast
            </span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <?php foreach ($announcements as $ann): ?>
                <div class="bg-black/50 border border-white/10 hover:border-indigo-500/40 p-4 rounded-2xl space-y-2 transition-all duration-200">
                    <div class="flex items-center justify-between gap-2">
                        <button type="button" onclick="openClubNoticesModal(<?= (int)$ann['club_id'] ?>)" class="px-2 py-0.5 bg-indigo-500/20 hover:bg-indigo-500/30 text-indigo-300 hover:text-cyan-300 rounded-md text-[10px] font-black uppercase tracking-wider border border-indigo-500/30 transition-colors flex items-center gap-1" title="View all notices for this club">
                            <span><?= htmlspecialchars($ann['club_name']) ?></span>
                            <i class="fa-solid fa-arrow-up-right-from-square text-[8px] opacity-70"></i>
                        </button>
                        <span class="text-[10px] text-slate-500 font-mono">
                            <?= date('d M', strtotime($ann['created_at'])) ?>
                        </span>
                    </div>
                    <h3 class="text-xs font-black text-white leading-snug">
                        <?= htmlspecialchars($ann['title']) ?>
                    </h3>
                    <p class="text-[11px] text-slate-400 line-clamp-2 leading-relaxed">
                        <?= htmlspecialchars($ann['content']) ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<!-- ==========================================
     CLUBS & SOCIETIES GRID
     ========================================== -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
    <?php foreach ($clubs as $club): 
        $memStatus    = $club['user_membership_status'];
        $isFollowing  = !empty($club['is_following']);
        $clubEvents   = $eventsByClub[$club['id']] ?? [];
        $clubId       = (int)$club['id'];
        $clubNotices  = $clubNoticesMap[$clubId] ?? [];
        $noticesCount = count($clubNotices);

        // Dynamic category styling matching theme
        $cat = strtolower(trim($club['category'] ?? ''));
        if (strpos($cat, 'social') !== false || strpos($cat, 'lead') !== false) {
            $catBadgeClass = 'bg-cyan-500/15 text-cyan-300 border-cyan-500/30';
        } elseif (strpos($cat, 'cultural') !== false || strpos($cat, 'arts') !== false) {
            $catBadgeClass = 'bg-pink-500/15 text-pink-300 border-pink-500/30';
        } elseif (strpos($cat, 'tech') !== false || strpos($cat, 'code') !== false) {
            $catBadgeClass = 'bg-purple-500/15 text-purple-300 border-purple-500/30';
        } else {
            $catBadgeClass = 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30';
        }
    ?>
        <div class="glass-card p-6 sm:p-7 flex flex-col justify-between group hover:border-cyan-500/40 transition-all duration-300">
            
            <div class="space-y-4">
                
                <!-- Category Badge & Follow Button Row -->
                <div class="flex items-center justify-between gap-2">
                    <span class="px-2.5 py-1 rounded-xl text-[10px] font-black uppercase tracking-wider border <?= $catBadgeClass ?>">
                        <?= htmlspecialchars($club['category']) ?>
                    </span>

                    <!-- ⭐ FOLLOW CLUB ACTION BUTTON -->
                    <form method="POST" action="" class="inline">
                        <input type="hidden" name="club_id" value="<?= $club['id'] ?>">
                        <button type="submit" name="action_toggle_follow" 
                                class="px-3 py-1 rounded-xl text-xs font-bold transition-all flex items-center gap-1.5 <?= $isFollowing ? 'bg-amber-500/20 text-amber-300 border border-amber-500/40 shadow-sm' : 'bg-white/5 text-slate-400 hover:bg-white/10 hover:text-white' ?>">
                            <i class="fa-solid fa-star <?= $isFollowing ? 'text-amber-400' : 'text-slate-500' ?>"></i>
                            <span><?= $isFollowing ? 'Following' : 'Follow' ?></span>
                        </button>
                    </form>
                </div>

                <!-- Club Title & Stats -->
                <div>
                    <h2 class="text-xl font-black text-white leading-snug group-hover:text-cyan-300 transition-colors">
                        <?= htmlspecialchars($club['club_name']) ?>
                    </h2>

                    <div class="flex items-center gap-2.5 text-xs text-slate-400 mt-1 flex-wrap">
                        <span><i class="fa-solid fa-users text-cyan-400 mr-1"></i> <?= $club['followers_count'] ?> Followers</span>
                        <span>&bull;</span>
                        <span><i class="fa-solid fa-calendar-check text-indigo-400 mr-1"></i> <?= $club['total_events_hosted'] ?> Hosted Events</span>
                    </div>
                </div>

                <p class="text-xs text-slate-300 line-clamp-3 leading-relaxed">
                    <?= htmlspecialchars($club['description']) ?>
                </p>

                <!-- Faculty In-charge -->
                <div class="pt-3 border-t border-white/[0.06] text-xs text-slate-400 space-y-1.5 bg-white/[0.02] p-3 rounded-2xl border border-white/[0.05]">
                    <p><strong class="text-slate-200">Advisor:</strong> <?= htmlspecialchars($club['faculty_advisor']) ?></p>
                    <p class="truncate"><strong class="text-slate-200">Contact:</strong> <?= htmlspecialchars($club['contact_email']) ?></p>
                </div>

                <!-- 📢 Action: View Club Notices -->
                <div class="pt-1">
                    <button type="button" 
                            onclick="openClubNoticesModal(<?= $clubId ?>)" 
                            class="w-full py-2.5 px-3.5 rounded-xl text-xs font-bold flex items-center justify-between bg-indigo-500/10 hover:bg-indigo-500/20 border border-indigo-500/25 hover:border-cyan-500/40 text-indigo-300 hover:text-cyan-200 transition-all duration-200 group/notices shadow-sm">
                        <span class="flex items-center gap-2">
                            <i class="fa-solid fa-bullhorn text-amber-400 group-hover/notices:scale-110 transition-transform"></i>
                            <span>View Notices</span>
                        </span>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black <?= $noticesCount > 0 ? 'bg-amber-500/20 text-amber-300 border border-amber-500/30' : 'bg-white/5 text-slate-400 border border-white/10' ?>">
                            <?= $noticesCount ?> <?= $noticesCount === 1 ? 'Notice' : 'Notices' ?>
                        </span>
                    </button>
                </div>

                <!-- Linked Upcoming Events for this club -->
                <?php if (!empty($clubEvents)): ?>
                    <div class="space-y-1.5 pt-1">
                        <span class="text-[10px] font-black text-slate-400 uppercase tracking-wider block">Upcoming by this Club:</span>
                        <?php foreach (array_slice($clubEvents, 0, 2) as $ce): ?>
                            <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= $ce['id'] ?>" class="flex items-center justify-between p-2.5 rounded-xl bg-slate-900/80 hover:bg-slate-800 text-xs text-white border border-white/10 group/ev transition-all">
                                <span class="truncate font-semibold text-slate-200 group-hover/ev:text-cyan-300"><?= htmlspecialchars($ce['title']) ?></span>
                                <span class="text-[10px] text-cyan-400 font-mono shrink-0 ml-2"><?= date('d M', strtotime($ce['event_date'])) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

            </div>

            <!-- Recruitment Application & Status Journey Flow -->
            <div class="mt-5 pt-4 border-t border-white/[0.06]">
                <?php if ($memStatus === 'approved'): ?>
                    <div class="p-3 bg-emerald-950/80 border border-emerald-500/40 rounded-2xl space-y-1 text-center">
                        <span class="inline-flex items-center gap-1.5 text-xs font-black text-emerald-300 uppercase tracking-wider">
                            <i class="fa-solid fa-circle-check text-emerald-400"></i> Active Official Member
                        </span>
                        <p class="text-[10px] text-emerald-400/80">Role: <?= htmlspecialchars($club['user_applied_role'] ?? 'Core Member') ?></p>
                    </div>
                <?php elseif ($memStatus === 'pending' || $memStatus === 'interview_scheduled'): ?>
                    <div class="p-3.5 bg-amber-950/40 border border-amber-500/30 rounded-2xl space-y-2">
                        <div class="flex items-center justify-between text-xs font-bold text-amber-300">
                            <span class="flex items-center gap-1.5"><i class="fa-solid fa-hourglass-half"></i> Audition / Application</span>
                            <span class="uppercase text-[10px]"><?= str_replace('_', ' ', $memStatus) ?></span>
                        </div>
                        <!-- Step Progress Indicator -->
                        <div class="flex items-center gap-1 pt-1">
                            <div class="flex-1 h-1.5 bg-emerald-400 rounded-full" title="Submitted"></div>
                            <div class="flex-1 h-1.5 <?= $memStatus === 'interview_scheduled' ? 'bg-emerald-400' : 'bg-amber-400 animate-pulse' ?> rounded-full" title="Review"></div>
                            <div class="flex-1 h-1.5 bg-slate-700 rounded-full" title="Decision"></div>
                        </div>
                        <p class="text-[10px] text-slate-400">Your profile is being reviewed by the club council.</p>
                    </div>
                <?php elseif ($club['is_recruiting']): ?>
                    <details class="group/details">
                        <summary class="list-none cursor-pointer w-full py-3 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider text-center flex items-center justify-center gap-2 shadow-lg shadow-cyan-500/20">
                            <i class="fa-solid fa-user-plus"></i>
                            <span>Join Club / Audition</span>
                            <i class="fa-solid fa-chevron-down text-[10px] group-open/details:rotate-180 transition-transform"></i>
                        </summary>
                        <form method="POST" action="" class="mt-3 p-4 bg-slate-900/90 rounded-2xl border border-white/10 space-y-3">
                            <input type="hidden" name="club_id" value="<?= $club['id'] ?>">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-400 mb-1">Preferred Team / Role</label>
                                <select name="applied_role" class="w-full px-3 py-2 bg-black/60 border border-white/10 rounded-xl text-xs font-bold text-white">
                                    <option value="Technical & Coding Team">Technical & Coding Team</option>
                                    <option value="Event Coordinator">Event Management & Logistics</option>
                                    <option value="Design & Media">Design, UI/UX & Media</option>
                                    <option value="Sponsorship & PR">Sponsorship & Public Relations</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-400 mb-1">Statement of Purpose / Skills</label>
                                <textarea name="statement_of_purpose" rows="2" required placeholder="Why do you want to join and what skills will you contribute?" class="w-full px-3 py-2 bg-black/60 border border-white/10 rounded-xl text-xs text-white"></textarea>
                            </div>
                            <button type="submit" name="action_join_club" class="w-full py-2.5 btn-indigo-gradient rounded-xl text-xs font-black uppercase tracking-wider">
                                Submit Formal Application
                            </button>
                        </form>
                    </details>
                <?php else: ?>
                    <span class="w-full py-2.5 bg-white/[0.03] text-slate-500 rounded-xl text-xs font-semibold text-center block border border-white/[0.05]">
                        Recruitment Closed for Current Semester
                    </span>
                <?php endif; ?>
            </div>

        </div>
    <?php endforeach; ?>
</div>

<!-- ==========================================
     CLUB NOTICES MODAL (Club-Specific)
     ========================================== -->
<div id="clubNoticesModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-md hidden transition-opacity duration-300">
    <div class="relative w-full max-w-2xl bg-[#0e1026] border border-indigo-500/30 rounded-3xl shadow-2xl overflow-hidden flex flex-col max-h-[85vh] animate-in fade-in zoom-in-95">
        
        <!-- Modal Header -->
        <div class="p-6 border-b border-indigo-500/20 bg-gradient-to-r from-[#131536] via-[#161a42] to-[#131536] flex items-start justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 mb-1.5">
                    <span id="modalClubCategory" class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-indigo-500/20 text-indigo-300 border border-indigo-500/30">
                        Club
                    </span>
                    <span class="text-[11px] text-amber-400 font-bold flex items-center gap-1">
                        <i class="fa-solid fa-bullhorn"></i> Official Announcements
                    </span>
                </div>
                <h3 id="modalClubName" class="text-xl font-black text-white flex items-center gap-2">
                    <!-- Dynamic Club Name -->
                </h3>
            </div>
            <button type="button" onclick="closeClubNoticesModal()" class="w-8 h-8 rounded-full bg-white/5 hover:bg-white/10 text-slate-400 hover:text-white flex items-center justify-center border border-white/10 transition-colors">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <!-- Modal Notices List (Scrollable) -->
        <div id="modalNoticesList" class="p-6 overflow-y-auto space-y-4">
            <!-- Injected via JavaScript based on club_id -->
        </div>

        <!-- Modal Footer -->
        <div class="p-4 border-t border-indigo-500/20 bg-black/40 flex items-center justify-between text-xs text-slate-400">
            <span id="modalNoticesCount" class="font-mono text-[11px] text-slate-400"></span>
            <button type="button" onclick="closeClubNoticesModal()" class="px-4 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white font-bold transition-colors">
                Close
            </button>
        </div>

    </div>
</div>

<script>
// Cloned club info & notices dictionary for safe client rendering
const clubDirectory = <?= json_encode(array_map(function($c) use ($clubNoticesMap) {
    return [
        'id'       => (int)$c['id'],
        'name'     => $c['club_name'],
        'category' => $c['category'],
        'notices'  => $clubNoticesMap[(int)$c['id']] ?? []
    ];
}, $clubs), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function openClubNoticesModal(clubId) {
    const club = clubDirectory.find(c => c.id === parseInt(clubId));
    if (!club) return;

    document.getElementById('modalClubName').textContent = club.name;
    document.getElementById('modalClubCategory').textContent = club.category;

    const listContainer = document.getElementById('modalNoticesList');
    listContainer.innerHTML = '';

    const countElem = document.getElementById('modalNoticesCount');

    if (!club.notices || club.notices.length === 0) {
        countElem.textContent = '0 notices published';
        listContainer.innerHTML = `
            <div class="py-12 text-center space-y-3">
                <div class="w-14 h-14 rounded-2xl bg-indigo-500/10 border border-indigo-500/20 flex items-center justify-center mx-auto text-indigo-400 text-2xl">
                    <i class="fa-solid fa-bell-slash"></i>
                </div>
                <div class="text-sm font-bold text-slate-200">No notices posted yet</div>
                <p class="text-xs text-slate-400 max-w-sm mx-auto leading-relaxed">
                    ${escapeHtml(club.name)} has not published any official notices or callouts recently. Check back soon for announcements and recruitment updates!
                </p>
            </div>
        `;
    } else {
        countElem.textContent = `${club.notices.length} official notice${club.notices.length === 1 ? '' : 's'}`;
        club.notices.forEach(notice => {
            const card = document.createElement('div');
            card.className = 'p-5 rounded-2xl bg-black/50 border border-indigo-500/20 hover:border-indigo-500/40 transition-all space-y-2.5';
            card.innerHTML = `
                <div class="flex items-center justify-between gap-3">
                    <span class="px-2.5 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider bg-amber-500/15 text-amber-300 border border-amber-500/25">
                        <i class="fa-solid fa-bullhorn mr-1"></i> Official Notice
                    </span>
                    <span class="text-[11px] font-mono text-slate-400">
                        <i class="fa-regular fa-clock mr-1"></i> ${escapeHtml(notice.formatted_date)}
                    </span>
                </div>
                <h4 class="text-sm font-black text-white leading-snug">
                    ${escapeHtml(notice.title)}
                </h4>
                <div class="text-xs text-slate-300 leading-relaxed whitespace-pre-line bg-white/[0.02] p-3.5 rounded-xl border border-white/[0.04]">
                    ${escapeHtml(notice.content)}
                </div>
            `;
            listContainer.appendChild(card);
        });
    }

    const modal = document.getElementById('clubNoticesModal');
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeClubNoticesModal() {
    const modal = document.getElementById('clubNoticesModal');
    modal.classList.add('hidden');
    document.body.style.overflow = '';
}

// Close when clicking modal backdrop
document.getElementById('clubNoticesModal')?.addEventListener('click', function(e) {
    if (e.target === this) {
        closeClubNoticesModal();
    }
});

// Close on Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeClubNoticesModal();
    }
});

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Auto open if URL has query parameter ?notices=X or ?view_club_id=X
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const viewClubId = parseInt(urlParams.get('notices') || urlParams.get('club_notices') || urlParams.get('view_club_id'));
    if (viewClubId) {
        openClubNoticesModal(viewClubId);
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

