<?php
require '../includes/config.php';

// Check if admin is logged in
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

// Fetch statistics
$stmt = $pdo->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
$user_counts = $stmt->fetchAll();
$stats = ['patient' => 0, 'doctor' => 0, 'admin' => 0];
foreach ($user_counts as $row) {
    $stats[$row['role']] = $row['count'];
}

$stmt = $pdo->query("SELECT COUNT(*) as recent FROM activity_log WHERE created_at > NOW() - INTERVAL 24 HOUR");
$recent_activity = $stmt->fetch()['recent'];

// Fetch appointments
$stmt = $pdo->query("
    SELECT a.id, a.appointment_date, a.status, 
           CONCAT(p.first_name, ' ', p.last_name) as patient_name, 
           CONCAT(d.first_name, ' ', d.last_name) as doctor_name
    FROM appointments a
    JOIN users p ON a.patient_id = p.id
    JOIN users d ON a.doctor_id = d.id
    WHERE a.status = 'pending'
");
$appointments = $stmt->fetchAll();

// Fetch patients
$stmt = $pdo->query("SELECT id, first_name, last_name, email FROM users WHERE role = 'patient'");
$patients = $stmt->fetchAll();

// Fetch doctors
$stmt = $pdo->query("SELECT id, first_name, last_name, email, specialty FROM users WHERE role = 'doctor'");
$doctors = $stmt->fetchAll();

// Fetch medicine orders
$stmt = $pdo->query("
    SELECT mo.id, mo.medicine_name, mo.quantity, mo.status, 
           CONCAT(u.first_name, ' ', u.last_name) as patient_name
    FROM medicine_orders mo
    JOIN users u ON mo.patient_id = u.id
");
$orders = $stmt->fetchAll();

// Handle appointment actions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['appointment_id'])) {
    $appointment_id = $_POST['appointment_id'];
    $action = $_POST['action'];
    $status = ($action === 'approve') ? 'approved' : 'canceled';

    // Update appointment status
    $stmt = $pdo->prepare("UPDATE appointments SET status = ? WHERE id = ?");
    $stmt->execute([$status, $appointment_id]);

    // Fetch patient email
    $stmt = $pdo->prepare("
        SELECT u.email, CONCAT(u.first_name, ' ', u.last_name) as patient_name 
        FROM appointments a 
        JOIN users u ON a.patient_id = u.id 
        WHERE a.id = ?
    ");
    $stmt->execute([$appointment_id]);
    $patient = $stmt->fetch();

    // Send email (basic example; use PHPMailer for production)
    $to = $patient['email'];
    $subject = "Appointment " . ucfirst($status);
    $message = "Dear {$patient['patient_name']},\n\nYour appointment has been $status.\n\nRegards,\nHealthSync Team";
    $headers = "From: support@healthsync.com";
    mail($to, $subject, $message, $headers);

    // Log activity
    $stmt = $pdo->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
    $stmt->execute([$_SESSION['user']['id'], "Appointment $status (ID: $appointment_id)"]);

    header('Location: dashboard.php'); // Refresh page
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - HealthSync</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <header class="index-header">
        <div class="logo">HealthSync</div>
        <nav>
            <a href="#stats">Stats</a>
            <a href="#appointments">Appointments</a>
            <a href="#patients">Patients</a>
            <a href="#doctors">Doctors</a>
            <a href="#orders">Orders</a>
            <a href="../index.php">Home</a>
            <a href="../logout.php" class="btn btn-danger">Logout</a> <!-- Styled as a button -->
        </nav>
    </header>

    <div class="dashboard-container">
        <!-- Welcome Message -->
        <section id="welcome">
            <h1>Welcome, <?php echo htmlspecialchars($_SESSION['user']['email']); ?>!</h1>
            <p>Manage the HealthSync system from here.</p>
        </section>

        <!-- Statistics -->
        <section id="stats" class="dashboard-section">
            <h2>System Statistics</h2>
            <div class="stats-grid">
                <div class="stat-item">
                    <h3>Total Patients</h3>
                    <p><?php echo $stats['patient']; ?></p>
                </div>
                <div class="stat-item">
                    <h3>Total Doctors</h3>
                    <p><?php echo $stats['doctor']; ?></p>
                </div>
                <div class="stat-item">
                    <h3>Total Admins</h3>
                    <p><?php echo $stats['admin']; ?></p>
                </div>
                <div class="stat-item">
                    <h3>Recent Activity (24h)</h3>
                    <p><?php echo $recent_activity; ?></p>
                </div>
            </div>
        </section>

        <!-- Appointments -->
        <section id="appointments" class="dashboard-section">
            <h2>Pending Appointments</h2>
            <?php if (empty($appointments)): ?>
                <p>No pending appointments.</p>
            <?php else: ?>
                <table class="dashboard-table">
                    <thead>
                        <tr>
                            <th>Patient</th>
                            <th>Doctor</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($appointments as $appt): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($appt['patient_name']); ?></td>
                                <td><?php echo htmlspecialchars($appt['doctor_name']); ?></td>
                                <td><?php echo date('M d, Y H:i', strtotime($appt['appointment_date'])); ?></td>
                                <td>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="appointment_id" value="<?php echo $appt['id']; ?>">
                                        <button type="submit" name="action" value="approve" class="btn btn-secondary">Approve</button>
                                        <button type="submit" name="action" value="cancel" class="btn btn-danger">Cancel</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <!-- Patients -->
        <section id="patients" class="dashboard-section">
            <h2>Registered Patients</h2>
            <table class="dashboard-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($patients as $patient): ?>
                        <tr>
                            <td><?php echo $patient['id']; ?></td>
                            <td><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($patient['email']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <!-- Doctors -->
        <section id="doctors" class="dashboard-section">
            <h2>Registered Doctors</h2>
            <table class="dashboard-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Specialty</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($doctors as $doctor): ?>
                        <tr>
                            <td><?php echo $doctor['id']; ?></td>
                            <td><?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($doctor['email']); ?></td>
                            <td><?php echo htmlspecialchars($doctor['specialty'] ?: 'N/A'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <!-- Medicine Orders -->
        <section id="orders" class="dashboard-section">
            <h2>Medicine Orders</h2>
            <table class="dashboard-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Patient</th>
                        <th>Medicine</th>
                        <th>Quantity</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td><?php echo $order['id']; ?></td>
                            <td><?php echo htmlspecialchars($order['patient_name']); ?></td>
                            <td><?php echo htmlspecialchars($order['medicine_name']); ?></td>
                            <td><?php echo $order['quantity']; ?></td>
                            <td><?php echo ucfirst($order['status']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    </div>

    <?php require '../includes/footer.php'; ?>

    <!-- Smooth Scrolling JavaScript -->
    <script>
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                const targetId = this.getAttribute('href').substring(1);
                const targetElement = document.getElementById(targetId);
                if (targetElement) {
                    window.scrollTo({
                        top: targetElement.offsetTop - 60,
                        behavior: 'smooth'
                    });
                }
            });
        });
    </script>
</body>
</html>