<?php
require '../includes/config.php';

// Check if patient is logged in
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'patient') {
    header('Location: ../login.php');
    exit;
}

$patient_id = $_SESSION['user']['id'];

// Fetch doctors for dropdown
$stmt = $pdo->query("SELECT id, CONCAT(first_name, ' ', last_name) as name, specialty FROM users WHERE role = 'doctor'");
$doctors = $stmt->fetchAll();

// Fetch patient's appointments
$stmt = $pdo->prepare("
    SELECT a.id, a.appointment_date, a.status, a.reason, 
           CONCAT(d.first_name, ' ', d.last_name) as doctor_name
    FROM appointments a
    JOIN users d ON a.doctor_id = d.id
    WHERE a.patient_id = ?
    ORDER BY a.appointment_date ASC
");
$stmt->execute([$patient_id]);
$appointments = $stmt->fetchAll();

// Handle book appointment
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['book_appointment'])) {
    $doctor_id = $_POST['doctor_id'];
    $appointment_date = $_POST['appointment_date'];
    $reason = $_POST['reason'];

    $stmt = $pdo->prepare("INSERT INTO appointments (patient_id, doctor_id, appointment_date, reason, status) VALUES (?, ?, ?, ?, 'pending')");
    $stmt->execute([$patient_id, $doctor_id, $appointment_date, $reason]);

    header('Location: dashboard.php');
    exit;
}

// Handle cancel/reschedule
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['appointment_id'])) {
    $appointment_id = $_POST['appointment_id'];
    $action = $_POST['action'];

    if ($action === 'cancel') {
        $stmt = $pdo->prepare("UPDATE appointments SET status = 'canceled' WHERE id = ? AND patient_id = ?");
        $stmt->execute([$appointment_id, $patient_id]);
    } elseif ($action === 'reschedule') {
        $new_date = $_POST['new_date'];
        $stmt = $pdo->prepare("UPDATE appointments SET appointment_date = ?, status = 'pending' WHERE id = ? AND patient_id = ?");
        $stmt->execute([$new_date, $appointment_id, $patient_id]);
    }

    header('Location: dashboard.php');
    exit;
}

// Handle medicine order
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['order_medicine'])) {
    $medicine_name = $_POST['medicine_name'];
    $quantity = $_POST['quantity'];

    $stmt = $pdo->prepare("INSERT INTO medicine_orders (patient_id, medicine_name, quantity, status) VALUES (?, ?, ?, 'pending')");
    $stmt->execute([$patient_id, $medicine_name, $quantity]);

    header('Location: dashboard.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Dashboard - HealthSync</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <header class="index-header">
        <div class="logo">HealthSync</div>
        <nav>
            <a href="#welcome">Home</a>
            <a href="#appointments">Appointments</a>
            <a href="#medicine">Medicine</a>
            <a href="#wellness">Wellness</a>
            <a href="../index.php">Main Site</a>
            <a href="../logout.php" class="btn btn-danger">Logout</a>
        </nav>
    </header>

    <div class="dashboard-container">
        <!-- Welcome Message -->
        <section id="welcome" class="dashboard-section">
            <h1>Welcome, <?php echo htmlspecialchars($_SESSION['user']['first_name'] . ' ' . $_SESSION['user']['last_name']); ?>!</h1>
            <p>Manage your healthcare needs here.</p>
            <button id="book-btn" class="btn btn-primary">Book Appointment</button>
        </section>

        <!-- Book Appointment Form (Hidden Initially) -->
        <section id="book-form" class="dashboard-section" style="display: none;">
            <h2>Book an Appointment</h2>
            <form method="POST" class="appointment-form">
                <label for="doctor_id">Select Doctor:</label>
                <select name="doctor_id" id="doctor_id" required>
                    <option value="" disabled selected>Choose a doctor</option>
                    <?php foreach ($doctors as $doctor): ?>
                        <option value="<?php echo $doctor['id']; ?>">
                            <?php echo htmlspecialchars($doctor['name']) . ' - ' . htmlspecialchars($doctor['specialty']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <label for="appointment_date">Appointment Time:</label>
                <input type="datetime-local" name="appointment_date" id="appointment_date" required>
                <label for="reason">Reason:</label>
                <textarea name="reason" id="reason" required placeholder="Describe your reason"></textarea>
                <button type="submit" name="book_appointment" class="btn btn-secondary">Submit</button>
            </form>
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
                            <th>Doctor</th>
                            <th>Date</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($appointments as $appt): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($appt['doctor_name']); ?></td>
                                <td><?php echo date('M d, Y H:i', strtotime($appt['appointment_date'])); ?></td>
                                <td><?php echo htmlspecialchars($appt['reason']); ?></td>
                                <td><?php echo ucfirst($appt['status']); ?></td>
                                <td>
                                    <?php if ($appt['status'] !== 'canceled'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="appointment_id" value="<?php echo $appt['id']; ?>">
                                            <button type="submit" name="action" value="cancel" class="btn btn-danger">Cancel</button>
                                        </form>
                                        <button class="btn btn-primary reschedule-btn" data-id="<?php echo $appt['id']; ?>">Reschedule</button>
                                        <form method="POST" class="reschedule-form" id="reschedule-<?php echo $appt['id']; ?>" style="display:none;">
                                            <input type="hidden" name="appointment_id" value="<?php echo $appt['id']; ?>">
                                            <input type="datetime-local" name="new_date" required>
                                            <button type="submit" name="action" value="reschedule" class="btn btn-secondary">Update</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <!-- Order Medicine -->
        <section id="medicine" class="dashboard-section">
            <h2>Order Medicine</h2>
            <form method="POST" class="medicine-form">
                <label for="medicine_name">Medicine Name:</label>
                <input type="text" name="medicine_name" id="medicine_name" required placeholder="e.g., Paracetamol">
                <label for="quantity">Quantity:</label>
                <input type="number" name="quantity" id="quantity" min="1" required placeholder="e.g., 10">
                <button type="submit" name="order_medicine" class="btn btn-secondary">Order</button>
            </form>
        </section>

        <!-- Wellness Tips & Videos -->
        <section id="wellness" class="dashboard-section">
            <h2>Wellness Tips & Videos</h2>
            <div class="wellness-grid">
                <div class="wellness-item">
                    <h3>Stay Hydrated</h3>
                    <p>Drink at least 8 glasses of water daily to stay healthy.</p>
                </div>
                <div class="wellness-item">
                    <h3>Exercise Regularly</h3>
                    <p>Aim for 30 minutes of moderate exercise most days.</p>
                </div>
                <div class="wellness-item">
                    <iframe width="100%" height="200" src="https://www.youtube.com/embed/dQw4w9WgXcQ" frameborder="0" allowfullscreen></iframe>
                    <p>A fun wellness video!</p>
                </div>
            </div>
        </section>
    </div>

    <?php require '../includes/footer.php'; ?>

    <!-- JavaScript for Book Form and Reschedule -->
    <script>
        // Toggle Book Appointment Form
        document.getElementById('book-btn').addEventListener('click', function() {
            const form = document.getElementById('book-form');
            form.style.display = form.style.display === 'none' ? 'block' : 'none';
        });

        // Toggle Reschedule Forms
        document.querySelectorAll('.reschedule-btn').forEach(button => {
            button.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                const form = document.getElementById('reschedule-' + id);
                form.style.display = form.style.display === 'none' ? 'block' : 'none';
            });
        });

        // Smooth Scrolling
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