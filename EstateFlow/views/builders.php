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
 * Real Estate Project Management System - Builders Module
 */

require_once __DIR__ . '/../config/database.php';

$success_msg = '';
$error_msg = '';

// Handle POST actions (Mutations)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. ADD BUILDER
    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $company_name = trim($_POST['company_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if (empty($name) || empty($company_name) || empty($email) || empty($phone)) {
            $error_msg = "Please fill in all required fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_msg = "Invalid email format. Please enter a valid email address.";
        } elseif (!preg_match('/^\+?[0-9\s\-]{10,15}$/', $phone)) {
            $error_msg = "Invalid phone number format. Please enter a valid 10-15 digit phone number.";
        } else {
            // Check for duplicates
            $stmt_check = $conn->prepare("SELECT id FROM builders WHERE (email = ? OR name = ?) AND user_id = ?");
            $stmt_check->bind_param("ssi", $email, $name, $_SESSION['user_id']);
            $stmt_check->execute();
            $res_check = $stmt_check->get_result();
            if ($res_check->num_rows > 0) {
                $error_msg = "Error: A builder with this name or email already exists.";
            } else {
                $stmt = $conn->prepare("INSERT INTO builders (name, company_name, email, phone, address, user_id) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("sssssi", $name, $company_name, $email, $phone, $address, $_SESSION['user_id']);
                if ($stmt->execute()) {
                    header("Location: builders.php?success=added");
                    exit;
                } else {
                    $error_msg = "Error registering builder: " . $conn->error;
                }
                $stmt->close();
            }
            $stmt_check->close();
        }
    }

    // 2. UPDATE BUILDER
    if ($action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $company_name = trim($_POST['company_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if (!$id || empty($name) || empty($company_name) || empty($email) || empty($phone)) {
            $error_msg = "Please fill in all required fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_msg = "Invalid email format. Please enter a valid email address.";
        } elseif (!preg_match('/^\+?[0-9\s\-]{10,15}$/', $phone)) {
            $error_msg = "Invalid phone number format. Please enter a valid 10-15 digit phone number.";
        } else {
            // Check for duplicates excluding current ID
            $stmt_check = $conn->prepare("SELECT id FROM builders WHERE (email = ? OR name = ?) AND id != ?");
            $stmt_check->bind_param("ssi", $email, $name, $id);
            $stmt_check->execute();
            $res_check = $stmt_check->get_result();
            if ($res_check->num_rows > 0) {
                $error_msg = "Error: Another builder with this name or email already exists.";
            } else {
                $stmt = $conn->prepare("UPDATE builders SET name = ?, company_name = ?, email = ?, phone = ?, address = ? WHERE id = ?");
                $stmt->bind_param("sssssi", $name, $company_name, $email, $phone, $address, $id);
                if ($stmt->execute()) {
                    header("Location: builders.php?success=updated");
                    exit;
                } else {
                    $error_msg = "Error updating builder: " . $conn->error;
                }
                $stmt->close();
            }
            $stmt_check->close();
        }
    }

    // 3. DELETE BUILDER
    if ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $conn->prepare("DELETE FROM builders WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                header("Location: builders.php?success=deleted");
                exit;
            } else {
                $error_msg = "Error deleting builder: " . $conn->error;
            }
            $stmt->close();
        }
    }
}

// Success message translation
$success_code = $_GET['success'] ?? '';
if ($success_code === 'added') $success_msg = "Builder registered successfully!";
if ($success_code === 'updated') $success_msg = "Builder profile updated successfully!";
if ($success_code === 'deleted') $success_msg = "Builder profile and associated project details deleted!";

// Retrieve parameters for view modes
$view_action = $_GET['action'] ?? 'list';
$edit_builder = null;
$builder_details = null;
$associated_projects = [];
$search_query = trim($_GET['q'] ?? '');

if ($view_action === 'edit') {
    $edit_id = intval($_GET['id'] ?? 0);
    if ($edit_id) {
        $res = $conn->query("SELECT * FROM builders WHERE id = $edit_id");
        $edit_builder = $res->fetch_assoc();
        if (!$edit_builder) {
            header("Location: builders.php");
            exit;
        }
    }
}

