<?php
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];
$msg = "";
$error = "";

$time_slots = [
    "09:00 AM - 10:30 AM",
    "11:00 AM - 12:30 PM",
    "02:00 PM - 03:30 PM",
    "04:00 PM - 05:30 PM"
];

$selected_date = (isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']))
    ? $_GET['date']
    : date('Y-m-d');

// Handle Booking Submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['confirm_booking'])) {
    $car_id = intval($_POST['car_id'] ?? 0);
    $package_id = intval($_POST['package_id'] ?? 0);
    $booking_date = trim($_POST['booking_date'] ?? '');
    $time_slot = trim($_POST['time_slot'] ?? '');

    if ($booking_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $booking_date)) {
        $selected_date = $booking_date;
    }

    if (!$car_id || !$package_id || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $booking_date) || !in_array($time_slot, $time_slots, true)) {
        $error = "Please select a valid vehicle, service package, date, and time slot.";
    } else {
        // Verify vehicle belongs to logged-in user
        $car_stmt = $conn->prepare("SELECT make, model, year FROM cars WHERE id = ? AND user_id = ?");
        $car_stmt->bind_param("ii", $car_id, $user_id);
        $car_stmt->execute();
        $car = $car_stmt->get_result()->fetch_assoc();
        $car_stmt->close();

        // Verify service package exists
        $pkg_stmt = $conn->prepare("SELECT package_name, price FROM service_packages WHERE id = ?");
        $pkg_stmt->bind_param("i", $package_id);
        $pkg_stmt->execute();
        $pkg = $pkg_stmt->get_result()->fetch_assoc();
        $pkg_stmt->close();

        if (!$car || !$pkg) {
            $error = "Invalid vehicle or service package selected.";
        } else {
            // Check for double-booking
            $chk = $conn->prepare("SELECT id FROM bookings WHERE booking_date = ? AND time_slot = ?");
            $chk->bind_param("ss", $booking_date, $time_slot);
            $chk->execute();
            $chk->store_result();

            if ($chk->num_rows > 0) {
                $error = "Sorry, the slot ($time_slot) on $booking_date is already booked. Please choose another slot.";
            } else {
                try {
                    $ins = $conn->prepare("INSERT INTO bookings (user_id, car_id, package_id, booking_date, time_slot, status) VALUES (?, ?, ?, ?, ?, 'Pending')");
                    $ins->bind_param("iiiss", $user_id, $car_id, $package_id, $booking_date, $time_slot);
                    $ins->execute();
                    $ins->close();

                    // Insert instant booking confirmation notification (US-06)
                    $notif_text = "Booking confirmed for {$car['year']} {$car['make']} {$car['model']} - {$pkg['package_name']} on {$booking_date} ({$time_slot}). Status: Pending.";
                    $n_stmt = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                    $n_stmt->bind_param("is", $user_id, $notif_text);
                    $n_stmt->execute();
                    $n_stmt->close();

                    $msg = "Service booked successfully for {$booking_date} at {$time_slot}! Check your dashboard for live updates.";
                } catch (mysqli_sql_exception $e) {
                    $error = "This time slot was just booked by another user. Please pick another slot.";
                }
            }
            $chk->close();
        }
    }
}

// Fetch already booked slots for the selected date
$booked_slots = [];
$slot_stmt = $conn->prepare("SELECT time_slot FROM bookings WHERE booking_date = ?");
$slot_stmt->bind_param("s", $selected_date);
$slot_stmt->execute();
$slot_res = $slot_stmt->get_result();
while ($row = $slot_res->fetch_assoc()) {
    $booked_slots[] = $row['time_slot'];
}
$slot_stmt->close();

// Fetch User's Cars
$cars_stmt = $conn->prepare("SELECT id, make, model, year, mileage FROM cars WHERE user_id = ? ORDER BY id DESC");
$cars_stmt->bind_param("i", $user_id);
$cars_stmt->execute();
$cars = $cars_stmt->get_result();
$cars_stmt->close();

// Fetch Service Packages
$packages = $conn->query("SELECT * FROM service_packages");

