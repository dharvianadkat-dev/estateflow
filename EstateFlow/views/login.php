<?php
session_start();

// Handle consolidated logout action
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_unset();
    session_destroy();
    header("Location: ../index.php");
    exit;
}

// Redirect already logged-in users to their respective dashboards
if (isset($_SESSION['user_id'])) {
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'builder') {
        header("Location: builder_dashboard.php");
    } else {
        header("Location: dashboard.php");
    }
    exit;
}

require_once __DIR__ . '/../config/database.php';

// Dynamic DB check to ensure users table exists
$conn->query("
    CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        name VARCHAR(100) NOT NULL,
        role VARCHAR(50) NOT NULL DEFAULT 'admin',
        builder_id INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB;
");

// Check if any admin user exists. If not, seed default admin/admin123
$res = $conn->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
if ($res && $res->num_rows === 0) {
    $default_user = 'admin';
    $default_pass = password_hash('admin123', PASSWORD_BCRYPT);
    $default_name = 'System Administrator';
    $default_role = 'admin';
    $stmt = $conn->prepare("INSERT INTO users (username, password, name, role) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $default_user, $default_pass, $default_name, $default_role);
    $stmt->execute();
    $stmt->close();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username && $password) {
        $stmt = $conn->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $user_res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user_res && password_verify($password, $user_res['password'])) {
            $_SESSION['user_id'] = $user_res['id'];
            $_SESSION['username'] = $user_res['username'];
            $_SESSION['name'] = $user_res['name'];
            $_SESSION['role'] = $user_res['role'] ?? 'admin';
            $_SESSION['builder_id'] = $user_res['builder_id'] ?? null;
            $_SESSION['last_activity'] = time();

            if ($_SESSION['role'] === 'builder') {
                header("Location: builder_dashboard.php");
            } else {
                header("Location: dashboard.php");
            }
            exit;
        } else {
            $error = "Invalid username or password.";
        }
    } else {
        $error = "Please fill in all fields.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Estate Flow</title>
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

        .login-card {
            width: 100%;
            max-width: 420px;
            padding: 2.5rem;
            animation: cardFadeIn 0.5s ease;
        }

        @keyframes cardFadeIn {
            from {
                opacity: 0;
                transform: translateY(15px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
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
            <div class="preloader-subtitle" id="preloader-status">Establishing secure connection...</div>
            <div class="preloader-bar-bg">
                <div class="preloader-bar-fill" id="preloader-bar"></div>
            </div>
        </div>
    </div>

    <div class="glass-panel login-card">
        <div style="text-align: center; margin-bottom: 2rem;">
            <h2
                style="font-size: 1.75rem; color: var(--accent); margin-bottom: 0.5rem; font-family: var(--font-heading);">
                ESTATEFLOW</h2>
            <p style="font-size: 0.9rem; color: var(--text-secondary);">Enterprise Portal Security Gate</p>
        </div>

        <?php if (isset($_GET['success']) && $_GET['success'] === 'registered'): ?>
            <div
                style="background: var(--success-bg); border: 1px solid rgba(16, 185, 129, 0.2); padding: 0.85rem 1.25rem; border-radius: var(--radius-sm); color: var(--success); margin-bottom: 1.5rem; font-size: 0.9rem; text-align: center;">
                Registration successful! Please sign in.
            </div>
        <?php endif; ?>



        <?php if ($error): ?>
            <div
                style="background: var(--danger-bg); border: 1px solid rgba(239, 68, 68, 0.2); padding: 0.85rem 1.25rem; border-radius: var(--radius-sm); color: #ef4444; margin-bottom: 1.5rem; font-size: 0.9rem; text-align: center;">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST" autocomplete="off" style="display: flex; flex-direction: column; gap: 1.25rem;">
            <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                <label for="username" style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">System
                    Username</label>
                <input type="text" id="username" name="username" class="form-control" placeholder="Enter Username" autocomplete="off" required value=""
                    autofocus>
            </div>

            <div class="form-group" style="display: flex; flex-direction: column; gap: 0.5rem;">
                <label for="password"
                    style="font-size: 0.9rem; font-weight: 500; color: var(--text-secondary);">Password</label>
                <div style="position: relative; display: flex; align-items: center; width: 100%;">
                    <input type="password" id="password" name="password" class="form-control" placeholder="Enter Password" autocomplete="new-password"
                        required value="" style="width: 100%; padding-right: 2.75rem;">
                    <button type="button" class="password-toggle-btn"
                        style="position: absolute; right: 0.75rem; background: none; border: none; cursor: pointer; color: var(--text-secondary); display: flex; align-items: center; justify-content: center; padding: 0.25rem;">
                        <svg class="eye-icon" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary"
                style="padding: 0.75rem; font-weight: 600; font-size: 1rem; width: 100%; margin-top: 0.5rem; justify-content: center; text-align: center; border: none; cursor: pointer; border-radius: var(--radius-sm);">
                Sign In to System
            </button>
        </form>

        <div style="margin-top: 2rem; text-align: center; font-size: 0.8rem; color: var(--text-muted);">
    
            <div style="margin-top: 1rem; font-size: 0.9rem;">
                Don't have an account? <a href="register.php" style="color: var(--accent); font-weight: 500;">Register
                    Here</a>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const usernameInput = document.getElementById('username');
            const passwordInput = document.getElementById('password');

            const clearFields = () => {
                if (usernameInput) usernameInput.value = '';
                if (passwordInput) passwordInput.value = '';
            };
            clearFields();
            setTimeout(clearFields, 100);

            const toggleBtn = passwordInput ? passwordInput.nextElementSibling : null;

            if (toggleBtn) {
                toggleBtn.addEventListener('click', () => {
                    if (passwordInput.type === 'password') {
                        passwordInput.type = 'text';
                        toggleBtn.style.color = 'var(--accent)';
                    } else {
                        passwordInput.type = 'password';
                        toggleBtn.style.color = 'var(--text-secondary)';
                    }
                });
            }

            // Form submission preloader interceptor
            const loginForm = document.querySelector('form');
            const preloaderOverlay = document.getElementById('preloader-overlay');
            const statusText = document.getElementById('preloader-status');
            const progressBarFill = document.getElementById('preloader-bar');

            if (loginForm && preloaderOverlay) {
                loginForm.addEventListener('submit', (e) => {
                    // Check standard form validation
                    if (!loginForm.checkValidity()) {
                        return; // Let the browser handle standard validation styling
                    }

                    // Prevent immediate submit
                    e.preventDefault();

                    // Activate overlay
                    preloaderOverlay.classList.add('active');

                    // Animation & Status timing
                    const duration = 1800; // 1.8 seconds
                    const steps = [
                        { time: 0, text: 'Establishing secure connection...' },
                        { time: 600, text: 'Authenticating credentials...' },
                        { time: 1200, text: 'Opening dashboard gateway...' }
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
                            loginForm.submit();
                        }
                    }
                    requestAnimationFrame(animateProgress);
                });
            }
        });
    </script>
</body>

</html>