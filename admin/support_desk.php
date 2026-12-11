<?php
require_once __DIR__ . '/../config/db.php';
checkAdminAuth();

// Handle Reply to Ticket
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_reply_ticket'])) {
    $ticketId = (int)$_POST['ticket_id'];
    $reply    = sanitize($_POST['admin_reply'] ?? '');
    $status   = sanitize($_POST['status'] ?? 'resolved');

    $upd = $pdo->prepare("UPDATE support_tickets SET admin_reply = ?, status = ? WHERE id = ?");
    $upd->execute([$reply, $status, $ticketId]);

    setFlash('success', 'Reply submitted and ticket updated.');
    redirect(BASE_URL . '/admin/support_desk.php');
}

// Fetch All Tickets
$stmt = $pdo->query("
    SELECT st.*, u.full_name, u.roll_number, u.email, e.title AS event_title
    FROM support_tickets st
    JOIN users u ON st.user_id = u.id
    LEFT JOIN events e ON st.event_id = e.id
    ORDER BY FIELD(st.status, 'open', 'in_progress', 'resolved'), st.created_at DESC
");
$tickets = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Support Desk | Admin</title>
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
                    <i class="fa-solid fa-headset"></i>
                </div>
                <span class="text-base font-bold">Event Support & Ticket Resolution Desk</span>
            </div>
            <a href="dashboard.php" class="text-xs font-bold text-slate-300 hover:text-white">&larr; Back to Dashboard</a>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <h1 class="text-xl font-extrabold text-slate-900">Student Issue Tickets (<?= count($tickets) ?>)</h1>

        <div class="space-y-4">
            <?php foreach ($tickets as $t): 
                $isOpen = ($t['status'] === 'open');
            ?>
                <div class="bg-white rounded-3xl p-6 border <?= $isOpen ? 'border-amber-300 ring-2 ring-amber-100' : 'border-slate-200' ?> shadow-sm space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase <?= $t['status'] === 'resolved' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' ?>">
                                <?= ucfirst($t['status']) ?>
                            </span>
                            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider"><?= str_replace('_', ' ', $t['category']) ?></span>
                        </div>
                        <span class="text-xs text-slate-400"><?= date('d M, Y h:i A', strtotime($t['created_at'])) ?></span>
                    </div>

                    <div>
                        <h2 class="text-base font-bold text-slate-900"><?= htmlspecialchars($t['subject']) ?></h2>
                        <p class="text-xs text-slate-600 mt-1"><?= htmlspecialchars($t['message']) ?></p>
                        <p class="text-[11px] text-slate-400 mt-2 font-medium">
                            Submitted by: <strong><?= htmlspecialchars($t['full_name']) ?></strong> (<?= htmlspecialchars($t['roll_number']) ?>) &bull; <?= htmlspecialchars($t['email']) ?>
                            <?php if (!empty($t['event_title'])): ?>
                                &bull; Event: <span class="text-indigo-600 font-bold"><?= htmlspecialchars($t['event_title']) ?></span>
                            <?php endif; ?>
                        </p>
                    </div>

                    <!-- Existing Reply or Reply Box -->
                    <div class="pt-3 border-t border-slate-100">
                        <form method="POST" action="" class="space-y-2">
                            <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                            <div class="flex flex-col sm:flex-row gap-2">
                                <input type="text" name="admin_reply" required placeholder="Type admin resolution or response..." value="<?= htmlspecialchars($t['admin_reply'] ?? '') ?>"
                                       class="flex-1 px-3 py-2 bg-slate-50 border rounded-xl text-xs text-slate-800">
                                <select name="status" class="px-3 py-2 bg-slate-50 border rounded-xl text-xs font-bold">
                                    <option value="resolved" <?= $t['status'] === 'resolved' ? 'selected' : '' ?>>Mark Resolved</option>
                                    <option value="in_progress" <?= $t['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                    <option value="open" <?= $t['status'] === 'open' ? 'selected' : '' ?>>Keep Open</option>
                                </select>
                                <button type="submit" name="action_reply_ticket" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold">
                                    Submit Reply
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

    </main>

</body>
</html>
