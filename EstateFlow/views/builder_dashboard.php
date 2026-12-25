<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Prevent browser caching to ensure back button doesn't reveal session data after logout
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 26 Jul 1997 05:00:00 GMT");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    header("Location: dashboard.php");
    exit;
}

require_once __DIR__ . '/../config/database.php';

// Active Tab Selection (default: overview)
$active_tab = $_GET['tab'] ?? 'overview';
$allowed_tabs = ['overview', 'projects', 'properties', 'bookings', 'gallery', 'profile'];
if (!in_array($active_tab, $allowed_tabs)) {
    $active_tab = 'overview';
}

// Resolve User ID & Builder ID from session or matching user record
$user_id = (int) ($_SESSION['user_id'] ?? 0);
$builder_id = (int) ($_SESSION['builder_id'] ?? 0);
if ($builder_id === 0 && $user_id > 0) {
    $res = $conn->query("SELECT id FROM builders WHERE user_id = $user_id LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) {
        $builder_id = (int) $row['id'];
    }
}
if ($builder_id === 0) {
    $res = $conn->query("SELECT id FROM builders ORDER BY id ASC LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) {
        $builder_id = (int) $row['id'];
    }
}

// Fetch logged-in Builder company info
$builder_info = null;
$stmt_b = $conn->prepare("SELECT * FROM builders WHERE id = ?");
if ($stmt_b) {
    $stmt_b->bind_param("i", $builder_id);
    $stmt_b->execute();
    $builder_info = $stmt_b->get_result()->fetch_assoc();
    $stmt_b->close();
}

$company_name = $builder_info['company_name'] ?? ($builder_info['name'] ?? ($_SESSION['name'] ?? 'Builder Partner'));

$success_msg = '';
$error_msg = '';

