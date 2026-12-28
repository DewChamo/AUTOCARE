<?php
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

$full_name = $_SESSION['full_name'];
$msg = "";
$error = "";

// Handle Status Update
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_status'])) {
    $booking_id = intval($_POST['booking_id'] ?? 0);
    $new_status = $_POST['status'] ?? '';
    $allowed_statuses = ['Pending', 'In Progress', 'Ready'];

    if (!$booking_id || !in_array($new_status, $allowed_statuses, true)) {
        $error = "Invalid booking ID or status.";
    } else {
        $upd = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ?");
        $upd->bind_param("si", $new_status, $booking_id);
        $upd->execute();
        $upd->close();

        // Fetch details to notify the customer in real time
        $info_stmt = $conn->prepare("
            SELECT b.user_id, b.booking_date, b.time_slot, c.year, c.make, c.model, p.package_name
            FROM bookings b
            JOIN cars c ON b.car_id = c.id
            JOIN service_packages p ON b.package_id = p.id
            WHERE b.id = ?
        ");
        $info_stmt->bind_param("i", $booking_id);
        $info_stmt->execute();
        $info = $info_stmt->get_result()->fetch_assoc();
        $info_stmt->close();

        if ($info) {
            $car_label = "{$info['year']} {$info['make']} {$info['model']}";
            if ($new_status === 'In Progress') {
                $notif_msg = "Service Update: Your {$car_label} ({$info['package_name']}) on {$info['booking_date']} is now In Progress.";
            } elseif ($new_status === 'Ready') {
                $notif_msg = "Ready for Pickup! Your {$car_label} ({$info['package_name']}) service is completed and ready.";
            } else {
                $notif_msg = "Service Update: Your {$car_label} ({$info['package_name']}) booking status changed to Pending.";
            }

            $n_stmt = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
            $n_stmt->bind_param("is", $info['user_id'], $notif_msg);
            $n_stmt->execute();
            $n_stmt->close();
        }

        $msg = "Booking #$booking_id updated to '$new_status' and customer notified!";
    }
}

// Summary Stats
$total_bookings = $conn->query("SELECT COUNT(*) AS cnt FROM bookings")->fetch_assoc()['cnt'];
$pending_count = $conn->query("SELECT COUNT(*) AS cnt FROM bookings WHERE status = 'Pending'")->fetch_assoc()['cnt'];
$progress_count = $conn->query("SELECT COUNT(*) AS cnt FROM bookings WHERE status = 'In Progress'")->fetch_assoc()['cnt'];
$ready_count = $conn->query("SELECT COUNT(*) AS cnt FROM bookings WHERE status = 'Ready'")->fetch_assoc()['cnt'];

