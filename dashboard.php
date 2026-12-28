<?php
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];
$msg = "";
$ai_output = "";
$selected_car_name = "";

// Handle Add Car
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_car'])) {
    $make = trim($_POST['make']);
    $model = trim($_POST['model']);
    $year = intval($_POST['year']);
    $mileage = intval($_POST['mileage']);
    $habits = trim($_POST['driving_habits']);
    $history = trim($_POST['last_service_history']);

    $stmt = $conn->prepare("INSERT INTO cars (user_id, make, model, year, mileage, driving_habits, last_service_history) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issiiss", $user_id, $make, $model, $year, $mileage, $habits, $history);
    if ($stmt->execute()) {
        $msg = "Vehicle profile added successfully!";
    }
    $stmt->close();
}

// Handle Delete Car
if (isset($_GET['delete_car'])) {
    $car_id = intval($_GET['delete_car']);
    $stmt = $conn->prepare("DELETE FROM cars WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $car_id, $user_id);
    $stmt->execute();
    $stmt->close();
    header("Location: dashboard.php");
    exit();
}

// Handle AI Recommendation Request
if (isset($_GET['ai_car_id'])) {
    $car_id = intval($_GET['ai_car_id']);
    $stmt = $conn->prepare("SELECT * FROM cars WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $car_id, $user_id);
    $stmt->execute();
    $car = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($car) {
        $selected_car_name = $car['year'] . " " . $car['make'] . " " . $car['model'] . " (" . number_format($car['mileage']) . " km)";
        $cmd = "python ai_recommend.py " .
            escapeshellarg($car['make']) . " " .
            escapeshellarg($car['model']) . " " .
            escapeshellarg($car['year']) . " " .
            escapeshellarg($car['mileage']) . " " .
            escapeshellarg($car['driving_habits']) . " " .
            escapeshellarg($car['last_service_history'] ?: "No prior history");

        $ai_output = shell_exec($cmd);
        if (!$ai_output) {
            $ai_output = "Based on your mileage (" . number_format($car['mileage']) . " km), we recommend a Full Engine Check-up & Service and Basic Oil Change.";
        }
    }
}

// Fetch User's Cars
$cars = $conn->query("SELECT * FROM cars WHERE user_id = $user_id ORDER BY id DESC");

// Fetch Notifications
$notifications = $conn->query("SELECT * FROM notifications WHERE user_id = $user_id ORDER BY created_at DESC LIMIT 5");

// Fetch Service Packages
$packages = $conn->query("SELECT * FROM service_packages");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dashboard | AutoCare AI</title>
    <link rel="stylesheet" href="style.css">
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

    <!-- AI Recommendation Result Box -->
    <?php if ($ai_output): ?>
        <div class="card" style="border-left: 5px solid #f59e0b; background: #fffbeb;">
            <h3>AI Service Recommendation for <?= htmlspecialchars($selected_car_name) ?></h3>
            <p style="white-space: pre-line; margin-bottom: 1rem;"><?= htmlspecialchars($ai_output) ?></p>
            <a href="book_service.php" class="btn btn-accent" style="width: auto;">Book Recommended Service Now</a>
        </div>
    <?php endif; ?>

    <!-- Notifications Panel -->
    <div class="card">
        <h3>Notifications & Live Service Updates</h3>
        <?php if ($notifications->num_rows > 0): ?>
            <ul style="list-style: none;">
                <?php while ($n = $notifications->fetch_assoc()): ?>
                    <li style="padding: 0.5rem 0; border-bottom: 1px solid #e2e8f0;">
                        <strong><?= date("M d, h:i A", strtotime($n['created_at'])) ?>:</strong>
                        <?= htmlspecialchars($n['message']) ?>
                    </li>
                <?php endwhile; ?>
            </ul>
        <?php else: ?>
            <p style="color: var(--muted);">No notifications yet. Book a service to receive real-time updates!</p>
        <?php endif; ?>
    </div>

    <div class="grid-2">
        <!-- Add Car Form -->
        <div class="card">
            <h3>Add New Car Profile</h3>
            <form method="POST">
                <div class="form-group">
                    <label>Car Make</label>
                    <input type="text" name="make" placeholder="e.g., Toyota" required>
                </div>
                <div class="form-group">
                    <label>Car Model</label>
                    <input type="text" name="model" placeholder="e.g., Corolla" required>
                </div>
                <div class="form-group">
                    <label>Year</label>
                    <input type="number" name="year" placeholder="e.g., 2019" required>
                </div>
                <div class="form-group">
                    <label>Current Mileage (km)</label>
                    <input type="number" name="mileage" placeholder="e.g., 10000" required>
                </div>
                <div class="form-group">
                    <label>Driving Habits</label>
                    <select name="driving_habits" required>
                        <option value="Daily City Traffic">Daily City Traffic</option>
                        <option value="Highway & Long Distance">Highway & Long Distance</option>
                        <option value="Mixed City & Highway">Mixed City & Highway</option>
                        <option value="Hilly / Rough Terrain">Hilly / Rough Terrain</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Last Service History (Optional)</label>
                    <textarea name="last_service_history" rows="2" placeholder="e.g., Oil change at 5,000 km"></textarea>
                </div>
                <button type="submit" name="add_car" class="btn btn-primary">Save Car Profile</button>
            </form>
        </div>

        <!-- Registered Cars List -->
        <div class="card">
            <h3>My Registered Vehicles</h3>
            <?php if ($cars->num_rows > 0): ?>
                <?php while ($c = $cars->fetch_assoc()): ?>
                    <div style="border: 1px solid #e2e8f0; padding: 1rem; border-radius: 8px; margin-bottom: 1rem;">
                        <h4 style="color: var(--primary);"><?= htmlspecialchars($c['year'] . " " . $c['make'] . " " . $c['model']) ?></h4>
                        <p style="font-size: 0.9rem; color: var(--muted);">
                            <strong>Mileage:</strong> <?= number_format($c['mileage']) ?> km |
                            <strong>Driving:</strong> <?= htmlspecialchars($c['driving_habits']) ?>
                        </p>
                        <p style="font-size: 0.85rem; margin: 0.4rem 0 0.8rem;">
                            <strong>History:</strong> <?= htmlspecialchars($c['last_service_history'] ?: "None recorded") ?>
                        </p>
                        <a href="dashboard.php?ai_car_id=<?= $c['id'] ?>" class="btn btn-accent" style="width: auto; padding: 0.45rem 0.9rem; font-size: 0.85rem;">Get AI Recommendation</a>
                        <a href="dashboard.php?delete_car=<?= $c['id'] ?>" onclick="return confirm('Delete this car?')" style="color: var(--danger); margin-left: 1rem; font-size: 0.85rem; text-decoration: none;">Delete</a>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p style="color: var(--muted);">No cars added yet. Add your vehicle on the left to get AI recommendations.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Service Packages Catalog (US-03) -->
    <div class="card">
        <h3>Available Car Service Packages</h3>
        <div class="grid-2">
            <?php while ($p = $packages->fetch_assoc()): ?>
                <div style="border: 1px solid #e2e8f0; padding: 1rem; border-radius: 8px;">
                    <h4 style="color: var(--primary);"><?= htmlspecialchars($p['package_name']) ?></h4>
                    <p style="font-size: 0.9rem; margin: 0.4rem 0;"><?= htmlspecialchars($p['description']) ?></p>
                    <p style="font-weight: 700; color: var(--success);">LKR <?= number_format($p['price'], 2) ?> <span style="color: var(--muted); font-weight: 400;">(<?= htmlspecialchars($p['duration']) ?>)</span></p>
                </div>
            <?php endwhile; ?>
        </div>
    </div>
</div>

</body>
</html>