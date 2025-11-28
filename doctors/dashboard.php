<?php
require '../includes/config.php';

// Check if doctor is logged in
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'doctor') {
    header('Location: ../login.php');
    exit;
}

$doctor_id = $_SESSION['user']['id'];

// Fetch statistics
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM appointments WHERE doctor_id = ?");
$stmt->execute([$doctor_id]);
$total_appointments = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COUNT(*) as pending FROM appointments WHERE doctor_id = ? AND status = 'pending'");
$stmt->execute([$doctor_id]);
$pending_appointments = $stmt->fetch()['pending'];

// Fetch appointments
$stmt = $pdo->prepare("
    SELECT a.id, a.appointment_date, a.status, 
           CONCAT(p.first_name, ' ', p.last_name) as patient_name, 
           p.email as patient_email
    FROM appointments a
    JOIN users p ON a.patient_id = p.id
    WHERE a.doctor_id = ?
    ORDER BY a.appointment_date ASC
");
$stmt->execute([$doctor_id]);
$appointments = $stmt->fetchAll();

// Handle remind action
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['appointment_id'])) {
    $appointment_id = $_POST['appointment_id'];

    // Fetch patient details
    $stmt = $pdo->prepare("
        SELECT p.email, CONCAT(p.first_name, ' ', p.last_name) as patient_name, 
               a.appointment_date
        FROM appointments a
        JOIN users p ON a.patient_id = p.id
        WHERE a.id = ? AND a.doctor_id = ?
    ");
    $stmt->execute([$appointment_id, $doctor_id]);
    $appointment = $stmt->fetch();

    if ($appointment) {
        // Send reminder email
        $to = $appointment['email'];
        $subject = "Appointment Reminder";
        $message = "Dear {$appointment['patient_name']},\n\nThis is a reminder for your appointment on " . 
                   date('M d, Y H:i', strtotime($appointment['appointment_date'])) . 
                   " with Dr. {$_SESSION['user']['first_name']} {$_SESSION['user']['last_name']}.\n\nRegards,\nHealthSync Team";
        $headers = "From: support@healthsync.com";
        mail($to, $subject, $message, $headers);

        // Log activity (optional)
        $stmt = $pdo->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->execute([$doctor_id, "Sent reminder for appointment ID: $appointment_id"]);
    }

    header('Location: dashboard.php'); // Refresh page
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Dashboard - HealthSync</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <header class="index-header">
        <div class="logo">HealthSync</div>
        <nav>
            <a href="#stats">Stats</a>
            <a href="#appointments">Appointments</a>
            <a href="../index.php">Home</a>
            <a href="../logout.php" class="btn btn-danger">Logout</a>
        </nav>
    </header>

    <div class="dashboard-container">
        <!-- Welcome Message -->
        <section id="welcome">
            <h1>Welcome, Dr. <?php echo htmlspecialchars($_SESSION['user']['first_name'] . ' ' . $_SESSION['user']['last_name']); ?>!</h1>
            <p>Manage your appointments here.</p>
        </section>

        <!-- Statistics -->
        <section id="stats" class="dashboard-section">
            <h2>Your Statistics</h2>
            <div class="stats-grid">
                <div class="stat-item">
                    <h3>Total Appointments</h3>
                    <p><?php echo $total_appointments; ?></p>
                </div>
                <div class="stat-item">
                    <h3>Pending Appointments</h3>
                    <p><?php echo $pending_appointments; ?></p>
                </div>
            </div>
        </section>

        <!-- Appointments -->
        <section id="appointments" class="dashboard-section">
            <h2>Your Appointments</h2>
            <?php if (empty($appointments)): ?>
                <p>No appointments scheduled.</p>
            <?php else: ?>
                <table class="dashboard-table">
                    <thead>
                        <tr>
                            <th>Patient</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($appointments as $appt): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($appt['patient_name']); ?></td>
                                <td><?php echo date('M d, Y H:i', strtotime($appt['appointment_date'])); ?></td>
                                <td><?php echo ucfirst($appt['status']); ?></td>
                                <td>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="appointment_id" value="<?php echo $appt['id']; ?>">
                                        <button type="submit" class="btn btn-primary">Remind</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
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