<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/notification_helper.php';
checkAdminAuth();

// Handle Approve / Reject Application
if (isset($_GET['action']) && isset($_GET['id'])) {
    $appId  = (int)$_GET['id'];
    $status = sanitize($_GET['action']);

    if (in_array($status, ['approved', 'rejected', 'duty_completed'])) {
        $upd = $pdo->prepare("UPDATE volunteer_applications SET status = ?, od_issued = ? WHERE id = ?");
        $odIssued = ($status === 'approved' || $status === 'duty_completed') ? 1 : 0;
        $upd->execute([$status, $odIssued, $appId]);

        $appStmt = $pdo->prepare("SELECT va.user_id, vo.role_title FROM volunteer_applications va JOIN volunteer_openings vo ON va.opening_id = vo.id WHERE va.id = ? LIMIT 1");
        $appStmt->execute([$appId]);
        if ($appRow = $appStmt->fetch(PDO::FETCH_ASSOC)) {
            $stLabel = ucfirst(str_replace('_', ' ', $status));
            notifySingleStudent(
                $pdo,
                (int)$appRow['user_id'],
                'volunteer_update',
                "Volunteer Status: {$stLabel}",
                "Your volunteer application for '{$appRow['role_title']}' is now {$stLabel}.",
                BASE_URL . '/student/volunteer_od.php',
                $appId
            );
        }

        setFlash('success', 'Volunteer status updated to ' . ucfirst($status));
    }
    redirect(BASE_URL . '/admin/volunteer_desk.php');
}

// Fetch All Volunteer Applications
$stmt = $pdo->query("
    SELECT va.*, u.full_name, u.roll_number, u.department, u.semester, u.phone,
           vo.role_title, vo.reporting_time,
           e.title AS event_title, e.event_date
    FROM volunteer_applications va
    JOIN users u ON va.user_id = u.id
    JOIN volunteer_openings vo ON va.opening_id = vo.id
    JOIN events e ON va.event_id = e.id
    ORDER BY va.applied_at DESC
");
$applications = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Volunteer & OD Clearance Desk | Admin</title>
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
                    <i class="fa-solid fa-handshake-angle"></i>
                </div>
                <span class="text-base font-bold">Volunteer & OD Leave Clearance Desk</span>
            </div>
            <a href="dashboard.php" class="text-xs font-bold text-slate-300 hover:text-white">&larr; Back to Dashboard</a>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-xl font-extrabold text-slate-900">Volunteer Duty Applications (<?= count($applications) ?>)</h1>
                <p class="text-xs text-slate-500">Approve duty assignments and issue official OD (On-Duty) attendance clearance</p>
            </div>
            <button onclick="window.print()" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl text-xs font-bold shadow-sm flex items-center gap-2">
                <i class="fa-solid fa-print"></i> Export OD Master List
            </button>
        </div>

        <div class="bg-white rounded-3xl p-6 border border-slate-200 shadow-sm overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-400 font-bold uppercase tracking-wider border-b">
                    <tr>
                        <th class="p-3">Student Name</th>
                        <th class="p-3">Roll & Dept</th>
                        <th class="p-3">Assigned Event & Role</th>
                        <th class="p-3">Duty Date</th>
                        <th class="p-3">OD Reference</th>
                        <th class="p-3">Status</th>
                        <th class="p-3">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                    <?php foreach ($applications as $app): ?>
                        <tr>
                            <td class="p-3 font-bold text-slate-900"><?= htmlspecialchars($app['full_name']) ?></td>
                            <td class="p-3"><?= htmlspecialchars($app['roll_number']) ?> (<?= htmlspecialchars($app['department']) ?>)</td>
                            <td class="p-3">
                                <span class="font-bold text-indigo-600 block"><?= htmlspecialchars($app['role_title']) ?></span>
                                <span class="text-[10px] text-slate-500"><?= htmlspecialchars($app['event_title']) ?></span>
                            </td>
                            <td class="p-3"><?= date('d M, Y', strtotime($app['event_date'])) ?></td>
                            <td class="p-3 font-mono font-bold text-slate-500"><?= htmlspecialchars($app['od_reference_code'] ?? 'N/A') ?></td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold <?= $app['status'] === 'approved' || $app['status'] === 'duty_completed' ? 'bg-emerald-100 text-emerald-800' : ($app['status'] === 'rejected' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') ?>">
                                    <?= ucfirst(str_replace('_', ' ', $app['status'])) ?>
                                </span>
                            </td>
                            <td class="p-3 flex items-center gap-2">
                                <?php if ($app['status'] === 'pending'): ?>
                                    <a href="volunteer_desk.php?action=approved&id=<?= $app['id'] ?>" class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-[11px] font-bold">
                                        Approve & Issue OD
                                    </a>
                                    <a href="volunteer_desk.php?action=rejected&id=<?= $app['id'] ?>" class="px-2.5 py-1 bg-rose-100 hover:bg-rose-200 text-rose-800 rounded-lg text-[11px] font-bold">
                                        Reject
                                    </a>
                                <?php elseif ($app['status'] === 'approved'): ?>
                                    <a href="volunteer_desk.php?action=duty_completed&id=<?= $app['id'] ?>" class="px-2.5 py-1 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 rounded-lg text-[11px] font-bold">
                                        Mark Completed
                                    </a>
                                <?php else: ?>
                                    <span class="text-[10px] text-slate-400">Processed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    </main>

</body>
</html>
