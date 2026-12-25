<?php
session_start();

// Prevent browser caching to ensure back button doesn't reveal session data after logout
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 26 Jul 1997 05:00:00 GMT");

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'builder') {
    header("Location: builder_dashboard.php");
    exit;
}
/**
 * Real Estate Project Management System - Projects Module
 */

require_once __DIR__ . '/../config/database.php';

$success_msg = '';
$error_msg = '';

// Handle POST actions (Mutations)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. ADD PROJECT
    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $builder_id = intval($_POST['builder_id'] ?? 0);
        $location = trim($_POST['location'] ?? '');
        $start_date = trim($_POST['start_date'] ?? '');
        $expected_completion_date = trim($_POST['expected_completion_date'] ?? '');
        $status = trim($_POST['status'] ?? 'Planning');

        if (empty($name) || empty($builder_id) || empty($location) || empty($start_date) || empty($expected_completion_date)) {
            $error_msg = "Please fill in all required fields.";
        } elseif (strtotime($start_date) === false || strtotime($expected_completion_date) === false) {
            $error_msg = "Invalid dates selected. Please input valid dates.";
        } elseif (strtotime($expected_completion_date) < strtotime($start_date)) {
            $error_msg = "Expected completion date cannot be before start date.";
        } else {
            // Check for duplicate project name
            $stmt_check = $conn->prepare("SELECT id FROM projects WHERE name = ? AND user_id = ?");
            $stmt_check->bind_param("si", $name, $_SESSION['user_id']);
            $stmt_check->execute();
            $res_check = $stmt_check->get_result();
            if ($res_check->num_rows > 0) {
                $error_msg = "Error: A project scheme with this name is already registered.";
            } else {
                $stmt = $conn->prepare("INSERT INTO projects (name, builder_id, location, start_date, expected_completion_date, status, user_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("sissssi", $name, $builder_id, $location, $start_date, $expected_completion_date, $status, $_SESSION['user_id']);
                if ($stmt->execute()) {
                    header("Location: projects.php?success=added");
                    exit;
                } else {
                    $error_msg = "Error registering project: " . $conn->error;
                }
                $stmt->close();
            }
            $stmt_check->close();
        }
    }

    // 2. UPDATE PROJECT
    if ($action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $builder_id = intval($_POST['builder_id'] ?? 0);
        $location = trim($_POST['location'] ?? '');
        $start_date = trim($_POST['start_date'] ?? '');
        $expected_completion_date = trim($_POST['expected_completion_date'] ?? '');
        $status = trim($_POST['status'] ?? '');

        if (!$id || empty($name) || empty($builder_id) || empty($location) || empty($start_date) || empty($expected_completion_date) || empty($status)) {
            $error_msg = "Please fill in all required fields.";
        } elseif (strtotime($start_date) === false || strtotime($expected_completion_date) === false) {
            $error_msg = "Invalid dates selected. Please input valid dates.";
        } elseif (strtotime($expected_completion_date) < strtotime($start_date)) {
            $error_msg = "Expected completion date cannot be before start date.";
        } else {
            // Check for duplicate project name excluding current ID
            $stmt_check = $conn->prepare("SELECT id FROM projects WHERE name = ? AND id != ? AND user_id = ?");
            $stmt_check->bind_param("sii", $name, $id, $_SESSION['user_id']);
            $stmt_check->execute();
            $res_check = $stmt_check->get_result();
            if ($res_check->num_rows > 0) {
                $error_msg = "Error: Another project scheme with this name is already registered.";
            } else {
                $stmt = $conn->prepare("UPDATE projects SET name = ?, builder_id = ?, location = ?, start_date = ?, expected_completion_date = ?, status = ? WHERE id = ?");
                $stmt->bind_param("sissssi", $name, $builder_id, $location, $start_date, $expected_completion_date, $status, $id);
                if ($stmt->execute()) {
                    header("Location: projects.php?success=updated");
                    exit;
                } else {
                    $error_msg = "Error updating project: " . $conn->error;
                }
                $stmt->close();
            }
            $stmt_check->close();
        }
    }

    // 3. DELETE PROJECT
    if ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $conn->prepare("DELETE FROM projects WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                header("Location: projects.php?success=deleted");
                exit;
            } else {
                $error_msg = "Error deleting project: " . $conn->error;
            }
            $stmt->close();
        }
    }
}