// Handle POST Project Progress Update & Gallery Uploads
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = $_POST['action'] ?? '';

    // 0. ADD NEW PROJECT
    if ($action === 'create_project') {
        $p_name = trim($_POST['name'] ?? '');
        $p_location = trim($_POST['location'] ?? '');
        $p_start_date = trim($_POST['start_date'] ?? date('Y-m-d'));
        $p_comp_date = trim($_POST['expected_completion_date'] ?? date('Y-m-d', strtotime('+2 years')));
        $p_status = trim($_POST['status'] ?? 'Planning');
        $p_image_url = trim($_POST['image_url'] ?? '');

        if (empty($p_image_url)) {
            $p_image_url = 'https://images.unsplash.com/photo-1545324418-cc1a3fa10c00?auto=format&fit=crop&w=800&q=80';
        }

        if (empty($p_name) || empty($p_location)) {
            $error_msg = "Please fill in all required fields (Project Scheme Name and Location).";
        } elseif ($builder_id <= 0) {
            $error_msg = "No valid builder profile found for your account.";
        } else {
            $stmt_cp = $conn->prepare("INSERT INTO projects (name, builder_id, user_id, location, start_date, expected_completion_date, status, progress, image_url) VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)");
            if ($stmt_cp) {
                $stmt_cp->bind_param("siisssss", $p_name, $builder_id, $user_id, $p_location, $p_start_date, $p_comp_date, $p_status, $p_image_url);
                if ($stmt_cp->execute()) {
                    $success_msg = "New Project '" . htmlspecialchars($p_name) . "' created successfully!";
                    $active_tab = 'projects';
                } else {
                    $error_msg = "Error creating project: " . $conn->error;
                }
                $stmt_cp->close();
            } else {
                $error_msg = "Database query preparation error: " . $conn->error;
            }
        }
    }

    // 1. EDIT & UPDATE FULL PROJECT DETAILS (Name, Location, Dates, Status, Progress, Cover Photo)
    if ($action === 'update_project' || $action === 'edit_project') {
        $project_id = intval($_POST['project_id'] ?? 0);
        $p_name = trim($_POST['name'] ?? '');
        $p_location = trim($_POST['location'] ?? '');
        $p_start_date = trim($_POST['start_date'] ?? '');
        $p_comp_date = trim($_POST['expected_completion_date'] ?? '');
        $status = trim($_POST['status'] ?? 'Ongoing');
        $progress = intval($_POST['progress'] ?? 0);
        $description = trim($_POST['description'] ?? '');
        $image_url = trim($_POST['image_url'] ?? '');

        $progress = max(0, min(100, $progress));

        // Handle Image File Upload if uploaded
        if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = __DIR__ . '/../assets/uploads/projects/';
            if (!is_dir($upload_dir)) {
                @mkdir($upload_dir, 0777, true);
            }
            $file_ext = strtolower(pathinfo($_FILES['image_file']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            if (in_array($file_ext, $allowed)) {
                $new_filename = 'proj_' . time() . '_' . rand(1000, 9999) . '.' . $file_ext;
                if (@move_uploaded_file($_FILES['image_file']['tmp_name'], $upload_dir . $new_filename)) {
                    $image_url = '../assets/uploads/projects/' . $new_filename;
                }
            }
        }

        if ($project_id > 0) {
            // Verify project belongs to logged-in builder
            $check_stmt = $conn->prepare("SELECT * FROM projects WHERE id = ? AND (builder_id = ? OR user_id = ?)");
            $check_stmt->bind_param("iii", $project_id, $builder_id, $user_id);
            $check_stmt->execute();
            $proj = $check_stmt->get_result()->fetch_assoc();
            $check_stmt->close();

            if ($proj) {
                // If fields are empty, preserve existing project values
                if (empty($p_name)) $p_name = $proj['name'];
                if (empty($p_location)) $p_location = $proj['location'];
                if (empty($p_start_date)) $p_start_date = $proj['start_date'];
                if (empty($p_comp_date)) $p_comp_date = $proj['expected_completion_date'];
                if (empty($image_url)) $image_url = $proj['image_url'];

                $up_stmt = $conn->prepare("UPDATE projects SET name = ?, location = ?, start_date = ?, expected_completion_date = ?, status = ?, progress = ?, project_update = ?, image_url = ? WHERE id = ?");
                $up_stmt->bind_param("sssssissi", $p_name, $p_location, $p_start_date, $p_comp_date, $status, $progress, $description, $image_url, $project_id);
                $up_stmt->execute();
                $up_stmt->close();

                // Insert into project_updates history
                $hist_stmt = $conn->prepare("INSERT INTO project_updates (project_id, builder_id, status, progress, description, image_url) VALUES (?, ?, ?, ?, ?, ?)");
                $hist_stmt->bind_param("iisiss", $project_id, $builder_id, $status, $progress, $description, $image_url);
                $hist_stmt->execute();
                $hist_stmt->close();

                $success_msg = "Project Scheme '" . htmlspecialchars($p_name) . "' updated successfully!";
                $active_tab = 'projects';
            } else {
                $error_msg = "Unauthorized action: project does not belong to your assigned builder account.";
            }
        } else {
            $error_msg = "Please select a valid project.";
        }
    }

    // 1.1 DELETE PROJECT SCHEME
    if ($action === 'delete_project') {
        $del_p_id = intval($_POST['project_id'] ?? 0);
        if ($del_p_id > 0) {
            $del_stmt = $conn->prepare("DELETE FROM projects WHERE id = ? AND (builder_id = ? OR user_id = ?)");
            $del_stmt->bind_param("iii", $del_p_id, $builder_id, $user_id);
            if ($del_stmt->execute()) {
                $success_msg = "Project scheme removed successfully.";
                $active_tab = 'projects';
            }
            $del_stmt->close();
        }
    }

    // 1.5 ADD NEW PROPERTY UNIT WITH IMAGE & FLOOR PLAN
    if ($action === 'create_property') {
        $p_project_id = intval($_POST['project_id'] ?? 0);
        $p_number = trim($_POST['property_number'] ?? '');
        $p_type = trim($_POST['property_type'] ?? 'Flat');
        $p_area = floatval($_POST['area'] ?? 0);
        $p_price = floatval($_POST['price'] ?? 0);
        $p_availability = trim($_POST['availability'] ?? 'Available');
        $p_image_url = trim($_POST['image_url'] ?? '');
        $p_floor_plan_url = trim($_POST['floor_plan_url'] ?? '');

        if ($p_project_id <= 0 || empty($p_number) || empty($p_type)) {
            $error_msg = "Please fill in all required fields (Project, Property Unit #, and Type).";
            $active_tab = 'properties';
        } elseif ($p_area <= 0 || $p_price <= 0) {
            $error_msg = "Super Built-up Area and Price cost must be greater than zero.";
            $active_tab = 'properties';
        } else {
            // Handle Property Image File Upload if uploaded
            if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = __DIR__ . '/../assets/uploads/properties/';
                if (!is_dir($upload_dir)) {
                    @mkdir($upload_dir, 0777, true);
                }
                $file_ext = strtolower(pathinfo($_FILES['image_file']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                if (in_array($file_ext, $allowed)) {
                    $new_filename = 'prop_' . time() . '_' . rand(1000, 9999) . '.' . $file_ext;
                    if (@move_uploaded_file($_FILES['image_file']['tmp_name'], $upload_dir . $new_filename)) {
                        $p_image_url = '../assets/uploads/properties/' . $new_filename;
                    }
                }
            }

            // Handle Floor Plan File Upload if uploaded
            if (isset($_FILES['floor_plan_file']) && $_FILES['floor_plan_file']['error'] === UPLOAD_ERR_OK) {
                $upload_dir_fp = __DIR__ . '/../assets/uploads/floorplans/';
                if (!is_dir($upload_dir_fp)) {
                    @mkdir($upload_dir_fp, 0777, true);
                }
                $file_ext_fp = strtolower(pathinfo($_FILES['floor_plan_file']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                if (in_array($file_ext_fp, $allowed)) {
                    $new_filename_fp = 'fp_' . time() . '_' . rand(1000, 9999) . '.' . $file_ext_fp;
                    if (@move_uploaded_file($_FILES['floor_plan_file']['tmp_name'], $upload_dir_fp . $new_filename_fp)) {
                        $p_floor_plan_url = '../assets/uploads/floorplans/' . $new_filename_fp;
                    }
                }
            }

            // Default fallback sample high-res images if left empty
            if (empty($p_image_url)) {
                $p_image_url = 'https://images.unsplash.com/photo-1600596542815-ffad4c1539a9?auto=format&fit=crop&w=800&q=80';
            }
            if (empty($p_floor_plan_url)) {
                $p_floor_plan_url = 'https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=800&q=80';
            }

            // Check duplicate property number in the same project
            $stmt_chk = $conn->prepare("SELECT id FROM properties WHERE property_number = ? AND project_id = ?");
            if ($stmt_chk) {
                $stmt_chk->bind_param("si", $p_number, $p_project_id);
                $stmt_chk->execute();
                if ($stmt_chk->get_result()->num_rows > 0) {
                    $error_msg = "Property Unit Number '" . htmlspecialchars($p_number) . "' already exists in the selected project.";
                    $active_tab = 'properties';
                } else {
                    $stmt_ins = $conn->prepare("INSERT INTO properties (project_id, property_number, property_type, area, price, availability, image_url, floor_plan_url, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    if ($stmt_ins) {
                        $stmt_ins->bind_param("issddsssi", $p_project_id, $p_number, $p_type, $p_area, $p_price, $p_availability, $p_image_url, $p_floor_plan_url, $user_id);
                        if ($stmt_ins->execute()) {
                            $success_msg = "Property Unit '" . htmlspecialchars($p_number) . "' added successfully with image & floor plan!";
                            $active_tab = 'properties';
                        } else {
                            $error_msg = "Error creating property unit: " . $conn->error;
                            $active_tab = 'properties';
                        }
                        $stmt_ins->close();
                    }
                }
                $stmt_chk->close();
            }
        }
    }

    // 1.6 DELETE PROPERTY UNIT
    if ($action === 'delete_property') {
        $del_prop_id = intval($_POST['property_id'] ?? 0);
        if ($del_prop_id > 0) {
            $stmt_del_p = $conn->prepare("DELETE FROM properties WHERE id = ?");
            if ($stmt_del_p) {
                $stmt_del_p->bind_param("i", $del_prop_id);
                if ($stmt_del_p->execute()) {
                    $success_msg = "Property unit removed successfully.";
                    $active_tab = 'properties';
                }
                $stmt_del_p->close();
            }
        }
    }

    // 2. ADD PROJECT GALLERY IMAGE
    if ($action === 'add_gallery') {
        $project_id = intval($_POST['project_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? 'Site Photo');
        $image_url_input = trim($_POST['image_url'] ?? '');
        $saved_image_path = '';

        if ($project_id <= 0 || empty($title)) {
            $error_msg = "Please select a project and enter an image title.";
        } else {
            // Handle Direct File Upload if present
            if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
                $tmp_name = $_FILES['image_file']['tmp_name'];
                $original_name = basename($_FILES['image_file']['name']);
                $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
                $allowed_exts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

                if (in_array($ext, $allowed_exts)) {
                    $new_filename = 'gallery_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
                    $upload_dir = __DIR__ . '/../assets/uploads/gallery/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    $target_file = $upload_dir . $new_filename;
                    if (move_uploaded_file($tmp_name, $target_file)) {
                        $saved_image_path = '../assets/uploads/gallery/' . $new_filename;
                    }
                } else {
                    $error_msg = "Invalid image file type. Allowed formats: JPG, PNG, WEBP, GIF.";
                }
            }

            // Fallback to Image URL if no file uploaded
            if (empty($saved_image_path) && !empty($image_url_input)) {
                $saved_image_path = $image_url_input;
            }

            if (!empty($saved_image_path)) {
                // Check project ownership
                $check_stmt = $conn->prepare("SELECT id FROM projects WHERE id = ? AND builder_id = ?");
                $check_stmt->bind_param("ii", $project_id, $builder_id);
                $check_stmt->execute();
                $valid_proj = $check_stmt->get_result()->fetch_assoc();
                $check_stmt->close();

                if ($valid_proj) {
                    $g_stmt = $conn->prepare("INSERT INTO project_gallery (project_id, builder_id, title, category, image_path) VALUES (?, ?, ?, ?, ?)");
                    $g_stmt->bind_param("iisss", $project_id, $builder_id, $title, $category, $saved_image_path);
                    $g_stmt->execute();
                    $g_stmt->close();

                    $success_msg = "New image '" . htmlspecialchars($title) . "' uploaded successfully to project gallery!";
                    $active_tab = 'gallery';
                } else {
                    $error_msg = "Unauthorized: Project does not belong to your builder account.";
                }
            } elseif (empty($error_msg)) {
                $error_msg = "Please upload an image file or provide an image URL link.";
            }
        }
    }

    // 3. DELETE GALLERY IMAGE
    if ($action === 'delete_gallery') {
        $image_id = intval($_POST['image_id'] ?? 0);
        if ($image_id > 0) {
            $del_stmt = $conn->prepare("DELETE FROM project_gallery WHERE id = ? AND builder_id = ?");
            $del_stmt->bind_param("ii", $image_id, $builder_id);
            if ($del_stmt->execute()) {
                $success_msg = "Image removed from project gallery.";
                $active_tab = 'gallery';
            }
            $del_stmt->close();
        }
    }

    // 4. UPDATE BUILDER PROFILE DETAILS
    if ($action === 'update_profile') {
        $comp_name = trim($_POST['company_name'] ?? '');
        $rep_name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if (!empty($comp_name) && !empty($rep_name) && !empty($email)) {
            if ($builder_id > 0) {
                $up_b = $conn->prepare("UPDATE builders SET company_name = ?, name = ?, email = ?, phone = ?, address = ? WHERE id = ?");
                $up_b->bind_param("sssssi", $comp_name, $rep_name, $email, $phone, $address, $builder_id);
                $up_b->execute();
                $up_b->close();

                // Update linked user display name
                $user_id = (int)$_SESSION['user_id'];
                $up_u = $conn->prepare("UPDATE users SET name = ? WHERE id = ?");
                $up_u->bind_param("si", $rep_name, $user_id);
                $up_u->execute();
                $up_u->close();

                $_SESSION['name'] = $rep_name;

                // Re-fetch updated builder info
                $stmt_b = $conn->prepare("SELECT * FROM builders WHERE id = ?");
                $stmt_b->bind_param("i", $builder_id);
                $stmt_b->execute();
                $builder_info = $stmt_b->get_result()->fetch_assoc();
                $stmt_b->close();

                $company_name = $builder_info['company_name'] ?? $rep_name;
                $success_msg = "Builder profile & company details updated successfully!";
                $active_tab = 'profile';
            }
        } else {
            $error_msg = "Please fill in all required profile fields.";
            $active_tab = 'profile';
        }
    }
}

// 1. Fetch Assigned Projects (Backend Filtered)
$my_projects = [];
$p_res = $conn->query("SELECT * FROM projects WHERE builder_id = $builder_id OR user_id = $user_id ORDER BY name ASC");
if ($p_res) {
    while ($row = $p_res->fetch_assoc()) {
        $my_projects[] = $row;
    }
    $p_res->free();
}

// 2. Fetch Assigned Properties (Backend Filtered)
$my_properties = [];
$prop_res = $conn->query("
    SELECT p.*, pr.name as project_name 
    FROM properties p 
    JOIN projects pr ON p.project_id = pr.id 
    WHERE pr.builder_id = $builder_id OR pr.user_id = $user_id OR p.user_id = $user_id
    ORDER BY p.property_number ASC
");
if ($prop_res) {
    while ($row = $prop_res->fetch_assoc()) {
        $my_properties[] = $row;
    }
    $prop_res->free();
}

// 3. Fetch Related Bookings (Backend Filtered)
$my_bookings = [];
$bk_res = $conn->query("
    SELECT b.*, p.property_number, p.property_type, pr.name as project_name 
    FROM bookings b 
    JOIN properties p ON b.property_id = p.id 
    JOIN projects pr ON p.project_id = pr.id 
    WHERE pr.builder_id = $builder_id OR pr.user_id = $user_id OR b.user_id = $user_id
    ORDER BY b.booking_date DESC
");
if ($bk_res) {
    while ($row = $bk_res->fetch_assoc()) {
        $my_bookings[] = $row;
    }
    $bk_res->free();
}

// 4. Fetch Project Update History
$update_history = [];
$hist_res = $conn->query("
    SELECT pu.*, pr.name as project_name 
    FROM project_updates pu 
    JOIN projects pr ON pu.project_id = pr.id 
    WHERE pu.builder_id = $builder_id OR pu.builder_id IN (SELECT id FROM builders WHERE user_id = $user_id)
    ORDER BY pu.created_at DESC
");
if ($hist_res) {
    while ($row = $hist_res->fetch_assoc()) {
        $update_history[] = $row;
    }
    $hist_res->free();
}

// 5. Fetch Builder's Project Media Gallery Images
$my_gallery_images = [];
$gal_res = $conn->query("
    SELECT g.*, pr.name as project_name 
    FROM project_gallery g 
    JOIN projects pr ON g.project_id = pr.id 
    WHERE g.builder_id = $builder_id OR g.builder_id IN (SELECT id FROM builders WHERE user_id = $user_id)
    ORDER BY g.created_at DESC
");
if ($gal_res) {
    while ($row = $gal_res->fetch_assoc()) {
        $my_gallery_images[] = $row;
    }
    $gal_res->free();
}

// 5. Calculate Metrics Counts
$projects_count = count($my_projects);
$properties_count = count($my_properties);
$available_count = 0;
$booked_count = 0;
foreach ($my_properties as $prop) {
    if ($prop['availability'] === 'Available')
        $available_count++;
    if ($prop['availability'] === 'Booked')
        $booked_count++;
}

// 6. Compile Dynamic Recent Activity List
$recent_activities = [];
foreach ($update_history as $uh) {
    $recent_activities[] = [
        'type' => 'project_update',
        'title' => 'Project Progress Updated',
        'desc' => "Updated '" . htmlspecialchars($uh['project_name']) . "' to " . $uh['progress'] . "% progress (" . htmlspecialchars($uh['status']) . "). Note: " . htmlspecialchars($uh['description'] ?: 'N/A'),
        'date' => $uh['created_at'],
        'icon_type' => 'info'
    ];
}
foreach ($my_bookings as $mb) {
    $recent_activities[] = [
        'type' => 'booking',
        'title' => 'Property Booked',
        'desc' => "Customer '" . htmlspecialchars($mb['customer_name']) . "' booked property " . htmlspecialchars($mb['property_number']) . " in '" . htmlspecialchars($mb['project_name']) . "' for ₹" . number_format($mb['booking_amount'], 2),
        'date' => $mb['booking_date'],
        'icon_type' => 'success'
    ];
}

usort($recent_activities, function ($a, $b) {
    return strtotime($b['date']) - strtotime($a['date']);
});
$recent_activities = array_slice($recent_activities, 0, 8);

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Alerts Panel -->
<?php if ($success_msg): ?>
    <div
        style="background: var(--success-bg); border: 1px solid rgba(16, 185, 129, 0.2); padding: 0.85rem 1.25rem; border-radius: var(--radius-sm); color: #10b981; margin-bottom: 1.5rem; font-size: 0.9rem;">
        <?php echo $success_msg; ?>
    </div>
<?php endif; ?>
<?php if ($error_msg): ?>
    <div
        style="background: var(--danger-bg); border: 1px solid rgba(239, 68, 68, 0.2); padding: 0.85rem 1.25rem; border-radius: var(--radius-sm); color: #ef4444; margin-bottom: 1.5rem; font-size: 0.9rem;">
        <?php echo $error_msg; ?>
    </div>
<?php endif; ?>

<!-- TAB 1: OVERVIEW -->
<?php if ($active_tab === 'overview'): ?>
    <div class="page-title-area">
        <div>
            <h1 style="font-size: 2rem; margin-bottom: 0.25rem;">Welcome, <?php echo htmlspecialchars($company_name); ?>
            </h1>
            <p>Builder Partner Portal â€¢ Monitor assigned development projects, property availability, updates, and
                customer bookings.</p>
        </div>
    </div>

    <!-- Summary Cards Grid -->
    <div class="metrics-grid">
        <a href="builder_dashboard.php?tab=projects" style="text-decoration: none; color: inherit;">
            <div class="metric-card glass-panel info" style="cursor: pointer;">
                <div class="metric-header">
                    <span class="metric-title">My Projects</span>
                    <div class="metric-icon">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                        </svg>
                    </div>
                </div>
                <div class="metric-value"><?php echo number_format($projects_count); ?></div>
                <div class="metric-footer">Assigned Projects</div>
            </div>
        </a>

        <a href="builder_dashboard.php?tab=bookings" style="text-decoration: none; color: inherit;">
            <div class="metric-card glass-panel warning" style="cursor: pointer;">
                <div class="metric-header">
                    <span class="metric-title">Booked Properties</span>
                    <div class="metric-icon">
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        </svg>
                    </div>
                </div>
                <div class="metric-value"><?php echo number_format($booked_count); ?></div>
                <div class="metric-footer">Reserved Units</div>
            </div>
        </a>
    </div>

    <!-- Recent Activity -->
    <div class="glass-panel" style="padding: 2rem; margin-top: 1.5rem;">
        <div style="margin-bottom: 1.5rem;">
            <h2 style="font-size: 1.35rem; font-family: var(--font-heading);">Recent Activity</h2>
            <p style="font-size: 0.85rem; color: var(--text-secondary);">Real-time log of updates, bookings, and milestones
                for your builder operations.</p>
        </div>

        <?php if (empty($recent_activities)): ?>
            <div style="text-align: center; color: var(--text-muted); padding: 3rem 0;">No recent activity logged.</div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 1rem;">
                <?php foreach ($recent_activities as $act): ?>
                    <div
                        style="display: flex; gap: 1rem; align-items: flex-start; padding: 1rem; background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-glass); border-radius: var(--radius-sm);">
                        <div
                            style="width: 36px; height: 36px; border-radius: 50%; background: <?php echo $act['icon_type'] === 'success' ? 'rgba(16, 185, 129, 0.15)' : 'rgba(59, 130, 246, 0.15)'; ?>; color: <?php echo $act['icon_type'] === 'success' ? '#10b981' : 'var(--accent)'; ?>; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <?php if ($act['icon_type'] === 'success'): ?>
                                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            <?php else: ?>
                                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                </svg>
                            <?php endif; ?>
                        </div>
                        <div style="flex-grow: 1;">
                            <div
                                style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.25rem;">
                                <strong
                                    style="color: var(--text-primary); font-size: 0.95rem;"><?php echo $act['title']; ?></strong>
                                <span style="font-size: 0.75rem; color: var(--text-muted);"><?php echo $act['date']; ?></span>
                            </div>
                            <div style="font-size: 0.85rem; color: var(--text-secondary);"><?php echo $act['desc']; ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- TAB 2: MY PROJECTS -->
<?php if ($active_tab === 'projects'): ?>
    <div class="page-title-area">
        <div>
            <h1 style="font-size: 2rem; margin-bottom: 0.25rem;">My Projects</h1>
            <p>Assigned housing and commercial schemes under <?php echo htmlspecialchars($company_name); ?></p>
        </div>
        <div>
            <button type="button" class="btn btn-primary" onclick="toggleAddProjectModal()" style="font-size: 0.85rem; padding: 0.55rem 1.1rem;">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.35rem;">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Add New Project</span>
            </button>
        </div>
    </div>

    <!-- ADD NEW PROJECT FORM PANEL -->
    <div id="add-project-form-panel" class="glass-panel" style="display: none; padding: 2rem; margin-bottom: 2rem; border: 1px solid var(--accent); animation: fadeIn 0.3s ease;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
            <h2 style="font-size: 1.25rem; font-family: var(--font-heading); color: var(--accent);">Register New Project Scheme</h2>
            <button type="button" onclick="toggleAddProjectModal()" style="background: none; border: none; color: var(--text-secondary); cursor: pointer; font-size: 1.5rem;">&times;</button>
        </div>

        <form action="builder_dashboard.php?tab=projects" method="POST" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.25rem;">
            <input type="hidden" name="action" value="create_project">

            <div class="form-group">
                <label for="p_name" style="font-weight: 500; font-size: 0.9rem;">Project Scheme Name *</label>
                <input type="text" id="p_name" name="name" class="form-control" placeholder="e.g. DFL Cyber Towers" required>
            </div>

            <div class="form-group">
                <label for="p_location" style="font-weight: 500; font-size: 0.9rem;">Location / Address *</label>
                <input type="text" id="p_location" name="location" class="form-control" placeholder="e.g. Sector 42, Golf Course Road, Gurugram" required>
            </div>

            <div class="form-group">
                <label for="p_start_date" style="font-weight: 500; font-size: 0.9rem;">Start Date *</label>
                <input type="date" id="p_start_date" name="start_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div class="form-group">
                <label for="p_comp_date" style="font-weight: 500; font-size: 0.9rem;">Expected Completion Date *</label>
                <input type="date" id="p_comp_date" name="expected_completion_date" class="form-control" value="<?php echo date('Y-m-d', strtotime('+2 years')); ?>" required>
            </div>

            <div class="form-group">
                <label for="p_status" style="font-weight: 500; font-size: 0.9rem;">Initial Development Status</label>
                <select id="p_status" name="status" class="form-control">
                    <option value="Planning">Planning Phase</option>
                    <option value="Ongoing" selected>Ongoing Construction</option>
                    <option value="Completed">Completed Handover</option>
                </select>
            </div>

            <div class="form-group">
                <label for="p_image_url" style="font-weight: 500; font-size: 0.9rem;">Project Cover Image URL (Optional)</label>
                <input type="url" id="p_image_url" name="image_url" class="form-control" placeholder="https://images.unsplash.com/...">
            </div>

            <div style="grid-column: 1 / -1; display: flex; gap: 1rem; margin-top: 0.5rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.75rem;">Create Project</button>
                <button type="button" class="btn btn-secondary" onclick="toggleAddProjectModal()" style="padding: 0.75rem 1.5rem;">Cancel</button>
            </div>
        </form>
    </div>

    <!-- EDIT PROJECT FORM PANEL (TOP FULL-WIDTH) -->
    <div id="edit-project-form-panel" class="glass-panel" style="display: none; padding: 2rem; margin-bottom: 2rem; border: 1px solid var(--accent); animation: fadeIn 0.3s ease;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
            <h2 style="font-size: 1.25rem; font-family: var(--font-heading); color: var(--accent);">✏️ Edit Project Scheme Details & Construction Progress</h2>
            <button type="button" onclick="closeEditProjectPanel()" style="background: none; border: none; color: var(--text-secondary); cursor: pointer; font-size: 1.5rem;">&times;</button>
        </div>

        <form action="builder_dashboard.php?tab=projects" method="POST" enctype="multipart/form-data" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.25rem;">
            <input type="hidden" name="action" value="edit_project">
            <input type="hidden" id="edit_proj_id" name="project_id" value="">

            <div class="form-group">
                <label for="edit_proj_name" style="font-weight: 500; font-size: 0.9rem;">Project Scheme Name *</label>
                <input type="text" id="edit_proj_name" name="name" class="form-control" required>
            </div>

            <div class="form-group">
                <label for="edit_proj_location" style="font-weight: 500; font-size: 0.9rem;">Location / Address *</label>
                <input type="text" id="edit_proj_location" name="location" class="form-control" required>
            </div>

            <div class="form-group">
                <label for="edit_proj_start_date" style="font-weight: 500; font-size: 0.9rem;">Start Date *</label>
                <input type="date" id="edit_proj_start_date" name="start_date" class="form-control" required>
            </div>

            <div class="form-group">
                <label for="edit_proj_comp_date" style="font-weight: 500; font-size: 0.9rem;">Expected Completion Date *</label>
                <input type="date" id="edit_proj_comp_date" name="expected_completion_date" class="form-control" required>
            </div>

            <div class="form-group">
                <label for="edit_proj_status" style="font-weight: 500; font-size: 0.9rem;">Development Status</label>
                <select id="edit_proj_status" name="status" class="form-control">
                    <option value="Planning">Planning Phase</option>
                    <option value="Ongoing">Ongoing Construction</option>
                    <option value="Completed">Completed Handover</option>
                </select>
            </div>

            <div class="form-group">
                <label for="edit_proj_progress" style="font-weight: 500; font-size: 0.9rem;">Construction Progress (%)</label>
                <input type="number" id="edit_proj_progress" name="progress" min="0" max="100" class="form-control" placeholder="0 to 100">
            </div>

            <div class="form-group" style="grid-column: 1 / -1;">
                <label for="edit_proj_desc" style="font-weight: 500; font-size: 0.9rem;">Latest Construction Note / Update</label>
                <textarea id="edit_proj_desc" name="description" class="form-control" rows="2" placeholder="e.g. Foundation & basement slab casting finished..."></textarea>
            </div>

            <div class="form-group" style="grid-column: 1 / -1;">
                <label style="font-weight: 600; font-size: 0.95rem; color: var(--accent); display: block; margin-bottom: 0.5rem;">📷 Project Cover Photo (File Upload OR Image Link)</label>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem;">
                    <div>
                        <label for="edit_proj_image_file" style="font-size: 0.8rem; color: var(--text-secondary); display: block; margin-bottom: 0.25rem;">Upload New Image File (JPG, PNG, WebP):</label>
                        <input type="file" id="edit_proj_image_file" name="image_file" accept="image/*" class="form-control" style="padding: 0.4rem;">
                    </div>
                    <div>
                        <label for="edit_proj_image_url" style="font-size: 0.8rem; color: var(--text-secondary); display: block; margin-bottom: 0.25rem;">OR Paste Direct Image URL Link:</label>
                        <input type="url" id="edit_proj_image_url" name="image_url" class="form-control" placeholder="https://images.unsplash.com/...">
                    </div>
                </div>
            </div>

            <div style="grid-column: 1 / -1; display: flex; gap: 1rem; margin-top: 0.5rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.75rem; font-weight: 600;">
                    💾 Save Project Changes
                </button>
                <button type="button" class="btn btn-secondary" onclick="closeEditProjectPanel()" style="padding: 0.75rem 1.5rem;">Cancel</button>
            </div>
        </form>
    </div>

    <script>
        function toggleAddProjectModal() {
            const panel = document.getElementById('add-project-form-panel');
            if (panel) {
                panel.style.display = (panel.style.display === 'none' || panel.style.display === '') ? 'block' : 'none';
                if (panel.style.display === 'block') {
                    panel.scrollIntoView({ behavior: 'smooth' });
                }
            }
        }
    </script>

    <div class="glass-panel" style="padding: 2rem;">
        <?php if (empty($my_projects)): ?>
            <div style="text-align: center; color: var(--text-muted); padding: 3rem 0;">No projects currently assigned to your
                builder account.</div>
        <?php else: ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 1.5rem;">
                <?php foreach ($my_projects as $proj): ?>
                    <?php
                    $status = $proj['status'];
                    $progress = intval($proj['progress']);
                    $badge = 'badge-info';
                    if ($status === 'Completed')
                        $badge = 'badge-success';
                    if ($status === 'Ongoing')
                        $badge = 'badge-warning';
                    $proj_img = !empty($proj['image_url']) ? $proj['image_url'] : 'https://images.unsplash.com/photo-1545324418-cc1a3fa10c00?auto=format&fit=crop&w=800&q=80';
                    ?>
                    <div class="glass-panel"
                        style="overflow: hidden; border: 1px solid var(--border-glass); background: rgba(255, 255, 255, 0.02); display: flex; flex-direction: column; justify-content: space-between; border-radius: var(--radius-md);">
                        <div style="position: relative; height: 180px; width: 100%; overflow: hidden; background: #111;">
                            <img src="<?php echo htmlspecialchars($proj_img); ?>"
                                alt="<?php echo htmlspecialchars($proj['name']); ?>"
                                style="width: 100%; height: 100%; object-fit: cover; transition: transform 0.4s ease;"
                                onmouseover="this.style.transform='scale(1.05)'" onmouseout="this.style.transform='scale(1)'">
                            <span class="badge <?php echo $badge; ?>"
                                style="position: absolute; top: 12px; right: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.4);"><?php echo htmlspecialchars($status); ?></span>
                            <div
                                style="position: absolute; bottom: 0; left: 0; right: 0; padding: 1rem; background: linear-gradient(0deg, rgba(15,23,42,0.95) 0%, rgba(15,23,42,0) 100%);">
                                <h3 style="font-size: 1.2rem; color: #fff; font-family: var(--font-heading); margin: 0;">
                                    <?php echo htmlspecialchars($proj['name']); ?>
                                </h3>
                                <div
                                    style="font-size: 0.8rem; color: var(--accent); margin-top: 0.2rem; display: flex; align-items: center; gap: 0.3rem;">
                                    <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                    <?php echo htmlspecialchars($proj['location']); ?>
                                </div>
                            </div>
                        </div>

                        <div style="padding: 1.25rem;">
                            <!-- Progress Bar Section -->
                            <div style="margin-bottom: 1.25rem;">
                                <div
                                    style="display: flex; justify-content: space-between; font-size: 0.85rem; margin-bottom: 0.35rem;">
                                    <span style="color: var(--text-secondary); font-weight: 500;">Construction Progress</span>
                                    <span style="color: var(--accent); font-weight: 700;"><?php echo $progress; ?>%</span>
                                </div>
                                <div
                                    style="width: 100%; height: 10px; background: rgba(255, 255, 255, 0.08); border-radius: 6px; overflow: hidden;">
                                    <div
                                        style="width: <?php echo $progress; ?>%; height: 100%; background: linear-gradient(90deg, #3b82f6, #8b5cf6); border-radius: 6px; transition: width 0.5s ease;">
                                    </div>
                                </div>
                                <div
                                    style="display: flex; justify-content: space-between; font-size: 0.7rem; color: var(--text-muted); margin-top: 0.25rem;">
                                    <span>Foundation</span>
                                    <span>Structure</span>
                                    <span>Finishing</span>
                                    <span>Handover</span>
                                </div>
                            </div>

                            <!-- Dates -->
                            <div
                                style="display: flex; gap: 1rem; font-size: 0.8rem; color: var(--text-secondary); background: rgba(0, 0, 0, 0.2); padding: 0.65rem 0.85rem; border-radius: var(--radius-sm); margin-bottom: 1rem;">
                                <div>
                                    <span
                                        style="display: block; font-size: 0.7rem; color: var(--text-muted); text-transform: uppercase;">Start
                                        Date</span>
                                    <strong
                                        style="color: var(--text-primary);"><?php echo htmlspecialchars($proj['start_date']); ?></strong>
                                </div>
                                <div style="border-left: 1px solid var(--border-glass); padding-left: 1rem;">
                                    <span
                                        style="display: block; font-size: 0.7rem; color: var(--text-muted); text-transform: uppercase;">Expected
                                        Completion</span>
                                    <strong
                                        style="color: var(--text-primary);"><?php echo htmlspecialchars($proj['expected_completion_date']); ?></strong>
                                </div>
                            </div>

                            <!-- Latest Update Note -->
                            <?php if (!empty($proj['project_update'])): ?>
                                <div
                                    style="font-size: 0.8rem; background: rgba(59, 130, 246, 0.08); border-left: 3px solid var(--accent); padding: 0.65rem 0.85rem; border-radius: 0 var(--radius-sm) var(--radius-sm) 0;">
                                    <strong style="color: var(--accent); display: block; margin-bottom: 0.15rem;">Latest Construction
                                        Update:</strong>
                                    <span
                                        style="color: var(--text-secondary);"><?php echo htmlspecialchars($proj['project_update']); ?></span>
                                </div>
                            <?php endif; ?>

                            <!-- Project Action Buttons: Edit & Delete -->
                            <div style="margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid var(--border-glass); display: flex; gap: 0.5rem;">
                                <button type="button" class="btn btn-secondary" onclick='openEditProjectModal(<?php echo htmlspecialchars(json_encode($proj), ENT_QUOTES, "UTF-8"); ?>)' style="flex: 1; justify-content: center; font-size: 0.8rem; padding: 0.5rem; gap: 0.35rem;">
                                    <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                    </svg>
                                    <span>Edit Project</span>
                                </button>
                                
                                <form action="builder_dashboard.php?tab=projects" method="POST" onsubmit="return confirm('Are you sure you want to delete this project scheme?');" style="margin: 0;">
                                    <input type="hidden" name="action" value="delete_project">
                                    <input type="hidden" name="project_id" value="<?php echo $proj['id']; ?>">
                                    <button type="submit" class="btn btn-danger" style="padding: 0.5rem 0.75rem; font-size: 0.8rem;" title="Delete Project">
                                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                        </svg>
                                    </button>
                                </form>
                            </div>
                        </div>

                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function toggleAddProjectModal() {
            closeEditProjectPanel();
            const panel = document.getElementById('add-project-form-panel');
            if (panel) {
                panel.style.display = (panel.style.display === 'none' || panel.style.display === '') ? 'block' : 'none';
                if (panel.style.display === 'block') {
                    panel.scrollIntoView({ behavior: 'smooth' });
                }
            }
        }

        function openEditProjectModal(project) {
            const addPanel = document.getElementById('add-project-form-panel');
            if (addPanel) addPanel.style.display = 'none';

            const panel = document.getElementById('edit-project-form-panel');
            if (panel) {
                document.getElementById('edit_proj_id').value = project.id || '';
                document.getElementById('edit_proj_name').value = project.name || '';
                document.getElementById('edit_proj_location').value = project.location || '';
                document.getElementById('edit_proj_start_date').value = project.start_date || '';
                document.getElementById('edit_proj_comp_date').value = project.expected_completion_date || '';
                document.getElementById('edit_proj_status').value = project.status || 'Ongoing';
                document.getElementById('edit_proj_progress').value = project.progress || 0;
                document.getElementById('edit_proj_desc').value = project.project_update || '';
                document.getElementById('edit_proj_image_url').value = project.image_url || '';

                panel.style.display = 'block';
                panel.scrollIntoView({ behavior: 'smooth' });
            }
        }

        function closeEditProjectPanel() {
            const panel = document.getElementById('edit-project-form-panel');
            if (panel) panel.style.display = 'none';
        }
    </script>
<?php endif; ?>

<!-- TAB 3: MY PROPERTIES -->
<?php if ($active_tab === 'properties'): ?>
    <div class="page-title-area" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
        <div>
            <h1 style="font-size: 2rem; margin-bottom: 0.25rem;">My Properties</h1>
            <p>Manage property units, pricing, availability, photos, and floor plan blueprints for <?php echo htmlspecialchars($company_name); ?>.</p>
        </div>
        <button class="btn btn-primary" onclick="toggleAddPropertyModal()" style="display: flex; align-items: center; gap: 0.5rem; padding: 0.75rem 1.25rem; font-weight: 600;">
            <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
            </svg>
            <span>Add New Property</span>
        </button>
    </div>

    <!-- ADD NEW PROPERTY FORM MODAL/PANEL -->
    <div id="add-property-form-panel" class="glass-panel" style="display: none; padding: 2rem; margin-bottom: 2rem; border: 1px solid var(--accent); animation: fadeIn 0.3s ease;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
            <h2 style="font-size: 1.25rem; font-family: var(--font-heading); color: var(--accent);">Register New Property Unit</h2>
            <button type="button" onclick="toggleAddPropertyModal()" style="background: none; border: none; color: var(--text-secondary); cursor: pointer; font-size: 1.5rem;">&times;</button>
        </div>

        <form action="builder_dashboard.php?tab=properties" method="POST" enctype="multipart/form-data" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.25rem;">
            <input type="hidden" name="action" value="create_property">

            <div class="form-group">
                <label for="prop_project_id" style="font-weight: 500; font-size: 0.9rem;">Select Project Scheme *</label>
                <select id="prop_project_id" name="project_id" class="form-control" required>
                    <option value="">-- Choose Assigned Project --</option>
                    <?php foreach ($my_projects as $proj_opt): ?>
                        <option value="<?php echo $proj_opt['id']; ?>"><?php echo htmlspecialchars($proj_opt['name']); ?> (<?php echo htmlspecialchars($proj_opt['location']); ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="property_number" style="font-weight: 500; font-size: 0.9rem;">Property Unit # / Name *</label>
                <input type="text" id="property_number" name="property_number" class="form-control" placeholder="e.g. Flat B-304 or Villa 12" required>
            </div>

            <div class="form-group">
                <label for="property_type" style="font-weight: 500; font-size: 0.9rem;">Property Type *</label>
                <select id="property_type" name="property_type" class="form-control" required>
                    <option value="Flat" selected>Flat / Apartment</option>
                    <option value="Shop">Retail Shop</option>
                    <option value="Office">Commercial Office Space</option>
                </select>
            </div>

            <div class="form-group">
                <label for="area" style="font-weight: 500; font-size: 0.9rem;">Super Built-up Area (Sq. Ft.) *</label>
                <input type="number" step="0.01" id="area" name="area" class="form-control" placeholder="e.g. 1450.00" required>
            </div>

            <div class="form-group">
                <label for="price" style="font-weight: 500; font-size: 0.9rem;">Total Cost Price (₹ INR) *</label>
                <input type="number" step="0.01" id="price" name="price" class="form-control" placeholder="e.g. 8500000" required>
            </div>

            <div class="form-group">
                <label for="availability" style="font-weight: 500; font-size: 0.9rem;">Initial Availability Status</label>
                <select id="availability" name="availability" class="form-control">
                    <option value="Available" selected>Available for Sale</option>
                    <option value="Booked">Already Booked</option>
                </select>
            </div>

            <div class="form-group" style="grid-column: 1 / -1;">
                <label style="font-weight: 600; font-size: 0.95rem; color: var(--accent); display: block; margin-bottom: 0.5rem;">📷 Property Photo / Main Image</label>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem;">
                    <div>
                        <label for="image_file" style="font-size: 0.8rem; color: var(--text-secondary); display: block; margin-bottom: 0.25rem;">Upload Image File (JPG, PNG, WebP):</label>
                        <input type="file" id="image_file" name="image_file" accept="image/*" class="form-control" style="padding: 0.4rem;">
                    </div>
                    <div>
                        <label for="image_url" style="font-size: 0.8rem; color: var(--text-secondary); display: block; margin-bottom: 0.25rem;">OR Paste Direct Image URL Link:</label>
                        <input type="url" id="image_url" name="image_url" class="form-control" placeholder="https://images.unsplash.com/...">
                    </div>
                </div>
            </div>

            <div class="form-group" style="grid-column: 1 / -1;">
                <label style="font-weight: 600; font-size: 0.95rem; color: var(--accent); display: block; margin-bottom: 0.5rem;">📐 Floor Plan / Architectural Layout Diagram</label>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem;">
                    <div>
                        <label for="floor_plan_file" style="font-size: 0.8rem; color: var(--text-secondary); display: block; margin-bottom: 0.25rem;">Upload Floor Plan File:</label>
                        <input type="file" id="floor_plan_file" name="floor_plan_file" accept="image/*" class="form-control" style="padding: 0.4rem;">
                    </div>
                    <div>
                        <label for="floor_plan_url" style="font-size: 0.8rem; color: var(--text-secondary); display: block; margin-bottom: 0.25rem;">OR Paste Floor Plan Image URL:</label>
                        <input type="url" id="floor_plan_url" name="floor_plan_url" class="form-control" placeholder="https://images.unsplash.com/...">
                    </div>
                </div>
            </div>

            <div style="grid-column: 1 / -1; display: flex; gap: 1rem; margin-top: 0.5rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.75rem; font-weight: 600;">
                    💾 Save & Publish Property Unit
                </button>
                <button type="button" class="btn btn-secondary" onclick="toggleAddPropertyModal()" style="padding: 0.75rem 1.5rem;">Cancel</button>
            </div>
        </form>
    </div>

    <script>
        function toggleAddPropertyModal() {
            const panel = document.getElementById('add-property-form-panel');
            if (panel) {
                panel.style.display = (panel.style.display === 'none' || panel.style.display === '') ? 'block' : 'none';
                if (panel.style.display === 'block') {
                    panel.scrollIntoView({ behavior: 'smooth' });
                }
            }
        }
    </script>

    <!-- PROPERTIES GRID CARD VIEW -->
    <div class="glass-panel" style="padding: 2rem;">
        <?php if (empty($my_properties)): ?>
            <div style="text-align: center; color: var(--text-muted); padding: 3rem 0;">
                <svg width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" style="margin-bottom: 1rem; opacity: 0.5;">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
                <div style="font-size: 1.1rem; color: var(--text-primary); margin-bottom: 0.5rem;">No property units currently registered for your assigned projects.</div>
                <p style="font-size: 0.9rem; color: var(--text-secondary); margin-bottom: 1.5rem;">Click below to add your first property unit with custom photo and floor plan layout.</p>
                <button class="btn btn-primary" onclick="toggleAddPropertyModal()" style="padding: 0.75rem 1.5rem; font-weight: 600;">➕ Add First Property Unit</button>
            </div>
        <?php else: ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 1.5rem;">
                <?php foreach ($my_properties as $prop): ?>
                    <?php
                    $is_booked = ($prop['availability'] === 'Booked');
                    $prop_img = !empty($prop['image_url']) ? $prop['image_url'] : 'https://images.unsplash.com/photo-1600596542815-ffad4c1539a9?auto=format&fit=crop&w=800&q=80';
                    $fp_img = !empty($prop['floor_plan_url']) ? $prop['floor_plan_url'] : 'https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=800&q=80';
                    ?>
                    <div class="glass-panel" style="overflow: hidden; border: 1px solid var(--border-glass); background: rgba(255, 255, 255, 0.02); display: flex; flex-direction: column; justify-content: space-between; border-radius: var(--radius-md);">
                        <div style="position: relative; height: 190px; width: 100%; overflow: hidden; background: #111;">
                            <img src="<?php echo htmlspecialchars($prop_img); ?>" 
                                 alt="<?php echo htmlspecialchars($prop['property_number']); ?>" 
                                 style="width: 100%; height: 100%; object-fit: cover; transition: transform 0.4s ease;"
                                 onmouseover="this.style.transform='scale(1.05)'" onmouseout="this.style.transform='scale(1)'">
                            
                            <span class="badge <?php echo $is_booked ? 'badge-danger' : 'badge-success'; ?>" 
                                  style="position: absolute; top: 12px; right: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.4);">
                                <?php echo htmlspecialchars($prop['availability']); ?>
                            </span>

                            <span class="badge badge-info" style="position: absolute; top: 12px; left: 12px;">
                                <?php echo htmlspecialchars($prop['property_type']); ?>
                            </span>

                            <div style="position: absolute; bottom: 0; left: 0; right: 0; padding: 0.85rem; background: linear-gradient(0deg, rgba(15,23,42,0.95) 0%, rgba(15,23,42,0) 100%);">
                                <h3 style="font-size: 1.15rem; color: #fff; font-family: var(--font-heading); margin: 0;">
                                    <?php echo htmlspecialchars($prop['property_number']); ?>
                                </h3>
                                <div style="font-size: 0.8rem; color: var(--accent); margin-top: 0.15rem;">
                                    <?php echo htmlspecialchars($prop['project_name']); ?>
                                </div>
                            </div>
                        </div>

                        <div style="padding: 1.25rem;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; background: rgba(0,0,0,0.2); padding: 0.75rem 1rem; border-radius: var(--radius-sm);">
                                <div>
                                    <span style="display: block; font-size: 0.7rem; color: var(--text-muted); text-transform: uppercase;">Built-up Area</span>
                                    <strong style="font-size: 0.95rem; color: var(--text-primary);"><?php echo number_format($prop['area'], 2); ?> sq. ft.</strong>
                                </div>
                                <div style="text-align: right;">
                                    <span style="display: block; font-size: 0.7rem; color: var(--text-muted); text-transform: uppercase;">Listing Price</span>
                                    <strong style="font-size: 1.1rem; color: #10b981;">₹<?php echo number_format($prop['price'], 2); ?></strong>
                                </div>
                            </div>

                            <!-- Floor Plan Blueprint Preview Trigger -->
                            <div style="margin-bottom: 1rem;">
                                <a href="<?php echo htmlspecialchars($fp_img); ?>" target="_blank" class="btn btn-secondary" style="width: 100%; justify-content: center; font-size: 0.8rem; padding: 0.5rem; gap: 0.4rem;">
                                    <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                    </svg>
                                    <span>View Floor Plan Blueprint</span>
                                </a>
                            </div>

                            <form action="builder_dashboard.php?tab=properties" method="POST" onsubmit="return confirm('Are you sure you want to delete this property unit?');">
                                <input type="hidden" name="action" value="delete_property">
                                <input type="hidden" name="property_id" value="<?php echo $prop['id']; ?>">
                                <button type="submit" class="btn btn-danger" style="width: 100%; justify-content: center; font-size: 0.8rem; padding: 0.45rem;">
                                    Delete Property Unit
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- TAB 4: MY BOOKINGS -->
<?php if ($active_tab === 'bookings'): ?>
    <div class="page-title-area">
        <div>
            <h1 style="font-size: 2rem; margin-bottom: 0.25rem;">My Bookings</h1>
            <p>Active customer property bookings for <?php echo htmlspecialchars($company_name); ?>.</p>
        </div>
    </div>

    <div class="glass-panel" style="padding: 2rem;">
        <div class="table-container">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Customer Name</th>
                        <th>Contact Phone</th>
                        <th>Property & Project</th>
                        <th>Booking Date</th>
                        <th>Down Payment</th>
                        <th>Payment Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($my_bookings)): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 3rem 0;">No client
                                bookings registered for your properties yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($my_bookings as $bk): ?>
                            <tr>
                                <td style="font-weight: 600; color: var(--text-primary);">
                                    <?php echo htmlspecialchars($bk['customer_name']); ?>
                                </td>
                                <td style="color: var(--text-secondary);"><?php echo htmlspecialchars($bk['customer_phone']); ?>
                                </td>
                                <td>
                                    <div style="font-weight: 500;"><?php echo htmlspecialchars($bk['property_number']); ?></div>
                                    <div style="font-size: 0.75rem; color: var(--accent);">
                                        <?php echo htmlspecialchars($bk['project_name']); ?>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($bk['booking_date']); ?></td>
                                <td style="font-weight: 600;">₹<?php echo number_format($bk['booking_amount'], 2); ?></td>
                                <td>
                                    <?php
                                    $pay_status = $bk['payment_status'];
                                    $pay_badge = 'badge-warning';
                                    if ($pay_status === 'Paid')
                                        $pay_badge = 'badge-success';
                                    ?>
                                    <span
                                        class="badge <?php echo $pay_badge; ?>"><?php echo htmlspecialchars($pay_status); ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>



<!-- TAB: PROJECT GALLERY -->
<?php if ($active_tab === 'gallery'): ?>
    <div class="page-title-area">
        <div>
            <h1 style="font-size: 2rem; margin-bottom: 0.25rem;">Project Media Gallery</h1>
            <p>Upload project site photos, floor plans, sample flat pictures, and models visible to Real Estators and
                Admins.</p>
        </div>
    </div>

    <!-- UPLOAD IMAGE FORM -->
    <div class="glass-panel" style="padding: 2rem; max-width: 750px; margin-bottom: 2rem;">
        <h2 style="font-size: 1.35rem; font-family: var(--font-heading); margin-bottom: 0.5rem;">Upload New Project Image
        </h2>
        <p style="font-size: 0.85rem; color: var(--text-secondary); margin-bottom: 1.5rem;">Select an assigned project,
            upload a photo file from your device, or paste a photo URL link.</p>

        <form action="builder_dashboard.php?tab=gallery" method="POST" enctype="multipart/form-data"
            style="display: flex; flex-direction: column; gap: 1.25rem;">
            <input type="hidden" name="action" value="add_gallery">

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                <div class="form-group">
                    <label for="gal_project_id">Select Assigned Project *</label>
                    <select id="gal_project_id" name="project_id" class="form-control" required>
                        <option value="" disabled selected>Choose a project...</option>
                        <?php foreach ($my_projects as $p): ?>
                            <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="gal_category">Media Category *</label>
                    <select id="gal_category" name="category" class="form-control" required>
                        <option value="Site Photo" selected>Site Construction Photo</option>
                        <option value="Floor Plan">Architectural Floor Plan</option>
                        <option value="Sample Flat">Sample Flat Interior</option>
                        <option value="Elevation">Building Elevation / 3D Model</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="gal_title">Image Title / Caption *</label>
                <input type="text" id="gal_title" name="title" class="form-control"
                    placeholder="e.g. Tower A 5th Floor Slab Casting Photo" required>
            </div>

            <div
                style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; background: rgba(0,0,0,0.2); padding: 1rem; border-radius: var(--radius-sm); border: 1px dashed var(--border-glass);">
                <div class="form-group">
                    <label for="gal_file" style="font-weight: 600; color: var(--accent);">Option A: Upload File from
                        Computer</label>
                    <input type="file" id="gal_file" name="image_file" accept="image/*" class="form-control"
                        style="padding: 0.4rem;">
                </div>

                <div class="form-group">
                    <label for="gal_url" style="font-weight: 600; color: var(--accent);">Option B: Or Paste Web Image
                        URL</label>
                    <input type="url" id="gal_url" name="image_url" class="form-control"
                        placeholder="https://images.unsplash.com/...">
                </div>
            </div>

            <button type="submit" class="btn btn-primary"
                style="padding: 0.75rem 1.5rem; align-self: flex-start; font-weight: 600;">
                📷 Upload to Project Gallery
            </button>
        </form>
    </div>

    <!-- GALLERY MEDIA GRID -->
    <div class="glass-panel" style="padding: 2rem;">
        <h2 style="font-size: 1.35rem; font-family: var(--font-heading); margin-bottom: 0.5rem;">Uploaded Project Media
            Catalog</h2>
        <p style="font-size: 0.85rem; color: var(--text-secondary); margin-bottom: 1.5rem;">All uploaded images and
            blueprints shared with Admin & Estator portal.</p>

        <?php if (empty($my_gallery_images)): ?>
            <div style="text-align: center; color: var(--text-muted); padding: 4rem 0;">No project gallery images uploaded yet.
                Use the upload form above to add your first site photos or blueprints!</div>
        <?php else: ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1.5rem;">
                <?php foreach ($my_gallery_images as $g_img): ?>
                    <div class="glass-panel"
                        style="overflow: hidden; border: 1px solid var(--border-glass); background: rgba(255, 255, 255, 0.02); display: flex; flex-direction: column; justify-content: space-between; border-radius: var(--radius-md);">
                        <div style="position: relative; height: 190px; width: 100%; background: #111;">
                            <img src="<?php echo htmlspecialchars($g_img['image_path']); ?>"
                                alt="<?php echo htmlspecialchars($g_img['title']); ?>"
                                style="width: 100%; height: 100%; object-fit: cover;">
                            <span class="badge badge-info"
                                style="position: absolute; top: 10px; right: 10px; font-size: 0.7rem; padding: 0.25rem 0.6rem; backdrop-filter: blur(8px); background: rgba(59, 130, 246, 0.8);"><?php echo htmlspecialchars($g_img['category']); ?></span>
                        </div>

                        <div style="padding: 1rem;">
                            <h3
                                style="font-size: 1rem; color: var(--text-primary); font-family: var(--font-heading); margin-bottom: 0.25rem;">
                                <?php echo htmlspecialchars($g_img['title']); ?>
                            </h3>
                            <div style="font-size: 0.8rem; color: var(--accent); font-weight: 500;">ðŸ¢
                                <?php echo htmlspecialchars($g_img['project_name']); ?>
                            </div>
                            <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 0.5rem;">
                                <?php echo htmlspecialchars($g_img['created_at']); ?>
                            </div>
                        </div>

                        <div style="padding: 0 1rem 1rem 1rem;">
                            <form action="builder_dashboard.php?tab=gallery" method="POST"
                                onsubmit="return confirm('Remove this image from project gallery?');">
                                <input type="hidden" name="action" value="delete_gallery">
                                <input type="hidden" name="image_id" value="<?php echo $g_img['id']; ?>">
                                <button type="submit" class="btn btn-danger"
                                    style="width: 100%; justify-content: center; font-size: 0.8rem; padding: 0.4rem;">
                                    Delete Image
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- TAB 6: MY PROFILE & EDIT PROFILE -->
<?php if ($active_tab === 'profile'): ?>
    <?php $profile_mode = $_GET['mode'] ?? 'view'; ?>
    <div class="page-title-area">
        <div>
            <h1 style="font-size: 2rem; margin-bottom: 0.25rem;">My Profile</h1>
            <p>Registered Builder Company Information & Details.</p>
        </div>
    </div>

    <?php if ($profile_mode === 'edit'): ?>
        <!-- EDIT PROFILE FORM CARD -->
        <div class="glass-panel" style="padding: 2rem; max-width: 650px;">
            <h2 style="font-size: 1.25rem; font-family: var(--font-heading); margin-bottom: 1.5rem; color: var(--text-primary);">Edit Builder Company Profile</h2>
            <form action="builder_dashboard.php?tab=profile" method="POST" style="display: flex; flex-direction: column; gap: 1.25rem;">
                <input type="hidden" name="action" value="update_profile">

                <div class="form-group">
                    <label for="company_name">Company / Enterprise Name *</label>
                    <input type="text" id="company_name" name="company_name" class="form-control" 
                           value="<?php echo htmlspecialchars($builder_info['company_name'] ?? $company_name); ?>" required>
                </div>

                <div class="form-group">
                    <label for="name">Representative / Contact Person Name *</label>
                    <input type="text" id="name" name="name" class="form-control" 
                           value="<?php echo htmlspecialchars($builder_info['name'] ?? ($_SESSION['name'] ?? '')); ?>" required>
                </div>

                <div class="form-group">
                    <label for="email">Official Email Address *</label>
                    <input type="email" id="email" name="email" class="form-control" 
                           value="<?php echo htmlspecialchars($builder_info['email'] ?? 'contact@builder.com'); ?>" required>
                </div>

                <div class="form-group">
                    <label for="phone">Phone Support Number *</label>
                    <input type="text" id="phone" name="phone" class="form-control" 
                           value="<?php echo htmlspecialchars($builder_info['phone'] ?? ''); ?>" placeholder="e.g. +91 98765 43210" required>
                </div>

                <div class="form-group">
                    <label for="address">Registered HQ Address *</label>
                    <textarea id="address" name="address" class="form-control" rows="3" required><?php echo htmlspecialchars($builder_info['address'] ?? ''); ?></textarea>
                </div>

                <div style="display: flex; gap: 1rem; margin-top: 0.5rem;">
                    <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.5rem; font-weight: 600;">
                        💾 Save Profile Changes
                    </button>
                    <a href="builder_dashboard.php?tab=profile" class="btn btn-secondary" style="padding: 0.75rem 1.25rem;">
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    <?php else: ?>
        <!-- VIEW PROFILE READ-ONLY CARD -->
        <div class="glass-panel" style="padding: 2rem; max-width: 600px;">
            <div style="display: flex; flex-direction: column; gap: 1.25rem; font-size: 0.95rem;">
                <div style="padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-glass);">
                    <div style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase;">Company Name</div>
                    <div style="font-weight: 600; color: var(--text-primary); font-size: 1.2rem; margin-top: 0.25rem;">
                        <?php echo htmlspecialchars($builder_info['company_name'] ?? $company_name); ?>
                    </div>
                </div>
                <div style="padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-glass);">
                    <div style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase;">Representative / Contact Person</div>
                    <div style="font-weight: 500; color: var(--text-primary); margin-top: 0.25rem;">
                        <?php echo htmlspecialchars($builder_info['name'] ?? ($_SESSION['name'] ?? '')); ?>
                    </div>
                </div>
                <div style="padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-glass);">
                    <div style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase;">Official Email Address</div>
                    <div style="font-weight: 500; color: var(--accent); margin-top: 0.25rem;">
                        <?php echo htmlspecialchars($builder_info['email'] ?? 'contact@builder.com'); ?>
                    </div>
                </div>
                <div style="padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-glass);">
                    <div style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase;">Phone Support</div>
                    <div style="font-weight: 500; color: var(--text-primary); margin-top: 0.25rem;">
                        <?php echo htmlspecialchars($builder_info['phone'] ?? 'N/A'); ?>
                    </div>
                </div>
                <div style="padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-glass);">
                    <div style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase;">Registered HQ Address</div>
                    <div style="font-weight: 500; color: var(--text-primary); margin-top: 0.25rem;">
                        <?php echo htmlspecialchars($builder_info['address'] ?? 'N/A'); ?>
                    </div>
                </div>
            </div>

            <div style="margin-top: 1.5rem; display: flex; justify-content: flex-end;">
                <a href="builder_dashboard.php?tab=profile&mode=edit" class="btn btn-primary" style="padding: 0.6rem 1.25rem;">
                    ✏️ Edit Profile Details
                </a>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- ESTATOR / REAL ESTATE AGENT SHOWCASE MODAL -->
<!-- ESTATOR / REAL ESTATE AGENT SHOWCASE MODAL -->
<div id="propertyShowcaseModal" class="modal-backdrop"
    style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background: rgba(0,0,0,0.85); backdrop-filter: blur(12px); z-index: 9999; align-items: center; justify-content: center; padding: 1.5rem;">
    <div class="glass-panel"
        style="width: 100%; max-width: 1050px; max-height: 92vh; overflow-y: auto; padding: 2rem; position: relative; border-radius: var(--radius-md); animation: modalFadeIn 0.3s ease;">
        <button type="button" onclick="closePropertyModal()"
            style="position: absolute; top: 1rem; right: 1rem; background: rgba(255,255,255,0.15); border: none; color: #fff; width: 38px; height: 38px; border-radius: 50%; cursor: pointer; font-size: 1.2rem; display: flex; align-items: center; justify-content: center; z-index: 10;">âœ•</button>

        <div
            style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1.25rem; padding-right: 2.5rem;">
            <div>
                <h2 id="modalPropUnit"
                    style="font-size: 1.75rem; color: var(--text-primary); font-family: var(--font-heading); margin-bottom: 0.2rem;">
                    Property Showcase</h2>
                <div id="modalProjName" style="color: var(--accent); font-weight: 600; font-size: 1rem;">Project Name
                </div>
            </div>
            <div id="modalPriceTag" style="font-size: 1.75rem; font-weight: 700; color: #38bdf8;">₹0.00</div>
        </div>

        <!-- 2 Column Image Showcase: Large Property Photo + Floor Plan Layout -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; margin-bottom: 1.5rem;">
            <!-- Column 1: Exterior Elevation Photo -->
            <div
                style="background: #111; border-radius: var(--radius-sm); overflow: hidden; border: 1px solid var(--border-glass); display: flex; flex-direction: column;">
                <div
                    style="font-size: 0.75rem; color: var(--text-secondary); padding: 0.6rem 0.85rem; background: rgba(0,0,0,0.5); text-transform: uppercase; font-weight: 700; display: flex; justify-content: space-between; align-items: center;">
                    <span>1. Exterior & Elevation View</span>
                    <span style="font-size: 0.7rem; color: var(--accent);">Click to Expand</span>
                </div>
                <div style="position: relative; height: 300px; overflow: hidden; cursor: pointer; background: #000;"
                    onclick="openBldrFullScreenViewer(document.getElementById('modalMainImg').src, 'Elevation Photo')">
                    <img id="modalMainImg" src="" alt="Property View"
                        style="width: 100%; height: 100%; object-fit: cover; transition: transform 0.4s ease;"
                        onmouseover="this.style.transform='scale(1.04)'" onmouseout="this.style.transform='scale(1)'">
                    <div
                        style="position: absolute; bottom: 8px; right: 8px; background: rgba(0,0,0,0.7); backdrop-filter: blur(4px); padding: 0.35rem 0.65rem; border-radius: 4px; font-size: 0.75rem; color: #fff;">
                        Fullscreen Preview</div>
                </div>
                <div style="padding: 0.65rem; background: rgba(0,0,0,0.3); display: flex; gap: 0.5rem;">
                    <button type="button" class="btn btn-secondary"
                        style="flex: 1; font-size: 0.8rem; padding: 0.45rem; justify-content: center;"
                        onclick="openBldrFullScreenViewer(document.getElementById('modalMainImg').src, 'Elevation Photo')">
                        View Image
                    </button>
                    <button type="button" class="btn btn-primary"
                        style="flex: 1; font-size: 0.8rem; padding: 0.45rem; justify-content: center;"
                        onclick="downloadBldrImageFile(document.getElementById('modalMainImg').src, 'Property_Elevation.jpg')">
                        Download
                    </button>
                </div>
            </div>

            <!-- Column 2: Architectural Floor Plan Layout -->
            <div
                style="background: #111; border-radius: var(--radius-sm); overflow: hidden; border: 1px solid var(--border-glass); display: flex; flex-direction: column;">
                <div
                    style="font-size: 0.75rem; color: var(--text-secondary); padding: 0.6rem 0.85rem; background: rgba(0,0,0,0.5); text-transform: uppercase; font-weight: 700; display: flex; justify-content: space-between; align-items: center;">
                    <span>2. Architectural Floor Plan Layout</span>
                    <span style="font-size: 0.7rem; color: var(--accent);">Click to Expand</span>
                </div>
                <div style="position: relative; height: 300px; overflow: hidden; cursor: pointer; background: #000;"
                    onclick="openBldrFullScreenViewer(document.getElementById('modalFloorPlanImg').src, 'Floor Plan Layout')">
                    <img id="modalFloorPlanImg" src="" alt="Floor Plan"
                        style="width: 100%; height: 100%; object-fit: cover; transition: transform 0.4s ease;"
                        onmouseover="this.style.transform='scale(1.04)'" onmouseout="this.style.transform='scale(1)'">
                    <div
                        style="position: absolute; bottom: 8px; right: 8px; background: rgba(0,0,0,0.7); backdrop-filter: blur(4px); padding: 0.35rem 0.65rem; border-radius: 4px; font-size: 0.75rem; color: #fff;">
                        Fullscreen</div>
                </div>
                <div style="padding: 0.65rem; background: rgba(0,0,0,0.3); display: flex; gap: 0.5rem;">
                    <button type="button" class="btn btn-secondary"
                        style="flex: 1; font-size: 0.8rem; padding: 0.45rem; justify-content: center;"
                        onclick="openBldrFullScreenViewer(document.getElementById('modalFloorPlanImg').src, 'Floor Plan Layout')">
                        View Image
                    </button>
                    <button type="button" class="btn btn-primary"
                        style="flex: 1; font-size: 0.8rem; padding: 0.45rem; justify-content: center;"
                        onclick="downloadBldrImageFile(document.getElementById('modalFloorPlanImg').src, 'Property_FloorPlan.jpg')">
                        Download
                    </button>
                </div>
            </div>
        </div>

        <div
            style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; background: rgba(0,0,0,0.25); padding: 1.25rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem; border: 1px solid var(--border-glass);">
            <div>
                <span
                    style="font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase; display: block;">Unit
                    Type</span>
                <strong id="modalPropType" style="color: var(--text-primary); font-size: 1.1rem;">Flat</strong>
            </div>
            <div>
                <span
                    style="font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase; display: block;">Total
                    Super Area</span>
                <strong id="modalArea" style="color: var(--text-primary); font-size: 1.1rem;">0 Sq.Ft</strong>
            </div>
            <div>
                <span
                    style="font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase; display: block;">Status</span>
                <span id="modalAvailBadge" class="badge badge-success"
                    style="font-size: 0.85rem; padding: 0.3rem 0.75rem;">Available</span>
            </div>
        </div>

        <div style="display: flex; gap: 1rem; justify-content: flex-end;">
            <button type="button" class="btn btn-secondary" onclick="closePropertyModal()">Close Preview</button>
        </div>
    </div>
</div>

<!-- FULLSCREEN LIGHTBOX IMAGE VIEWER MODAL FOR BUILDERS -->
<div id="bldrFullScreenViewerModal"
    style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background: rgba(0,0,0,0.95); z-index: 10000; align-items: center; justify-content: center; flex-direction: column; padding: 2rem; backdrop-filter: blur(16px);">
    <button type="button" onclick="closeBldrFullScreenViewer()"
        style="position: absolute; top: 1.5rem; right: 1.5rem; background: rgba(255,255,255,0.2); border: none; color: #fff; width: 44px; height: 44px; border-radius: 50%; font-size: 1.5rem; cursor: pointer; display: flex; align-items: center; justify-content: center; z-index: 10001;">âœ•</button>
    <div style="text-align: center; margin-bottom: 0.75rem;">
        <h3 id="bldrFullScreenTitle" style="color: #fff; font-family: var(--font-heading); font-size: 1.25rem;">
            High-Resolution Image View</h3>
    </div>
    <div
        style="max-width: 92vw; max-height: 80vh; overflow: hidden; display: flex; align-items: center; justify-content: center;">
        <img id="bldrFullScreenImg" src="" alt="High Res Preview"
            style="max-width: 92vw; max-height: 80vh; object-fit: contain; border-radius: 8px; box-shadow: 0 10px 40px rgba(0,0,0,0.9); border: 1px solid var(--border-glass);">
    </div>
    <div style="margin-top: 1.25rem; display: flex; gap: 1rem;">
        <button type="button" id="bldrFullScreenDlBtn" class="btn btn-primary" style="padding: 0.6rem 1.5rem;"
            onclick="">
            â¬‡ï¸ Download HD Image File
        </button>
        <button type="button" class="btn btn-secondary" style="padding: 0.6rem 1.5rem;"
            onclick="closeBldrFullScreenViewer()">
            Close Fullscreen
        </button>
    </div>
</div>

<script>
    function openPropertyModal(unit, project, type, area, price, avail, mainImg, floorImg) {
        document.getElementById('modalPropUnit').textContent = 'Unit ' + unit;
        document.getElementById('modalProjName').textContent = 'ðŸ¢ ' + project;
        document.getElementById('modalPropType').textContent = type;
        document.getElementById('modalArea').textContent = area + ' Sq.Ft';
        document.getElementById('modalPriceTag').textContent = price;

        const badgeEl = document.getElementById('modalAvailBadge');
        badgeEl.textContent = avail;
        badgeEl.className = 'badge ' + (avail === 'Booked' ? 'badge-danger' : 'badge-success');

        document.getElementById('modalMainImg').src = mainImg;
        document.getElementById('modalFloorPlanImg').src = floorImg;

        const modal = document.getElementById('propertyShowcaseModal');
        modal.style.display = 'flex';
    }

    function closePropertyModal() {
        document.getElementById('propertyShowcaseModal').style.display = 'none';
    }

    function openBldrFullScreenViewer(imgSrc, title) {
        if (!imgSrc) return;
        document.getElementById('bldrFullScreenImg').src = imgSrc;
        document.getElementById('bldrFullScreenTitle').textContent = title || 'High-Resolution Property Media';

        const dlBtn = document.getElementById('bldrFullScreenDlBtn');
        dlBtn.onclick = function () {
            downloadBldrImageFile(imgSrc, (title ? title.replace(/\s+/g, '_') : 'property_image') + '.jpg');
        };

        const modal = document.getElementById('bldrFullScreenViewerModal');
        modal.style.display = 'flex';
    }

    function closeBldrFullScreenViewer() {
        document.getElementById('bldrFullScreenViewerModal').style.display = 'none';
    }

    function downloadBldrImageFile(url, filename) {
        if (!url) return;
        fetch(url)
            .then(response => response.blob())
            .then(blob => {
                const blobUrl = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = blobUrl;
                a.download = filename || 'property_image.jpg';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                URL.revokeObjectURL(blobUrl);
            })
            .catch(() => {
                const a = document.createElement('a');
                a.href = url;
                a.target = '_blank';
                a.download = filename || 'property_image.jpg';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
            });
    }

    function setProgressPreset(val) {
        const input = document.getElementById('update_progress');
        if (input) {
            input.value = val;
        }
    }

    function onProjectSelectChange(selectEl) {
        const selectedOpt = selectEl.options[selectEl.selectedIndex];
        if (selectedOpt && selectedOpt.value) {
            const status = selectedOpt.getAttribute('data-status') || 'Ongoing';
            const progress = selectedOpt.getAttribute('data-progress') || '0';
            const updateText = selectedOpt.getAttribute('data-update') || '';

            document.getElementById('update_status').value = status;
            document.getElementById('update_progress').value = progress;
            document.getElementById('update_description').value = updateText;
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const selectEl = document.getElementById('update_project_id');
        if (selectEl && selectEl.selectedIndex > 0) {
            onProjectSelectChange(selectEl);
        }
    });
</script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>