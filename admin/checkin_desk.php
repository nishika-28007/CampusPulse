<?php
require_once __DIR__ . '/../config/db.php';
checkAdminAuth();

$message = '';
$msgType = '';
$matchedStudent = null;

// Handle Gate Verification / Check-in Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_verify'])) {
    $pinOrRoll = sanitize($_POST['query'] ?? '');
    $eventId   = (int)($_POST['event_id'] ?? 0);

    if (empty($pinOrRoll)) {
        $message = 'Please enter a 4-Digit Pass PIN or Student Roll Number.';
        $msgType = 'error';
    } else {
        $sql = "
            SELECT er.*, u.full_name, u.roll_number, u.department, u.semester, e.title AS event_title, e.event_date
            FROM event_registrations er
            JOIN users u ON er.user_id = u.id
            JOIN events e ON er.event_id = e.id
            WHERE (er.pass_pin = ? OR u.roll_number = ?)
        ";
        $params = [$pinOrRoll, $pinOrRoll];
        if ($eventId > 0) {
            $sql .= " AND er.event_id = ?";
            $params[] = $eventId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $matchedStudent = $stmt->fetch();

        if (!$matchedStudent) {
            $message = 'No valid registration pass found for the provided PIN / Roll Number.';
            $msgType = 'error';
        } else {
            // Update Check-in status
            $upd = $pdo->prepare("UPDATE event_registrations SET status = 'checked_in', checkin_time = NOW() WHERE id = ?");
            $upd->execute([$matchedStudent['id']]);
            $matchedStudent['status'] = 'checked_in';

            $message = 'Check-in Verified Successfully! ' . htmlspecialchars($matchedStudent['full_name']) . ' (' . htmlspecialchars($matchedStudent['roll_number']) . ') marked as Attended.';
            $msgType = 'success';
        }
    }
}

// Fetch Active Events for filter
$events = $pdo->query("SELECT id, title, event_date FROM events ORDER BY event_date DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gate Check-in Desk | Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
</head>
<body class="bg-slate-100 text-slate-800 antialiased min-h-screen">

    <!-- Top Admin Header -->
    <header class="bg-slate-900 text-white sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16 items-center">
                <a href="dashboard.php" class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-indigo-600 rounded-xl flex items-center justify-center text-white text-lg font-bold">
                        <i class="fa-solid fa-barcode"></i>
                    </div>
                    <div>
                        <span class="text-base font-bold leading-none block">Event Gate Check-in Desk</span>
                        <span class="text-[10px] font-semibold text-indigo-400 tracking-wider uppercase">Live Attendance Verification</span>
                    </div>
                </a>
                <a href="dashboard.php" class="text-xs font-bold text-slate-300 hover:text-white">&larr; Back to Dashboard</a>
            </div>
        </div>
    </header>

    <main class="max-w-3xl mx-auto px-4 py-8 space-y-6">

        <?php if (!empty($message)): ?>
            <div class="p-4 rounded-2xl text-sm font-bold flex items-center gap-3 <?= $msgType === 'success' ? 'bg-emerald-100 text-emerald-900 border border-emerald-300' : 'bg-rose-100 text-rose-900 border border-rose-300' ?>">
                <i class="fa-solid <?= $msgType === 'success' ? 'fa-circle-check text-emerald-600' : 'fa-circle-xmark text-rose-600' ?> text-lg"></i>
                <span><?= $message ?></span>
            </div>
        <?php endif; ?>

        <!-- Search / PIN Desk Box -->
        <div class="bg-white rounded-3xl p-8 border border-slate-200 shadow-md">
            <h2 class="text-lg font-extrabold text-slate-900 mb-1">Verify Student Entry Pass</h2>
            <p class="text-xs text-slate-500 mb-6">Ask the student for their 4-digit PIN from their pass card or enter their College Roll Number.</p>

            <form method="POST" action="" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1 uppercase tracking-wider">Select Event</label>
                    <select name="event_id" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800">
                        <option value="0">-- Any Active Event --</option>
                        <?php foreach ($events as $evt): ?>
                            <option value="<?= $evt['id'] ?>"><?= htmlspecialchars($evt['title']) ?> (<?= date('d M', strtotime($evt['event_date'])) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1 uppercase tracking-wider">Enter 4-Digit Pass PIN or Roll Number</label>
                    <div class="relative">
                        <input type="text" name="query" autofocus required placeholder="e.g. 4821 or 23BCA101" 
                               class="w-full px-4 py-3.5 bg-slate-50 border-2 border-indigo-500 rounded-xl text-lg font-mono font-bold tracking-wider text-slate-900 focus:outline-none focus:bg-white">
                    </div>
                </div>

                <button type="submit" name="action_verify" class="w-full py-4 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-sm font-extrabold shadow-lg shadow-emerald-200 transition-all flex items-center justify-center gap-2">
                    <i class="fa-solid fa-circle-check"></i>
                    <span>Verify & Mark Checked-In</span>
                </button>
            </form>
        </div>

        <?php if ($matchedStudent): ?>
            <div class="bg-white rounded-3xl p-6 border border-emerald-200 shadow-sm space-y-3">
                <span class="px-3 py-1 bg-emerald-100 text-emerald-800 rounded-full text-xs font-extrabold uppercase">Verified Attendee</span>
                <h3 class="text-xl font-bold text-slate-900"><?= htmlspecialchars($matchedStudent['full_name']) ?></h3>
                <div class="grid grid-cols-2 gap-2 text-xs text-slate-600">
                    <p><strong>Roll No:</strong> <?= htmlspecialchars($matchedStudent['roll_number']) ?></p>
                    <p><strong>Department:</strong> <?= htmlspecialchars($matchedStudent['department']) ?> (<?= htmlspecialchars($matchedStudent['semester']) ?>)</p>
                    <p><strong>Activity:</strong> <?= htmlspecialchars($matchedStudent['event_title']) ?></p>
                    <p><strong>Status:</strong> <span class="text-emerald-600 font-bold">Checked-In (<?= date('h:i A') ?>)</span></p>
                </div>
            </div>
        <?php endif; ?>

    </main>

</body>
</html>