// Success message translation
$success_code = $_GET['success'] ?? '';
if ($success_code === 'added') $success_msg = "Project added successfully!";
if ($success_code === 'updated') $success_msg = "Project details updated successfully!";
if ($success_code === 'deleted') $success_msg = "Project and all associated properties/bookings deleted!";

// Retrieve parameters for view modes
$view_action = $_GET['action'] ?? 'list';
$edit_project = null;
$project_details = null;
$associated_properties = [];
$search_query = trim($_GET['q'] ?? '');
$status_filter = trim($_GET['status'] ?? '');

if ($view_action === 'edit') {
    $edit_id = intval($_GET['id'] ?? 0);
    if ($edit_id) {
        $res = $conn->query("SELECT * FROM projects WHERE id = $edit_id");
        $edit_project = $res->fetch_assoc();
        if (!$edit_project) {
            header("Location: projects.php");
            exit;
        }
    }
}

if ($view_action === 'view') {
    $view_id = intval($_GET['id'] ?? 0);
    if ($view_id) {
        $res = $conn->query("
            SELECT p.*, b.name as builder_name 
            FROM projects p
            JOIN builders b ON p.builder_id = b.id
            WHERE p.id = $view_id
        ");
        $project_details = $res->fetch_assoc();
        if (!$project_details) {
            header("Location: projects.php");
            exit;
        }
        
        // Fetch properties under this project
        $prop_res = $conn->query("
            SELECT * FROM properties 
            WHERE project_id = $view_id
            ORDER BY property_number ASC
        ");
        if ($prop_res) {
            while ($prop_row = $prop_res->fetch_assoc()) {
                $associated_properties[] = $prop_row;
            }
            $prop_res->free();
        }

        // Fetch Builder uploaded gallery media images for this project
        $project_gallery_images = [];
        $gal_res = $conn->query("
            SELECT * FROM project_gallery 
            WHERE project_id = $view_id 
            ORDER BY created_at DESC
        ");
        if ($gal_res) {
            while ($gal_row = $gal_res->fetch_assoc()) {
                $project_gallery_images[] = $gal_row;
            }
            $gal_res->free();
        }
    }
}

// Fetch builders for select dropdown
$builders = [];
if ($res = $conn->query("SELECT id, name FROM builders ORDER BY name ASC")) {
    while ($row = $res->fetch_assoc()) {
        $builders[] = $row;
    }
    $res->free();
}

// Fetch all projects with builder joins (with search & status filters)
$projects = [];
$conditions = [];
$params = [];
$types = "";

if ($search_query !== '') {
    $conditions[] = "(p.name LIKE ? OR p.location LIKE ? OR b.name LIKE ?)";
    $like_term = '%' . $search_query . '%';
    $params[] = $like_term;
    $params[] = $like_term;
    $params[] = $like_term;
    $types .= "sss";
}

if ($status_filter !== '') {
    $conditions[] = "p.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

$proj_sql = "
    SELECT p.*, b.name as builder_name 
    FROM projects p
    JOIN builders b ON p.builder_id = b.id
";

if (!empty($conditions)) {
    $proj_sql .= " WHERE " . implode(" AND ", $conditions);
}
$proj_sql .= " ORDER BY p.name ASC";

if ($types !== '') {
    $stmt = $conn->prepare($proj_sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $projects[] = $row;
    }
    $stmt->close();
} else {
    if ($res = $conn->query($proj_sql)) {
        while ($row = $res->fetch_assoc()) {
            $projects[] = $row;
        }
        $res->free();
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-title-area">
    <div>
        <h1 style="font-size: 2rem; margin-bottom: 0.25rem;">Projects Directory</h1>
        <p>Manage commercial, housing, and residential schemes currently in planning or construction.</p>
    </div>
    
    <?php if ($view_action === 'list'): ?>
        <div style="display: flex; gap: 0.75rem;">
            <button onclick="window.print();" class="btn btn-secondary no-print">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.25rem;">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                <span>Print List</span>
            </button>
            <a href="projects.php?action=add" class="btn btn-primary">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Add Project</span>
            </a>
        </div>
    <?php else: ?>
        <a href="projects.php" class="btn btn-secondary">
            <span>Back to Catalog</span>
        </a>
    <?php endif; ?>
</div>

<!-- Alerts Panel -->
<?php if ($success_msg): ?>
    <div style="background: var(--success-bg); border: 1px solid rgba(16, 185, 129, 0.2); padding: 0.85rem 1.25rem; border-radius: var(--radius-sm); color: #10b981; margin-bottom: 1.5rem; font-size: 0.9rem;">
        <?php echo htmlspecialchars($success_msg); ?>
    </div>
<?php endif; ?>
<?php if ($error_msg): ?>
    <div style="background: var(--danger-bg); border: 1px solid rgba(239, 68, 68, 0.2); padding: 0.85rem 1.25rem; border-radius: var(--radius-sm); color: #ef4444; margin-bottom: 1.5rem; font-size: 0.9rem;">
        <?php echo htmlspecialchars($error_msg); ?>
    </div>
<?php endif; ?>

<!-- VIEW ACTION: ADD PROJECT FORM -->
<?php if ($view_action === 'add'): ?>
    <div class="glass-panel" style="padding: 2rem; max-width: 600px;">
        <h2 style="margin-bottom: 1.5rem; font-size: 1.25rem; font-family: var(--font-heading);">Add New Project</h2>
        <form action="projects.php" method="POST" style="display: flex; flex-direction: column; gap: 1.25rem;">
            <input type="hidden" name="action" value="create">
            
            <div class="form-group">
                <label for="name">Project Name *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="e.g. Prestige Lakeside Habitat" required>
            </div>
            
            <div class="form-group">
                <label for="builder_id">Builder Partner *</label>
                <select id="builder_id" name="builder_id" class="form-control" required>
                    <option value="" disabled selected>Select Builder...</option>
                    <?php foreach ($builders as $b): ?>
                        <option value="<?php echo $b['id']; ?>"><?php echo htmlspecialchars($b['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="location">Location *</label>
                <input type="text" id="location" name="location" class="form-control" placeholder="e.g. Varthur, Bangalore" required>
            </div>
            
            <div class="form-group">
                <label for="start_date">Start Date *</label>
                <input type="date" id="start_date" name="start_date" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label for="expected_completion_date">Expected Completion Date *</label>
                <input type="date" id="expected_completion_date" name="expected_completion_date" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label for="status">Project Status *</label>
                <select id="status" name="status" class="form-control" required>
                    <option value="Planning">Planning</option>
                    <option value="Ongoing">Ongoing</option>
                    <option value="Completed">Completed</option>
                </select>
            </div>
            
            <div style="display: flex; gap: 1rem; margin-top: 0.5rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.5rem;">Create Project</button>
                <a href="projects.php" class="btn btn-secondary" style="padding: 0.75rem 1.5rem; text-align: center;">Cancel</a>
            </div>
        </form>
    </div>

<!-- VIEW ACTION: EDIT PROJECT FORM -->
<?php elseif ($view_action === 'edit' && $edit_project): ?>
    <div class="glass-panel" style="padding: 2rem; max-width: 600px;">
        <h2 style="margin-bottom: 1.5rem; font-size: 1.25rem; font-family: var(--font-heading);">Edit Project Details</h2>
        <form action="projects.php" method="POST" style="display: flex; flex-direction: column; gap: 1.25rem;">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" value="<?php echo $edit_project['id']; ?>">
            
            <div class="form-group">
                <label for="name">Project Name *</label>
                <input type="text" id="name" name="name" class="form-control" value="<?php echo htmlspecialchars($edit_project['name']); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="builder_id">Builder Partner *</label>
                <select id="builder_id" name="builder_id" class="form-control" required>
                    <option value="" disabled>Select Builder...</option>
                    <?php foreach ($builders as $b): ?>
                        <option value="<?php echo $b['id']; ?>" <?php echo $edit_project['builder_id'] == $b['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($b['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="location">Location *</label>
                <input type="text" id="location" name="location" class="form-control" value="<?php echo htmlspecialchars($edit_project['location']); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="start_date">Start Date *</label>
                <input type="date" id="start_date" name="start_date" class="form-control" value="<?php echo $edit_project['start_date']; ?>" required>
            </div>
            
            <div class="form-group">
                <label for="expected_completion_date">Expected Completion Date *</label>
                <input type="date" id="expected_completion_date" name="expected_completion_date" class="form-control" value="<?php echo $edit_project['expected_completion_date']; ?>" required>
            </div>
            
            <div class="form-group">
                <label for="status">Project Status *</label>
                <select id="status" name="status" class="form-control" required>
                    <option value="Planning" <?php echo $edit_project['status'] === 'Planning' ? 'selected' : ''; ?>>Planning</option>
                    <option value="Ongoing" <?php echo $edit_project['status'] === 'Ongoing' ? 'selected' : ''; ?>>Ongoing</option>
                    <option value="Completed" <?php echo $edit_project['status'] === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                </select>
            </div>
            
            <div style="display: flex; gap: 1rem; margin-top: 0.5rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.5rem;">Save Changes</button>
                <a href="projects.php" class="btn btn-secondary" style="padding: 0.75rem 1.5rem; text-align: center;">Cancel</a>
            </div>
        </form>
    </div>

<!-- VIEW ACTION: VIEW PROJECT DETAILS -->
<?php elseif ($view_action === 'view' && $project_details): ?>
    <div class="responsive-grid-1-2">
        
        <!-- Project Profile Card -->
        <div class="glass-panel" style="padding: 2rem; display: flex; flex-direction: column; gap: 1.5rem;">
            <div style="text-align: center; padding-bottom: 1.5rem; border-bottom: 1px solid var(--border-glass);">
                <div style="width: 80px; height: 80px; background: rgba(59, 130, 246, 0.1); color: var(--accent); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1rem;">
                    <svg width="40" height="40" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                    </svg>
                </div>
                <h2 style="font-size: 1.5rem; margin-bottom: 0.25rem; font-family: var(--font-heading);"><?php echo htmlspecialchars($project_details['name']); ?></h2>
                <div style="font-size: 0.9rem; color: var(--text-secondary);"><?php echo htmlspecialchars($project_details['location']); ?></div>
            </div>
            
            <div style="display: flex; flex-direction: column; gap: 1rem; font-size: 0.95rem;">
                <div>
                    <div style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">Developer Partner</div>
                    <div style="font-weight: 500; color: var(--text-primary);">
                        <a href="builders.php?action=view&id=<?php echo $project_details['builder_id']; ?>" style="color: var(--accent); text-decoration: none;">
                            <?php echo htmlspecialchars($project_details['builder_name']); ?>
                        </a>
                    </div>
                </div>
                <div>
                    <div style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">Timeline Dates</div>
                    <div style="font-weight: 500; color: var(--text-primary);">
                        Starts: <?php echo htmlspecialchars($project_details['start_date']); ?><br>
                        Expected End: <?php echo htmlspecialchars($project_details['expected_completion_date']); ?>
                    </div>
                </div>
                <div>
                    <div style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">Current Construction Status</div>
                    <div style="margin-top: 0.25rem;">
                        <?php
                        $status = $project_details['status'];
                        $badge = 'badge-info';
                        if ($status === 'Completed') $badge = 'badge-success';
                        if ($status === 'Ongoing') $badge = 'badge-warning';
                        ?>
                        <span class="badge <?php echo $badge; ?>"><?php echo $status; ?></span>
                    </div>
                </div>
            </div>
            
            <div style="display: flex; gap: 1rem; margin-top: 1rem; padding-top: 1.5rem; border-top: 1px solid var(--border-glass);">
                <a href="projects.php?action=edit&id=<?php echo $project_details['id']; ?>" class="btn btn-primary" style="flex: 1; justify-content: center;">Edit Project</a>
                <form action="projects.php" method="POST" onsubmit="return confirm('Delete this project? All properties and bookings under this project will be deleted!');" style="flex: 1; display: flex;">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?php echo $project_details['id']; ?>">
                    <button type="submit" class="btn btn-danger" style="width: 100%; justify-content: center;">Delete</button>
                </form>
            </div>
        </div>
        
        <!-- Nested Properties Catalog -->
        <div class="glass-panel" style="padding: 2rem; display: flex; flex-direction: column; gap: 1.5rem;">
            <h3 style="font-size: 1.25rem; font-family: var(--font-heading);">Property Units & Inventory</h3>
            
            <div class="table-container">
                <table class="custom-table">
                    <thead>
                        <tr>
                            <th>Unit Number</th>
                            <th>Property Type</th>
                            <th>Super Area</th>
                            <th>Pricing Cost</th>
                            <th>Availability</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($associated_properties)): ?>
                            <tr>
                                <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 3rem 0;">No property inventory units registered for this project scheme.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($associated_properties as $prop): ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 600; color: var(--text-primary);"><?php echo htmlspecialchars($prop['property_number']); ?></div>
                                    </td>
                                    <td>
                                        <span class="badge badge-info"><?php echo $prop['property_type']; ?></span>
                                    </td>
                                    <td><?php echo number_format($prop['area'], 2); ?> Sq.Ft</td>
                                    <td>
                                        <span style="font-weight: 600;">₹<?php echo number_format($prop['price'], 2); ?></span>
                                    </td>
                                    <td>
                                        <?php
                                        $avail = $prop['availability'];
                                        $p_badge = 'badge-success';
                                        if ($avail === 'Booked') $p_badge = 'badge-danger';
                                        ?>
                                        <span class="badge <?php echo $p_badge; ?>"><?php echo $avail; ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <!-- BUILDER UPLOADED PHOTO GALLERY SHOWCASE FOR ADMIN -->
            <div style="margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid var(--border-glass);">
                <h3 style="font-size: 1.25rem; font-family: var(--font-heading); margin-bottom: 0.5rem; color: var(--accent);">🖼️ Builder Uploaded Media & Progress Photos</h3>
                <p style="font-size: 0.85rem; color: var(--text-secondary); margin-bottom: 1.25rem;">Live site photos, blueprints, and floor plans uploaded directly by builder <?php echo htmlspecialchars($project_details['builder_name']); ?>.</p>

                <?php if (empty($project_gallery_images)): ?>
                    <div style="text-align: center; color: var(--text-muted); padding: 2.5rem 0; background: rgba(0,0,0,0.15); border-radius: var(--radius-sm); border: 1px dashed var(--border-glass);">
                        No gallery photos uploaded by the builder for this project yet.
                    </div>
                <?php else: ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 1rem;">
                        <?php foreach ($project_gallery_images as $img): ?>
                            <div class="glass-panel" style="overflow: hidden; border: 1px solid var(--border-glass); background: rgba(0,0,0,0.2); border-radius: var(--radius-sm);">
                                <div style="position: relative; height: 140px; background: #111;">
                                    <img src="<?php echo htmlspecialchars($img['image_path']); ?>" alt="<?php echo htmlspecialchars($img['title']); ?>" style="width: 100%; height: 100%; object-fit: cover; cursor: pointer;" onclick="window.open('<?php echo htmlspecialchars($img['image_path']); ?>', '_blank')">
                                    <span class="badge badge-info" style="position: absolute; top: 8px; right: 8px; font-size: 0.65rem; padding: 0.2rem 0.5rem; background: rgba(59, 130, 246, 0.85);"><?php echo htmlspecialchars($img['category']); ?></span>
                                </div>
                                <div style="padding: 0.75rem;">
                                    <div style="font-size: 0.85rem; font-weight: 600; color: var(--text-primary); margin-bottom: 0.25rem;"><?php echo htmlspecialchars($img['title']); ?></div>
                                    <div style="font-size: 0.75rem; color: var(--text-muted);"><?php echo htmlspecialchars($img['created_at']); ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
    </div>

<!-- VIEW ACTION: DEFAULT LIST TABLE -->
<?php else: ?>
    <div class="glass-panel" style="padding: 2rem;">
        <!-- Search and Filter Bar -->
        <div style="margin-bottom: 1.5rem; display: flex; gap: 1rem; align-items: center; justify-content: space-between; flex-wrap: wrap;">
            <form action="projects.php" method="GET" style="display: flex; gap: 0.75rem; flex-wrap: wrap; width: 100%; max-width: 750px;">
                <div style="position: relative; flex-grow: 1; min-width: 250px;">
                    <input type="text" name="q" class="form-control" placeholder="Search projects, location..." value="<?php echo htmlspecialchars($search_query); ?>" style="width: 100%; padding-right: 2.5rem; padding-top: 0.65rem; padding-bottom: 0.65rem;">
                    <?php if ($search_query !== '' || $status_filter !== ''): ?>
                        <a href="projects.php" style="position: absolute; right: 0.75rem; top: 50%; transform: translateY(-50%); color: var(--text-secondary); display: flex; align-items: center;" title="Clear filters">
                            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </a>
                    <?php endif; ?>
                </div>
                
                <div style="min-width: 160px;">
                    <select name="status" class="form-control" style="padding-top: 0.65rem; padding-bottom: 0.65rem; width: 100%;">
                        <option value="">All Statuses</option>
                        <option value="Planning" <?php echo $status_filter === 'Planning' ? 'selected' : ''; ?>>Planning</option>
                        <option value="Ongoing" <?php echo $status_filter === 'Ongoing' ? 'selected' : ''; ?>>Ongoing</option>
                        <option value="Completed" <?php echo $status_filter === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary" style="padding: 0.65rem 1.25rem;">Apply Filters</button>
            </form>
            
            <?php if ($search_query !== '' || $status_filter !== ''): ?>
                <div style="font-size: 0.85rem; color: var(--text-secondary);">
                    Found <?php echo count($projects); ?> results matching filters.
                </div>
            <?php endif; ?>
        </div>

        <div class="table-container">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Project & Location</th>
                        <th>Developer Partner</th>
                        <th>Start Date</th>
                        <th>Expected End</th>
                        <th>Status</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($projects)): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 4rem 0;">No active projects listed.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($projects as $project): ?>
                            <tr>
                                <td>
                                    <a href="projects.php?action=view&id=<?php echo $project['id']; ?>" style="text-decoration: none;">
                                        <div style="font-weight: 600; color: var(--accent); transition: color 0.2s ease; cursor: pointer;" onmouseover="this.style.color='var(--accent-hover)'" onmouseout="this.style.color='var(--accent)'"><?php echo htmlspecialchars($project['name']); ?></div>
                                    </a>
                                    <div style="font-size: 0.8rem; color: var(--text-secondary); margin-top: 0.2rem;"><?php echo htmlspecialchars($project['location']); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars($project['builder_name']); ?></td>
                                <td><?php echo $project['start_date']; ?></td>
                                <td><?php echo $project['expected_completion_date']; ?></td>
                                <td>
                                    <?php
                                    $status = $project['status'];
                                    $badge = 'badge-info';
                                    if ($status === 'Completed') $badge = 'badge-success';
                                    if ($status === 'Ongoing') $badge = 'badge-warning';
                                    ?>
                                    <span class="badge <?php echo $badge; ?>"><?php echo $status; ?></span>
                                </td>
                                <td style="text-align: right;">
                                    <div style="display: inline-flex; gap: 0.5rem; justify-content: flex-end;">
                                        <a href="projects.php?action=view&id=<?php echo $project['id']; ?>" class="btn btn-primary" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">View</a>
                                        <a href="projects.php?action=edit&id=<?php echo $project['id']; ?>" class="btn btn-secondary" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">Edit</a>
                                        
                                        <form action="projects.php" method="POST" onsubmit="return confirm('Delete this project? All properties and bookings under this project will be deleted!');" style="display: inline;">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $project['id']; ?>">
                                            <button type="submit" class="btn btn-danger btn-icon" style="padding: 0.4rem;">
                                                <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
