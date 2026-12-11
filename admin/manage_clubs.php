<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/notification_helper.php';
checkAdminAuth();

// Handle Add Club
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_add_club'])) {
    $name     = sanitize($_POST['club_name'] ?? '');
    $cat      = sanitize($_POST['category'] ?? 'Technical');
    $desc     = sanitize($_POST['description'] ?? '');
    $advisor  = sanitize($_POST['faculty_advisor'] ?? '');
    $email    = sanitize($_POST['contact_email'] ?? '');

    $ins = $pdo->prepare("INSERT INTO clubs (club_name, category, description, faculty_advisor, contact_email, is_recruiting) VALUES (?, ?, ?, ?, ?, 1)");
    $ins->execute([$name, $cat, $desc, $advisor, $email]);
    $newClubId = (int)$pdo->lastInsertId();

    notifyAllStudents(
        $pdo,
        'club_created',
        "New Club Chapter: {$name}",
        "'{$name}' ({$cat}) has joined CampusPulse Clubs & Chapters. Explore activities and apply or follow for live notices!",
        BASE_URL . '/student/clubs.php',
        $newClubId
    );

    setFlash('success', 'New club registered.');
    redirect(BASE_URL . '/admin/manage_clubs.php');
}

// Handle Approve Membership Request
if (isset($_GET['approve_member_id'])) {
    $memId = (int)$_GET['approve_member_id'];
    $upd = $pdo->prepare("UPDATE club_memberships SET status = 'approved' WHERE id = ?");
    $upd->execute([$memId]);

    $memStmt = $pdo->prepare("SELECT cm.user_id, cm.club_id, c.club_name FROM club_memberships cm JOIN clubs c ON cm.club_id = c.id WHERE cm.id = ? LIMIT 1");
    $memStmt->execute([$memId]);
    $memRow = $memStmt->fetch(PDO::FETCH_ASSOC);
    if ($memRow) {
        notifySingleStudent(
            $pdo,
            (int)$memRow['user_id'],
            'club_membership',
            "Club Membership Approved: {$memRow['club_name']}",
            "Welcome to {$memRow['club_name']}! Your club membership application has been approved.",
            BASE_URL . '/student/clubs.php',
            (int)$memRow['club_id']
        );
    }

    setFlash('success', 'Club member approved.');
    redirect(BASE_URL . '/admin/manage_clubs.php');
}

// Fetch Clubs
$clubs = $pdo->query("SELECT * FROM clubs ORDER BY club_name ASC")->fetchAll();

// Fetch Pending Membership Requests
$requests = $pdo->query("
    SELECT cm.*, u.full_name, u.roll_number, u.department, c.club_name
    FROM club_memberships cm
    JOIN users u ON cm.user_id = u.id
    JOIN clubs c ON cm.club_id = c.id
    WHERE cm.status = 'pending'
    ORDER BY cm.applied_at DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Clubs | Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
</head>
<body class="bg-slate-100 text-slate-800 antialiased min-h-screen">

    <header class="bg-slate-900 text-white sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex justify-between h-16 items-center">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-indigo-600 rounded-xl flex items-center justify-center text-white text-lg font-bold">
                    <i class="fa-solid fa-people-roof"></i>
                </div>
                <span class="text-base font-bold">Clubs & Chapters Control</span>
            </div>
            <a href="dashboard.php" class="text-xs font-bold text-slate-300 hover:text-white">&larr; Back to Dashboard</a>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- Pending Recruitment Requests -->
        <div class="bg-white rounded-3xl p-6 border border-slate-200 shadow-sm space-y-4">
            <h2 class="text-sm font-extrabold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                <i class="fa-solid fa-user-check text-indigo-600"></i>
                <span>Pending Club Membership Applications (<?= count($requests) ?>)</span>
            </h2>

            <?php if (empty($requests)): ?>
                <p class="text-xs text-slate-400">No pending student membership applications.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 text-slate-400 font-bold uppercase tracking-wider border-b">
                            <tr>
                                <th class="p-2.5">Student</th>
                                <th class="p-2.5">Club Applied</th>
                                <th class="p-2.5">Preferred Role</th>
                                <th class="p-2.5">SOP</th>
                                <th class="p-2.5">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                            <?php foreach ($requests as $req): ?>
                                <tr>
                                    <td class="p-2.5 font-bold text-slate-900"><?= htmlspecialchars($req['full_name']) ?> (<?= htmlspecialchars($req['roll_number']) ?>)</td>
                                    <td class="p-2.5 text-indigo-600 font-bold"><?= htmlspecialchars($req['club_name']) ?></td>
                                    <td class="p-2.5"><?= htmlspecialchars($req['applied_role']) ?></td>
                                    <td class="p-2.5 text-slate-500 max-w-xs truncate"><?= htmlspecialchars($req['statement_of_purpose']) ?></td>
                                    <td class="p-2.5">
                                        <a href="manage_clubs.php?approve_member_id=<?= $req['id'] ?>" class="px-3 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-[11px] font-bold">
                                            Approve Member
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Clubs Grid & Add -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            
            <div class="lg:col-span-4 bg-white rounded-3xl p-6 border border-slate-200 shadow-sm space-y-4 text-xs">
                <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider">Register New Club</h2>
                <form method="POST" action="" class="space-y-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Club Name</label>
                        <input type="text" name="club_name" required placeholder="e.g. Robotics & AI Club" class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Category</label>
                        <select name="category" class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                            <option value="Technical">Technical</option>
                            <option value="Cultural">Cultural</option>
                            <option value="Sports">Sports</option>
                            <option value="Social & Leadership">Social & Leadership</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Faculty Advisor</label>
                        <input type="text" name="faculty_advisor" required placeholder="Dr. S. K. Mehta" class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Contact Email</label>
                        <input type="email" name="contact_email" required placeholder="club@campus.edu" class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Description</label>
                        <textarea name="description" rows="2" required placeholder="Club goals & activities..." class="w-full px-3 py-2 bg-slate-50 border rounded-xl"></textarea>
                    </div>
                    <button type="submit" name="action_add_club" class="w-full py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold shadow-md">
                        Save Club Profile
                    </button>
                </form>
            </div>

            <div class="lg:col-span-8 bg-white rounded-3xl p-6 border border-slate-200 shadow-sm overflow-x-auto">
                <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider mb-4">Active Clubs (<?= count($clubs) ?>)</h2>
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-400 font-bold uppercase tracking-wider border-b">
                        <tr>
                            <th class="p-2.5">Club Name</th>
                            <th class="p-2.5">Category</th>
                            <th class="p-2.5">Faculty Advisor</th>
                            <th class="p-2.5">Contact</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        <?php foreach ($clubs as $c): ?>
                            <tr>
                                <td class="p-2.5 font-bold text-slate-900"><?= htmlspecialchars($c['club_name']) ?></td>
                                <td class="p-2.5"><span class="px-2 py-0.5 bg-indigo-50 text-indigo-700 rounded-md font-bold"><?= htmlspecialchars($c['category']) ?></span></td>
                                <td class="p-2.5"><?= htmlspecialchars($c['faculty_advisor']) ?></td>
                                <td class="p-2.5 text-slate-500"><?= htmlspecialchars($c['contact_email']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        </div>

    </main>

</body>
</html>