// Fetch User's Existing Bookings
$bookings_stmt = $conn->prepare("
    SELECT b.id, b.booking_date, b.time_slot, b.status,
           c.year, c.make, c.model,
           p.package_name, p.price
    FROM bookings b
    JOIN cars c ON b.car_id = c.id
    JOIN service_packages p ON b.package_id = p.id
    WHERE b.user_id = ?
    ORDER BY b.booking_date DESC, b.id DESC
");
$bookings_stmt->bind_param("i", $user_id);
$bookings_stmt->execute();
$my_bookings = $bookings_stmt->get_result();
$bookings_stmt->close();

function statusBadgeClass($status) {
    if ($status === 'Ready') return 'badge-ready';
    if ($status === 'In Progress') return 'badge-progress';
    return 'badge-pending';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Book Service | AutoCare AI</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .slot-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 0.6rem; margin-top: 0.5rem; }
        .slot-pill { padding: 0.55rem; border-radius: 8px; text-align: center; font-size: 0.85rem; font-weight: 600; border: 1px solid #cbd5e1; }
        .slot-free { background: #dcfce7; color: #166534; border-color: #bbf7d0; }
        .slot-booked { background: #fee2e2; color: #991b1b; border-color: #fecaca; text-decoration: line-through; }
        table { width: 100%; border-collapse: collapse; font-size: 0.92rem; }
        th, td { padding: 0.75rem; border-bottom: 1px solid #e2e8f0; text-align: left; }
        th { background: #f8fafc; color: var(--primary); font-weight: 600; }
        .table-wrap { overflow-x: auto; }
    </style>
</head>
<body>

<div class="navbar">
    <div class="brand">AutoCare <span>AI</span></div>
    <div>
        <a href="dashboard.php">Dashboard</a>
        <a href="book_service.php">Book Service</a>
        <?php if ($_SESSION['role'] === 'admin'): ?>
            <a href="admin.php">Admin Panel</a>
        <?php endif; ?>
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

    <div class="grid-2">
        <!-- Booking Form -->
        <div class="card">
            <h3>Book a Service Appointment</h3>

            <?php if ($cars->num_rows === 0): ?>
                <div class="alert alert-error">
                    You need to add a vehicle first before booking a service.
                    <a href="dashboard.php" style="color: #991b1b; font-weight: 700;">Go to Dashboard</a>
                </div>
            <?php else: ?>
                <form method="POST">
                    <div class="form-group">
                        <label>1. Select Date (checks live availability)</label>
                        <input type="date" name="booking_date" value="<?= htmlspecialchars($selected_date) ?>" min="<?= date('Y-m-d') ?>"
                               onchange="window.location.href='book_service.php?date=' + this.value;" required>
                    </div>

                    <div class="form-group">
                        <label>2. Select Your Vehicle</label>
                        <select name="car_id" required>
                            <?php while ($c = $cars->fetch_assoc()): ?>
                                <option value="<?= $c['id'] ?>">
                                    <?= htmlspecialchars($c['year'] . " " . $c['make'] . " " . $c['model'] . " (" . number_format($c['mileage']) . " km)") ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>3. Select Service Package</label>
                        <select name="package_id" required>
                            <?php while ($p = $packages->fetch_assoc()): ?>
                                <option value="<?= $p['id'] ?>">
                                    <?= htmlspecialchars($p['package_name'] . " — LKR " . number_format($p['price'], 2) . " (" . $p['duration'] . ")") ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>4. Select Available Time Slot</label>
                        <select name="time_slot" required>
                            <option value="">-- Choose a Time Slot --</option>
                            <?php foreach ($time_slots as $slot): ?>
                                <?php $is_taken = in_array($slot, $booked_slots, true); ?>
                                <option value="<?= htmlspecialchars($slot) ?>" <?= $is_taken ? 'disabled' : '' ?>>
                                    <?= htmlspecialchars($slot) ?><?= $is_taken ? ' (Booked)' : ' (Available)' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" name="confirm_booking" class="btn btn-primary">Confirm Booking</button>
                </form>
            <?php endif; ?>
        </div>

        <!-- Live Slot Availability -->
        <div class="card">
            <h3>Slot Availability — <?= htmlspecialchars($selected_date) ?></h3>
            <p style="font-size: 0.9rem; color: var(--muted); margin-bottom: 1rem;">
                Green slots are open for booking. Red slots are already reserved to prevent double-booking.
            </p>
            <div class="slot-grid">
                <?php foreach ($time_slots as $slot): ?>
                    <?php $is_taken = in_array($slot, $booked_slots, true); ?>
                    <div class="slot-pill <?= $is_taken ? 'slot-booked' : 'slot-free' ?>">
                        <?= htmlspecialchars($slot) ?><br>
                        <small><?= $is_taken ? 'Booked' : 'Available' ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- My Bookings Table -->
    <div class="card">
        <h3>My Service Bookings</h3>
        <?php if ($my_bookings->num_rows > 0): ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Vehicle</th>
                            <th>Service Package</th>
                            <th>Date</th>
                            <th>Time Slot</th>
                            <th>Price (LKR)</th>
                            <th>Live Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($b = $my_bookings->fetch_assoc()): ?>
                            <tr>
                                <td><?= htmlspecialchars($b['year'] . " " . $b['make'] . " " . $b['model']) ?></td>
                                <td><?= htmlspecialchars($b['package_name']) ?></td>
                                <td><?= htmlspecialchars($b['booking_date']) ?></td>
                                <td><?= htmlspecialchars($b['time_slot']) ?></td>
                                <td><?= number_format($b['price'], 2) ?></td>
                                <td><span class="badge <?= statusBadgeClass($b['status']) ?>"><?= htmlspecialchars($b['status']) ?></span></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p style="color: var(--muted);">You have no bookings yet. Use the form above to schedule your first car service.</p>
        <?php endif; ?>
    </div>
</div>

</body>
</html>