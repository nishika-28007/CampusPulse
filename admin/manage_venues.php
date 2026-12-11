<?php
require_once __DIR__ . '/../config/db.php';
checkAdminAuth();

// Handle Add Venue
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_add_venue'])) {
    $name     = sanitize($_POST['venue_name'] ?? '');
    $block    = sanitize($_POST['building_block'] ?? '');
    $floor    = sanitize($_POST['floor_level'] ?? '');
    $landmark = sanitize($_POST['landmark'] ?? '');
    $capacity = (int)($_POST['seating_capacity'] ?? 100);
    $fac      = sanitize($_POST['facilities'] ?? '');

    $ins = $pdo->prepare("INSERT INTO venues (venue_name, building_block, floor_level, landmark, seating_capacity, facilities) VALUES (?, ?, ?, ?, ?, ?)");
    $ins->execute([$name, $block, $floor, $landmark, $capacity, $fac]);
    setFlash('success', 'New venue added to Campus Guide.');
    redirect(BASE_URL . '/admin/manage_venues.php');
}

// Fetch All Venues
$venues = $pdo->query("SELECT * FROM venues ORDER BY building_block ASC, venue_name ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Venues | Admin</title>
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
                    <i class="fa-solid fa-map-location-dot"></i>
                </div>
                <span class="text-base font-bold">Campus Guide Venues Management</span>
            </div>
            <a href="dashboard.php" class="text-xs font-bold text-slate-300 hover:text-white">&larr; Back to Dashboard</a>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            
            <!-- Left: Add Venue Form -->
            <div class="lg:col-span-5 bg-white rounded-3xl p-6 border border-slate-200 shadow-sm space-y-4 text-xs">
                <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider">Add New Campus Venue</h2>
                <form method="POST" action="" class="space-y-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Venue Name</label>
                        <input type="text" name="venue_name" required placeholder="e.g. APJ Abdul Kalam Auditorium" class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Building Block</label>
                            <input type="text" name="building_block" required placeholder="Block B" class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Floor Level</label>
                            <input type="text" name="floor_level" required placeholder="2nd Floor" class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Exact Landmark</label>
                        <input type="text" name="landmark" required placeholder="Opposite Central Library" class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Seating Capacity</label>
                        <input type="number" name="seating_capacity" value="150" class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Facilities (Comma Separated)</label>
                        <input type="text" name="facilities" placeholder="AC, Projector, Mic, WiFi" class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                    </div>
                    <button type="submit" name="action_add_venue" class="w-full py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold shadow-md">
                        Save Venue Location
                    </button>
                </form>
            </div>

            <!-- Right: Venues List -->
            <div class="lg:col-span-7 bg-white rounded-3xl p-6 border border-slate-200 shadow-sm overflow-x-auto">
                <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider mb-4">All Active Venues (<?= count($venues) ?>)</h2>
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-400 font-bold uppercase tracking-wider border-b">
                        <tr>
                            <th class="p-2.5">Venue</th>
                            <th class="p-2.5">Block / Floor</th>
                            <th class="p-2.5">Landmark</th>
                            <th class="p-2.5">Seats</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        <?php foreach ($venues as $v): ?>
                            <tr>
                                <td class="p-2.5 font-bold text-slate-900"><?= htmlspecialchars($v['venue_name']) ?></td>
                                <td class="p-2.5"><?= htmlspecialchars($v['building_block']) ?> (<?= htmlspecialchars($v['floor_level']) ?>)</td>
                                <td class="p-2.5"><?= htmlspecialchars($v['landmark']) ?></td>
                                <td class="p-2.5 font-bold text-indigo-600"><?= $v['seating_capacity'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        </div>

    </main>

</body>
</html>
