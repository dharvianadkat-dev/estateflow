<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Dynamic DB check to ensure users table exists with required columns
$conn->query("
    CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        name VARCHAR(100) NOT NULL,
        role VARCHAR(50) NOT NULL DEFAULT 'builder',
        builder_id INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB;
");

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');
    $role = trim($_POST['role'] ?? 'builder');
    if (!in_array($role, ['builder', 'admin'])) {
        $role = 'builder';
    }

    $company_name = trim($_POST['company_name'] ?? '');
    $address = trim($_POST['address'] ?? '');

    if ($name && $username && $email && $phone && $password && $confirm_password) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Invalid email format. Please enter a valid email address.";
        } elseif (!preg_match('/^\+?[0-9\s\-]{10,15}$/', $phone)) {
            $error = "Invalid phone number format. Please enter a valid 10-15 digit phone number.";
        } elseif ($password !== $confirm_password) {
            $error = "Passwords do not match.";
        } else {
            // Check if username already exists
            $stmt_check = $conn->prepare("SELECT id FROM users WHERE username = ?");
            $stmt_check->bind_param("s", $username);
            $stmt_check->execute();
            $res_check = $stmt_check->get_result();
            if ($res_check->num_rows > 0) {
                $error = "Username is already taken.";
            } else {
                $password_hash = password_hash($password, PASSWORD_BCRYPT);
                
                if ($role === 'builder') {
                    if (empty($company_name)) $company_name = $name . ' Developers';
                    
                    // Insert into users table
                    $stmt_u = $conn->prepare("INSERT INTO users (name, username, email, phone, password, role) VALUES (?, ?, ?, ?, ?, 'builder')");
                    $stmt_u->bind_param("sssss", $name, $username, $email, $phone, $password_hash);
                    if ($stmt_u->execute()) {
                        $user_id = $conn->insert_id;
                        $stmt_u->close();
                        
                        // Insert into builders directory table so Admin can see it immediately
                        $stmt_b = $conn->prepare("INSERT INTO builders (name, company_name, email, phone, address, user_id) VALUES (?, ?, ?, ?, ?, ?)");
                        $stmt_b->bind_param("sssssi", $name, $company_name, $email, $phone, $address, $user_id);
                        if ($stmt_b->execute()) {
                            $builder_id = $conn->insert_id;
                            $stmt_b->close();
                            
                            // Link builder_id back to user
                            $stmt_link = $conn->prepare("UPDATE users SET builder_id = ? WHERE id = ?");
                            $stmt_link->bind_param("ii", $builder_id, $user_id);
                            $stmt_link->execute();
                            $stmt_link->close();
                            
                            header("Location: login.php?success=registered");
                            exit;
                        } else {
                            $error = "User account created, but builder record creation failed: " . $conn->error;
                        }
                    } else {
                        $error = "Failed to create user account.";
                        $stmt_u->close();
                    }
                } else {
                    // Admin registration
                    $stmt_u = $conn->prepare("INSERT INTO users (name, username, email, phone, password, role) VALUES (?, ?, ?, ?, ?, 'admin')");
                    $stmt_u->bind_param("sssss", $name, $username, $email, $phone, $password_hash);
                    if ($stmt_u->execute()) {
                        $stmt_u->close();
                        header("Location: login.php?success=registered");
                        exit;
                    } else {
                        $error = "Failed to register admin account.";
                        $stmt_u->close();
                    }
                }
            }
            $stmt_check->close();
        }
    } else {
        $error = "Please fill in all required fields.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - ESTATEFLOW</title>
    <link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body {
            align-items: center;
            justify-content: center;
            padding: 2rem;
            min-height: 100vh;
            display: flex;
            background-color: var(--bg-primary);
        }
        .register-card {
            width: 100%;
            max-width: 420px;
            padding: 2.5rem;
            animation: cardFadeIn 0.5s ease;
        }
        @keyframes cardFadeIn {
            from { opacity: 0; transform: translateY(15px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>
    <!-- Real Estate Preloader Overlay -->
    <div id="preloader-overlay" class="preloader-overlay">
        <div class="preloader-container">
            <div class="preloader-house-wrapper">
                <div class="preloader-pulse-ring"></div>
                <svg class="preloader-house-svg" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
                    <defs>
                        <linearGradient id="preloader-gradient" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="#3b82f6" />
                            <stop offset="100%" stop-color="#8b5cf6" />
                        </linearGradient>
                    </defs>
                    <!-- Modern Geometric Skyscraper/Towers outline -->
                    <path class="house-path" d="M15,85 L85,85" />
                    <path class="house-path" d="M25,85 L25,35 L50,35 L50,85" />
                    <path class="house-path" d="M50,85 L50,20 L75,20 L75,85" />
                    <path class="house-path" d="M20,35 L50,25" />
                    <path class="house-path" d="M45,20 L75,10" />
                    <path class="house-path" d="M32,45 L42,45" />
                    <path class="house-path" d="M32,55 L42,55" />
                    <path class="house-path" d="M58,30 L68,30" />
                    <path class="house-path" d="M58,45 L68,45" />
                    <path class="house-path" d="M58,60 L68,60" />
                </svg>
            </div>
            <div class="preloader-title">ESTATEFLOW</div>
            <div class="preloader-subtitle" id="preloader-status">Initializing connection...</div>
            <div class="preloader-bar-bg">
                <div class="preloader-bar-fill" id="preloader-bar"></div>
            </div>
        </div>
    </div>

    <div class="glass-panel register-card">
        <div style="text-align: center; margin-bottom: 2rem;">
            <h2 style="font-size: 1.75rem; color: var(--accent); margin-bottom: 0.5rem; font-family: var(--font-heading);">ESTATEFLOW</h2>
            <p style="font-size: 0.9rem; color: var(--text-secondary);">Create Portal Account</p>
        </div>

        <?php if ($error): ?>
            <div style="background: var(--danger-bg); border: 1px solid rgba(239, 68, 68, 0.2); padding: 0.85rem 1.25rem; border-radius: var(--radius-sm); color: #ef4444; margin-bottom: 1.5rem; font-size: 0.9rem; text-align: center;">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form action="register.php" method="POST" style="display: flex; flex-direction: column; gap: 1.25rem;">
            <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                <label for="role" style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Account Type / Role</label>
                <select id="role" name="role" class="form-control" style="cursor: pointer;" onchange="toggleBuilderFields(this.value)">
                    <option value="builder" selected>Builder / Developer</option>
                    <option value="admin">System Administrator</option>
                </select>
            </div>

            <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                <label for="name" style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Full Name / Primary Contact *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="e.g. DFL Limited / Ramesh Kumar" required autofocus>
            </div>

            <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                <label for="email" style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Email Address *</label>
                <input type="email" id="email" name="email" class="form-control" placeholder="e.g. contact@dfl.com" required>
            </div>

            <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                <label for="phone" style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Phone Number *</label>
                <input type="text" id="phone" name="phone" class="form-control" placeholder="e.g. +91 98765 43210" pattern="^\+?[0-9\s\-]{10,15}$" title="Please enter a valid 10-15 digit phone number" required>
            </div>

            <!-- Builder Specific Fields -->
            <div id="builder-fields" style="display: flex; flex-direction: column; gap: 1.25rem;">
                <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <label for="company_name" style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Company / Enterprise Name</label>
                    <input type="text" id="company_name" name="company_name" class="form-control" placeholder="e.g. DFL Private Limited">
                </div>

                <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <label for="address" style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Corporate Office Address</label>
                    <input type="text" id="address" name="address" class="form-control" placeholder="e.g. DLF Centre, Sansad Marg, New Delhi">
                </div>
            </div>

            <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                <label for="username" style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Choose Username</label>
                <input type="text" id="username" name="username" class="form-control" placeholder="e.g. dfl_admin / amit99" required>
            </div>

            <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                <label for="password" style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Password</label>
                <div style="position: relative; display: flex; align-items: center; width: 100%;">
                    <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required style="width: 100%; padding-right: 2.75rem;">
                    <button type="button" class="password-toggle-btn" style="position: absolute; right: 0.75rem; background: none; border: none; cursor: pointer; color: var(--text-secondary); display: flex; align-items: center; justify-content: center; padding: 0.25rem;">
                        <svg class="eye-icon" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                    </button>
                </div>
            </div>

            <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                <label for="confirm_password" style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Confirm Password</label>
                <div style="position: relative; display: flex; align-items: center; width: 100%;">
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="••••••••" required style="width: 100%; padding-right: 2.75rem;">
                    <button type="button" class="password-toggle-btn" style="position: absolute; right: 0.75rem; background: none; border: none; cursor: pointer; color: var(--text-secondary); display: flex; align-items: center; justify-content: center; padding: 0.25rem;">
                        <svg class="eye-icon" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" style="padding: 0.75rem; font-weight: 600; font-size: 1rem; width: 100%; margin-top: 0.5rem; justify-content: center; text-align: center; border: none; cursor: pointer; border-radius: var(--radius-sm);">
                Create Account
            </button>
        </form>

        <script>
            function toggleBuilderFields(roleVal) {
                const bFields = document.getElementById('builder-fields');
                if (bFields) {
                    bFields.style.display = (roleVal === 'builder') ? 'flex' : 'none';
                }
            }
        </script>

        <div style="margin-top: 2rem; text-align: center; font-size: 0.85rem; color: var(--text-muted);">
            Already have an account? <a href="login.php" style="color: var(--accent); font-weight: 500;">Sign In</a>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const togglers = document.querySelectorAll('.password-toggle-btn');
            togglers.forEach(btn => {
                btn.addEventListener('click', () => {
                    const input = btn.previousElementSibling;
                    if (input && (input.type === 'password' || input.type === 'text')) {
                        if (input.type === 'password') {
                            input.type = 'text';
                            btn.style.color = 'var(--accent)';
                        } else {
                            input.type = 'password';
                            btn.style.color = 'var(--text-secondary)';
                        }
                    }
                });
            });

            // Form submission preloader interceptor
            const registerForm = document.querySelector('form');
            const preloaderOverlay = document.getElementById('preloader-overlay');
            const statusText = document.getElementById('preloader-status');
            const progressBarFill = document.getElementById('preloader-bar');

            if (registerForm && preloaderOverlay) {
                registerForm.addEventListener('submit', (e) => {
                    // Check standard form validation
                    if (!registerForm.checkValidity()) {
                        return; // Let the browser handle standard validation styling
                    }

                    // Check password matching client-side first so we don't show loading if passwords don't match
                    const password = document.getElementById('password').value;
                    const confirmPassword = document.getElementById('confirm_password').value;
                    if (password !== confirmPassword) {
                        return; // Let form validation error display
                    }

                    // Prevent immediate submit
                    e.preventDefault();

                    // Activate overlay
                    preloaderOverlay.classList.add('active');

                    // Animation & Status timing
                    const duration = 1800; // 1.8 seconds
                    const steps = [
                        { time: 0, text: 'Creating blueprint account registry...' },
                        { time: 600, text: 'Validating structural user integrity...' },
                        { time: 1200, text: 'Finalizing secure account construction...' }
                    ];

                    steps.forEach(step => {
                        setTimeout(() => {
                            statusText.textContent = step.text;
                        }, step.time);
                    });

                    // Animate progress bar fill smoothly
                    let startTime = null;
                    function animateProgress(timestamp) {
                        if (!startTime) startTime = timestamp;
                        const progress = timestamp - startTime;
                        const percent = Math.min((progress / duration) * 100, 100);
                        progressBarFill.style.width = percent + '%';

                        if (progress < duration) {
                            requestAnimationFrame(animateProgress);
                        } else {
                            // Time reached, submit the form programmatically
                            registerForm.submit();
                        }
                    }
                    requestAnimationFrame(animateProgress);
                });
            }
        });
    </script>
</body>
</html>
