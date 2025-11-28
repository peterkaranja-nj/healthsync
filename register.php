<?php
require 'includes/config.php';

// Start session if not already started (handled in config.php)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Handle form submissions
$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $role = isset($_POST['role']) ? $_POST['role'] : null;
    $username = trim($_POST['username'] ?? '');
    $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'] ?? '';
    $specialty = trim($_POST['specialty'] ?? '');

    // Validation
    if (!in_array($role, ['patient', 'doctor'])) {
        $error = "Invalid registration type.";
    } elseif (empty($username) || strlen($username) < 3) {
        $error = "Username must be at least 3 characters.";
    } elseif (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (empty($password) || strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
    } elseif ($role === 'doctor' && empty($specialty)) {
        $error = "Specialty is required for doctors.";
    } else {
        // Split username into first_name and last_name (assuming space-separated)
        $name_parts = explode(' ', $username, 2);
        $first_name = $name_parts[0];
        $last_name = isset($name_parts[1]) ? $name_parts[1] : '';

        // Check if email already exists
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetchColumn() > 0) {
            $error = "Email is already registered.";
        } else {
            // Hash the password
            $hashed_password = password_hash($password, PASSWORD_BCRYPT);

            // Insert into database
            $stmt = $pdo->prepare("
                INSERT INTO users (email, password, role, first_name, last_name, specialty)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            try {
                $stmt->execute([
                    $email,
                    $hashed_password,
                    $role,
                    $first_name,
                    $last_name,
                    $role === 'doctor' ? $specialty : null
                ]);
                $success = "Registration successful! Please log in.";
                // Redirect to login after a short delay
                header("Refresh: 2; url=login.php");
            } catch (PDOException $e) {
                $error = "Registration failed: " . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - HealthSync</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <!-- Header -->
    <header class="index-header">
        <div class="logo">HealthSync</div>
        <nav>
            <a href="index.php">Home</a>
            <a href="login.php">Login</a>
        </nav>
    </header>

    <div class="register-container">
        <h1>Register with HealthSync</h1>
        <?php if (isset($error)): ?>
            <p class="error"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        <?php if (isset($success)): ?>
            <p style="color: green;"><?php echo htmlspecialchars($success); ?></p>
        <?php endif; ?>
        <div class="register-options">
            <!-- Patient Registration Form -->
            <div class="form-section">
                <h2>Register as Patient</h2>
                <form method="POST" action="">
                    <input type="hidden" name="role" value="patient">
                    <label for="p-username">Full Name:</label>
                    <input type="text" name="username" id="p-username" value="<?php echo isset($username) && $role === 'patient' ? htmlspecialchars($username) : ''; ?>" required>
                    <label for="p-email">Email:</label>
                    <input type="email" name="email" id="p-email" value="<?php echo isset($email) && $role === 'patient' ? htmlspecialchars($email) : ''; ?>" required>
                    <label for="p-password">Password:</label>
                    <input type="password" name="password" id="p-password" required>
                    <button type="submit" class="btn btn-secondary">Register</button>
                </form>
            </div>

            <!-- Doctor Registration Form -->
            <div class="form-section">
                <h2>Register as Doctor</h2>
                <form method="POST" action="">
                    <input type="hidden" name="role" value="doctor">
                    <label for="d-username">Full Name:</label>
                    <input type="text" name="username" id="d-username" value="<?php echo isset($username) && $role === 'doctor' ? htmlspecialchars($username) : ''; ?>" required>
                    <label for="d-email">Email:</label>
                    <input type="email" name="email" id="d-email" value="<?php echo isset($email) && $role === 'doctor' ? htmlspecialchars($email) : ''; ?>" required>
                    <label for="d-password">Password:</label>
                    <input type="password" name="password" id="d-password" required>
                    <label for="d-specialty">Specialty:</label>
                    <input type="text" name="specialty" id="d-specialty" value="<?php echo isset($specialty) ? htmlspecialchars($specialty) : ''; ?>" required>
                    <button type="submit" class="btn btn-secondary">Register</button>
                </form>
            </div>
        </div>
        <p>Already have an account? <a href="login.php">Log in here</a>.</p>
    </div>

    <!-- Footer -->
    <?php require 'includes/footer.php'; ?>
</body>
</html>