// Fetch All Bookings
$all_bookings = $conn->query("
    SELECT b.id, b.booking_date, b.time_slot, b.status,
           u.full_name AS customer_name, u.email AS customer_email,
           c.year, c.make, c.model, c.mileage,
           p.package_name
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN cars c ON b.car_id = c.id
    JOIN service_packages p ON b.package_id = p.id
    ORDER BY b.booking_date DESC, b.id DESC
");

// Fetch Customers & Vehicles Overview
$customers = $conn->query("
    SELECT u.full_name, u.email, c.year, c.make, c.model, c.mileage, c.driving_habits
    FROM users u
    LEFT JOIN cars c ON u.id = c.user_id
    WHERE u.role = 'customer'
    ORDER BY u.id DESC
");

function adminBadgeClass($status) {
    if ($status === 'Ready') return 'badge-ready';
    if ($status === 'In Progress') return 'badge-progress';
    return 'badge-pending';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard | AutoCare AI</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        .stat-box { background: #fff; padding: 1.2rem; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.06); border-top: 4px solid var(--primary); text-align: center; }
        .stat-box h2 { font-size: 1.8rem; color: var(--primary); }
        .stat-box p { font-size: 0.85rem; color: var(--muted); font-weight: 600; }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th, td { padding: 0.7rem; border-bottom: 1px solid #e2e8f0; text-align: left; }
        th { background: #f8fafc; color: var(--primary); font-weight: 600; }
        .table-wrap { overflow-x: auto; }
        .inline-form { display: flex; gap: 0.4rem; align-items: center; }
        .inline-form select { padding: 0.35rem 0.5rem; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 0.85rem; }
        .btn-sm { width: auto; padding: 0.38rem 0.75rem; font-size: 0.82rem; }
    </style>
</head>
<body>

<div class="navbar">
    <div class="brand">AutoCare <span>AI</span> — Admin</div>
    <div>
        <a href="admin.php">Admin Panel</a>
        <a href="dashboard.php">Customer View</a>
        <a href="logout.php">Logout (<?= htmlspecialchars($full_name) ?>)</a>
    </div>
</div>

<div class="container">
    <?php if ($msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- Summary Metrics -->
    <div class="stats-grid">
        <div class="stat-box">
            <h2><?= $total_bookings ?></h2>
            <p>Total Bookings</p>
        </div>
        <div class="stat-box" style="border-top-color: #f59e0b;">
            <h2 style="color: #b45309;"><?= $pending_count ?></h2>
            <p>Pending</p>
        </div>
        <div class="stat-box" style="border-top-color: #2563eb;">
            <h2 style="color: #1d4ed8;"><?= $progress_count ?></h2>
            <p>In Progress</p>
        </div>
        <div class="stat-box" style="border-top-color: #16a34a;">
            <h2 style="color: #15803d;"><?= $ready_count ?></h2>
            <p>Ready for Pickup</p>
        </div>
    </div>

    <!-- All Appointments Management -->
    <div class="card">
        <h3>Manage Service Appointments</h3>
        <?php if ($all_bookings->num_rows > 0): ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Customer</th>
                            <th>Vehicle</th>
                            <th>Package</th>
                            <th>Date & Slot</th>
                            <th>Status</th>
                            <th>Update Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($b = $all_bookings->fetch_assoc()): ?>
                            <tr>
                                <td><?= $b['id'] ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($b['customer_name']) ?></strong><br>
                                    <small style="color: var(--muted);"><?= htmlspecialchars($b['customer_email']) ?></small>
                                </td>
                                <td>
                                    <?= htmlspecialchars($b['year'] . " " . $b['make'] . " " . $b['model']) ?><br>
                                    <small style="color: var(--muted);"><?= number_format($b['mileage']) ?> km</small>
                                </td>
                                <td><?= htmlspecialchars($b['package_name']) ?></td>
                                <td>
                                    <?= htmlspecialchars($b['booking_date']) ?><br>
                                    <small style="color: var(--muted);"><?= htmlspecialchars($b['time_slot']) ?></small>
                                </td>
                                <td><span class="badge <?= adminBadgeClass($b['status']) ?>"><?= htmlspecialchars($b['status']) ?></span></td>
                                <td>
                                    <form method="POST" class="inline-form">
                                        <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                        <select name="status">
                                            <option value="Pending" <?= $b['status'] === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                            <option value="In Progress" <?= $b['status'] === 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                                            <option value="Ready" <?= $b['status'] === 'Ready' ? 'selected' : '' ?>>Ready</option>
                                        </select>
                                        <button type="submit" name="update_status" class="btn btn-primary btn-sm">Update</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p style="color: var(--muted);">No appointments found yet.</p>
        <?php endif; ?>
    </div>

    <!-- Customers & Vehicles Overview -->
    <div class="card">
        <h3>Registered Customers & Vehicles</h3>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Customer Name</th>
                        <th>Email</th>
                        <th>Vehicle</th>
                        <th>Mileage</th>
                        <th>Driving Habits</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($c = $customers->fetch_assoc()): ?>
                        <tr>
                            <td><?= htmlspecialchars($c['full_name']) ?></td>
                            <td><?= htmlspecialchars($c['email']) ?></td>
                            <td><?= $c['make'] ? htmlspecialchars($c['year'] . " " . $c['make'] . " " . $c['model']) : '<em>No car added</em>' ?></td>
                            <td><?= $c['mileage'] !== null ? number_format($c['mileage']) . ' km' : '-' ?></td>
                            <td><?= $c['driving_habits'] ? htmlspecialchars($c['driving_habits']) : '-' ?></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>