if ($view_action === 'view') {
    $view_id = intval($_GET['id'] ?? 0);
    if ($view_id) {
        $res = $conn->query("SELECT * FROM builders WHERE id = $view_id");
        $builder_details = $res->fetch_assoc();
        if (!$builder_details) {
            header("Location: builders.php");
            exit;
        }
        // Fetch associated projects
        $proj_res = $conn->query("SELECT * FROM projects WHERE builder_id = $view_id ORDER BY name ASC");
        if ($proj_res) {
            while ($proj_row = $proj_res->fetch_assoc()) {
                $associated_projects[] = $proj_row;
            }
            $proj_res->free();
        }
    }
}

// Fetch builders for list view (support search query)
$builders = [];
if ($search_query !== '') {
    $stmt = $conn->prepare("SELECT * FROM builders WHERE (name LIKE ? OR company_name LIKE ? OR email LIKE ? OR phone LIKE ? OR address LIKE ?) ORDER BY name ASC");
    $like_term = '%' . $search_query . '%';
    $stmt->bind_param("sssss", $like_term, $like_term, $like_term, $like_term, $like_term);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $builders[] = $row;
    }
    $stmt->close();
} else {
    if ($res = $conn->query("SELECT * FROM builders ORDER BY name ASC")) {
        while ($row = $res->fetch_assoc()) {
            $builders[] = $row;
        }
        $res->free();
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-title-area">
    <div>
        <h1 style="font-size: 2rem; margin-bottom: 0.25rem;">Builders Directory</h1>
        <p>Manage real estate developer profiles, corporate offices, and active partners.</p>
    </div>
    
    <?php if ($view_action === 'list'): ?>
        <div style="display: flex; gap: 0.75rem;">
            <button onclick="window.print();" class="btn btn-secondary no-print">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.25rem;">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                <span>Print List</span>
            </button>
            <a href="builders.php?action=add" class="btn btn-primary">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Add Builder</span>
            </a>
        </div>
    <?php else: ?>
        <a href="builders.php" class="btn btn-secondary">
            <span>Back to Directory</span>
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

<!-- VIEW ACTION: ADD BUILDER FORM -->
<?php if ($view_action === 'add'): ?>
    <div class="glass-panel" style="padding: 2rem; max-width: 600px;">
        <h2 style="margin-bottom: 1.5rem; font-size: 1.25rem; font-family: var(--font-heading);">Register New Builder</h2>
        <form action="builders.php" method="POST" style="display: flex; flex-direction: column; gap: 1.25rem;">
            <input type="hidden" name="action" value="create">
            
            <div class="form-group">
                <label for="name">Builder Name *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="e.g. Prestige Group" required>
            </div>
            
            <div class="form-group">
                <label for="company_name">Company Name *</label>
                <input type="text" id="company_name" name="company_name" class="form-control" placeholder="e.g. Prestige Developers Ltd" required>
            </div>
            
            <div class="form-group">
                <label for="email">Work Email *</label>
                <input type="email" id="email" name="email" class="form-control" placeholder="e.g. contact@prestige.com" required>
            </div>
            
            <div class="form-group">
                <label for="phone">Phone Number *</label>
                <input type="text" id="phone" name="phone" class="form-control" placeholder="e.g. +91 98765 43210" pattern="^\+?[0-9\s\-]{10,15}$" title="Please enter a valid 10-15 digit phone number" required>
            </div>
            
            <div class="form-group">
                <label for="address">Corporate Address</label>
                <textarea id="address" name="address" class="form-control" style="height: 100px; resize: vertical;" placeholder="Enter complete office location..."></textarea>
            </div>
            
            <div style="display: flex; gap: 1rem; margin-top: 0.5rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.5rem;">Register Partner</button>
                <a href="builders.php" class="btn btn-secondary" style="padding: 0.75rem 1.5rem; text-align: center;">Cancel</a>
            </div>
        </form>
    </div>

<!-- VIEW ACTION: EDIT BUILDER FORM -->
<?php elseif ($view_action === 'edit' && $edit_builder): ?>
    <div class="glass-panel" style="padding: 2rem; max-width: 600px;">
        <h2 style="margin-bottom: 1.5rem; font-size: 1.25rem; font-family: var(--font-heading);">Edit Builder Profile</h2>
        <form action="builders.php" method="POST" style="display: flex; flex-direction: column; gap: 1.25rem;">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" value="<?php echo $edit_builder['id']; ?>">
            
            <div class="form-group">
                <label for="name">Builder Name *</label>
                <input type="text" id="name" name="name" class="form-control" value="<?php echo htmlspecialchars($edit_builder['name']); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="company_name">Company Name *</label>
                <input type="text" id="company_name" name="company_name" class="form-control" value="<?php echo htmlspecialchars($edit_builder['company_name']); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="email">Work Email *</label>
                <input type="email" id="email" name="email" class="form-control" value="<?php echo htmlspecialchars($edit_builder['email']); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="phone">Phone Number *</label>
                <input type="text" id="phone" name="phone" class="form-control" value="<?php echo htmlspecialchars($edit_builder['phone']); ?>" pattern="^\+?[0-9\s\-]{10,15}$" title="Please enter a valid 10-15 digit phone number" required>
            </div>
            
            <div class="form-group">
                <label for="address">Corporate Address</label>
                <textarea id="address" name="address" class="form-control" style="height: 100px; resize: vertical;"><?php echo htmlspecialchars($edit_builder['address'] ?? ''); ?></textarea>
            </div>
            
            <div style="display: flex; gap: 1rem; margin-top: 0.5rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.5rem;">Save Changes</button>
                <a href="builders.php" class="btn btn-secondary" style="padding: 0.75rem 1.5rem; text-align: center;">Cancel</a>
            </div>
        </form>
    </div>

<!-- VIEW ACTION: VIEW BUILDER DETAILS -->
<?php elseif ($view_action === 'view' && $builder_details): ?>
    <div class="responsive-grid-1-2">
        
        <!-- Builder Profile Card -->
        <div class="glass-panel" style="padding: 2rem; display: flex; flex-direction: column; gap: 1.5rem;">
            <div style="text-align: center; padding-bottom: 1.5rem; border-bottom: 1px solid var(--border-glass);">
                <div style="width: 80px; height: 80px; background: rgba(59, 130, 246, 0.1); color: var(--accent); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1rem;">
                    <svg width="40" height="40" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                    </svg>
                </div>
                <h2 style="font-size: 1.5rem; margin-bottom: 0.25rem; font-family: var(--font-heading);"><?php echo htmlspecialchars($builder_details['name']); ?></h2>
                <div style="font-size: 0.9rem; color: var(--text-secondary);"><?php echo htmlspecialchars($builder_details['company_name']); ?></div>
            </div>
            
            <div style="display: flex; flex-direction: column; gap: 1rem; font-size: 0.95rem;">
                <div>
                    <div style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">Work Email</div>
                    <div style="font-weight: 500; color: var(--text-primary); word-break: break-all;"><?php echo htmlspecialchars($builder_details['email']); ?></div>
                </div>
                <div>
                    <div style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">Phone Number</div>
                    <div style="font-weight: 500; color: var(--text-primary);"><?php echo htmlspecialchars($builder_details['phone']); ?></div>
                </div>
                <div>
                    <div style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">Corporate Address</div>
                    <div style="font-weight: 500; color: var(--text-primary); line-height: 1.4;"><?php echo nl2br(htmlspecialchars($builder_details['address'] ?: 'No address registered.')); ?></div>
                </div>
            </div>
            
            <div style="display: flex; gap: 1rem; margin-top: 1rem; padding-top: 1.5rem; border-top: 1px solid var(--border-glass);">
                <a href="builders.php?action=edit&id=<?php echo $builder_details['id']; ?>" class="btn btn-primary" style="flex: 1; justify-content: center;">Edit Profile</a>
                <form action="builders.php" method="POST" onsubmit="return confirm('Permanently remove this builder profile? All associated projects and units will also be deleted.');" style="flex: 1; display: flex;">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?php echo $builder_details['id']; ?>">
                    <button type="submit" class="btn btn-danger" style="width: 100%; justify-content: center;">Delete</button>
                </form>
            </div>
        </div>
        
        <!-- Associated Projects Card -->
        <div class="glass-panel" style="padding: 2rem; display: flex; flex-direction: column; gap: 1.5rem;">
            <h3 style="font-size: 1.25rem; font-family: var(--font-heading);">Projects under construction / management</h3>
            
            <div class="table-container">
                <table class="custom-table">
                    <thead>
                        <tr>
                            <th>Project Scheme</th>
                            <th>Location</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($associated_projects)): ?>
                            <tr>
                                <td colspan="3" style="text-align: center; color: var(--text-muted); padding: 3rem 0;">No active projects registered under this builder.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($associated_projects as $proj): ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 600; color: var(--text-primary);"><?php echo htmlspecialchars($proj['name']); ?></div>
                                    </td>
                                    <td><?php echo htmlspecialchars($proj['location']); ?></td>
                                    <td>
                                        <?php
                                        $status = $proj['status'];
                                        $badge = 'badge-info';
                                        if ($status === 'Completed') $badge = 'badge-success';
                                        if ($status === 'Ongoing') $badge = 'badge-warning';
                                        ?>
                                        <span class="badge <?php echo $badge; ?>"><?php echo $status; ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
    </div>

<!-- VIEW ACTION: DEFAULT REGISTER LIST TABLE -->
<?php else: ?>
    <div class="glass-panel" style="padding: 2rem;">
        <!-- Search Bar -->
        <div style="margin-bottom: 1.5rem; display: flex; gap: 1rem; align-items: center; justify-content: space-between; flex-wrap: wrap;">
            <form action="builders.php" method="GET" style="display: flex; gap: 0.5rem; width: 100%; max-width: 450px;">
                <div style="position: relative; flex-grow: 1;">
                    <input type="text" name="q" class="form-control" placeholder="Search builders, company, phone..." value="<?php echo htmlspecialchars($search_query); ?>" style="width: 100%; padding-right: 2.5rem; padding-top: 0.65rem; padding-bottom: 0.65rem;">
                    <?php if ($search_query !== ''): ?>
                        <a href="builders.php" style="position: absolute; right: 0.75rem; top: 50%; transform: translateY(-50%); color: var(--text-secondary); display: flex; align-items: center;" title="Clear search">
                            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </a>
                    <?php endif; ?>
                </div>
                <button type="submit" class="btn btn-primary" style="padding: 0.65rem 1.25rem;">Search</button>
            </form>
            <?php if ($search_query !== ''): ?>
                <div style="font-size: 0.85rem; color: var(--text-secondary);">
                    Found <?php echo count($builders); ?> results for "<strong><?php echo htmlspecialchars($search_query); ?></strong>"
                </div>
            <?php endif; ?>
        </div>

        <div class="table-container">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Builder & Company</th>
                        <th>Email Contact</th>
                        <th>Phone</th>
                        <th>Corporate Office</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($builders)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 4rem 0;">No partner builders registered in database.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($builders as $builder): ?>
                            <tr>
                                <td>
                                    <a href="builders.php?action=view&id=<?php echo $builder['id']; ?>" style="text-decoration: none;">
                                        <div style="font-weight: 600; color: var(--accent); transition: color 0.2s ease; cursor: pointer;" onmouseover="this.style.color='var(--accent-hover)'" onmouseout="this.style.color='var(--accent)'"><?php echo htmlspecialchars($builder['name']); ?></div>
                                    </a>
                                    <div style="font-size: 0.8rem; color: var(--text-secondary); margin-top: 0.2rem;"><?php echo htmlspecialchars($builder['company_name']); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars($builder['email']); ?></td>
                                <td><?php echo htmlspecialchars($builder['phone']); ?></td>
                                <td style="font-size: 0.85rem; max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo htmlspecialchars($builder['address'] ?? ''); ?>">
                                    <?php echo htmlspecialchars($builder['address'] ?: 'Not Provided'); ?>
                                </td>
                                <td style="text-align: right;">
                                    <div style="display: inline-flex; gap: 0.5rem; justify-content: flex-end;">
                                        <a href="builders.php?action=view&id=<?php echo $builder['id']; ?>" class="btn btn-primary" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">View</a>
                                        <a href="builders.php?action=edit&id=<?php echo $builder['id']; ?>" class="btn btn-secondary" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">Edit</a>
                                        
                                        <!-- Plain Form Delete Submit -->
                                        <form action="builders.php" method="POST" onsubmit="return confirm('Permanently remove this builder profile? All associated projects and units will also be deleted.');" style="display: inline;">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $builder['id']; ?>">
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
