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
 * Real Estate Project Management System - Properties Module
 */

require_once __DIR__ . '/../config/database.php';

$success_msg = '';
$error_msg = '';

// Handle POST actions (Mutations)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. ADD PROPERTY
    if ($action === 'create') {
        $project_id = intval($_POST['project_id'] ?? 0);
        $property_number = trim($_POST['property_number'] ?? '');
        $property_type = trim($_POST['property_type'] ?? 'Flat');
        $area = floatval($_POST['area'] ?? 0.0);
        $price = floatval($_POST['price'] ?? 0.0);
        $availability = trim($_POST['availability'] ?? 'Available');

        if (empty($project_id) || empty($property_number) || empty($property_type)) {
            $error_msg = "Please fill in all required fields.";
        } elseif ($area <= 0) {
            $error_msg = "Property area must be a positive number greater than 0.";
        } elseif ($price <= 0) {
            $error_msg = "Pricing cost must be a positive number greater than 0.";
        } else {
            // Check for duplicate property number in the same project
            $stmt_check = $conn->prepare("SELECT id FROM properties WHERE property_number = ? AND project_id = ? AND user_id = ?");
            $stmt_check->bind_param("sii", $property_number, $project_id, $_SESSION['user_id']);
            $stmt_check->execute();
            $res_check = $stmt_check->get_result();
            if ($res_check->num_rows > 0) {
                $error_msg = "Error: This property number is already registered under the selected project.";
            } else {
                $stmt = $conn->prepare("INSERT INTO properties (project_id, property_number, property_type, area, price, availability, user_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("issddsi", $project_id, $property_number, $property_type, $area, $price, $availability, $_SESSION['user_id']);
                if ($stmt->execute()) {
                    header("Location: properties.php?success=added");
                    exit;
                } else {
                    $error_msg = "Error listing property: " . $conn->error;
                }
                $stmt->close();
            }
            $stmt_check->close();
        }
    }

    // 2. UPDATE PROPERTY
    if ($action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $project_id = intval($_POST['project_id'] ?? 0);
        $property_number = trim($_POST['property_number'] ?? '');
        $property_type = trim($_POST['property_type'] ?? '');
        $area = floatval($_POST['area'] ?? 0.0);
        $price = floatval($_POST['price'] ?? 0.0);
        $availability = trim($_POST['availability'] ?? '');

        if (!$id || empty($project_id) || empty($property_number) || empty($property_type) || empty($availability)) {
            $error_msg = "Please fill in all required fields.";
        } elseif ($area <= 0) {
            $error_msg = "Property area must be a positive number greater than 0.";
        } elseif ($price <= 0) {
            $error_msg = "Pricing cost must be a positive number greater than 0.";
        } else {
            // Check for duplicate property number in the same project excluding current ID
            $stmt_check = $conn->prepare("SELECT id FROM properties WHERE property_number = ? AND project_id = ? AND id != ? AND user_id = ?");
            $stmt_check->bind_param("siii", $property_number, $project_id, $id, $_SESSION['user_id']);
            $stmt_check->execute();
            $res_check = $stmt_check->get_result();
            if ($res_check->num_rows > 0) {
                $error_msg = "Error: Another unit with this property number already exists in this project.";
            } else {
                $stmt = $conn->prepare("UPDATE properties SET project_id = ?, property_number = ?, property_type = ?, area = ?, price = ?, availability = ? WHERE id = ?");
                $stmt->bind_param("issddsi", $project_id, $property_number, $property_type, $area, $price, $availability, $id);
                if ($stmt->execute()) {
                    header("Location: properties.php?success=updated");
                    exit;
                } else {
                    $error_msg = "Error updating property: " . $conn->error;
                }
                $stmt->close();
            }
            $stmt_check->close();
        }
    }

    // 3. DELETE PROPERTY
    if ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $conn->prepare("DELETE FROM properties WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                header("Location: properties.php?success=deleted");
                exit;
            } else {
                $error_msg = "Error deleting property: " . $conn->error;
            }
            $stmt->close();
        }
    }
}

// Success message translation
$success_code = $_GET['success'] ?? '';
if ($success_code === 'added')
    $success_msg = "Property listing added successfully!";
if ($success_code === 'updated')
    $success_msg = "Property details updated successfully!";
if ($success_code === 'deleted')
    $success_msg = "Property listing and associated booking ledger deleted!";

// Retrieve parameters for view modes
$view_action = $_GET['action'] ?? 'list';
$edit_property = null;
$property_details = null;
$active_booking = null;
$search_query = trim($_GET['q'] ?? '');
$availability_filter = trim($_GET['availability'] ?? '');
$type_filter = trim($_GET['type'] ?? '');

if ($view_action === 'edit') {
    $edit_id = intval($_GET['id'] ?? 0);
    if ($edit_id) {
        $res = $conn->query("SELECT * FROM properties WHERE id = $edit_id");
        $edit_property = $res->fetch_assoc();
        if (!$edit_property) {
            header("Location: properties.php");
            exit;
        }
    }
}

if ($view_action === 'view') {
    $view_id = intval($_GET['id'] ?? 0);
    if ($view_id) {
        // Fetch property details with project and builder information
        $res = $conn->query("
            SELECT p.*, pr.name as project_name, pr.location as project_location, pr.status as project_status, b.name as builder_name, b.company_name as builder_company 
            FROM properties p
            JOIN projects pr ON p.project_id = pr.id
            JOIN builders b ON pr.builder_id = b.id
            WHERE p.id = $view_id
        ");
        $property_details = $res->fetch_assoc();
        if (!$property_details) {
            header("Location: properties.php");
            exit;
        }

        // Fetch booking info if booked
        if ($property_details['availability'] === 'Booked') {
            $book_res = $conn->query("
                SELECT * FROM bookings 
                WHERE property_id = $view_id
                ORDER BY created_at DESC LIMIT 1
            ");
            if ($book_res) {
                $active_booking = $book_res->fetch_assoc();
                $book_res->free();
            }
        }
    }
}

// Fetch active projects for dropdown
$projects = [];
if ($res = $conn->query("SELECT id, name FROM projects ORDER BY name ASC")) {
    while ($row = $res->fetch_assoc()) {
        $projects[] = $row;
    }
    $res->free();
}

// Fetch all properties with project joins (with search & filters)
$properties = [];
$conditions = [];
$params = [];
$types = "";

if ($search_query !== '') {
    $conditions[] = "(p.property_number LIKE ? OR pr.name LIKE ? OR p.property_type LIKE ?)";
    $like_term = '%' . $search_query . '%';
    $params[] = $like_term;
    $params[] = $like_term;
    $params[] = $like_term;
    $types .= "sss";
}

if ($availability_filter !== '') {
    $conditions[] = "p.availability = ?";
    $params[] = $availability_filter;
    $types .= "s";
}

if ($type_filter !== '') {
    $conditions[] = "p.property_type = ?";
    $params[] = $type_filter;
    $types .= "s";
}

$prop_sql = "
    SELECT p.*, pr.name as project_name 
    FROM properties p
    JOIN projects pr ON p.project_id = pr.id
";

if (!empty($conditions)) {
    $prop_sql .= " WHERE " . implode(" AND ", $conditions);
}
$prop_sql .= " ORDER BY pr.name ASC, p.property_number ASC";

if ($types !== '') {
    $stmt = $conn->prepare($prop_sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $properties[] = $row;
    }
    $stmt->close();
} else {
    if ($res = $conn->query($prop_sql)) {
        while ($row = $res->fetch_assoc()) {
            $properties[] = $row;
        }
        $res->free();
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-title-area">
    <div>
        <h1 style="font-size: 2rem; margin-bottom: 0.25rem;">Property Catalog</h1>
        <p>Manage individual units, layout sizes, commercial shops, pricing structures, and availability status.</p>
    </div>

    <?php if ($view_action === 'list'): ?>
        <div style="display: flex; gap: 0.75rem;">
            <button onclick="window.print();" class="btn btn-secondary no-print">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"
                    style="margin-right: 0.25rem;">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                <span>Print List</span>
            </button>
            <a href="properties.php?action=add" class="btn btn-primary">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Add Property</span>
            </a>
        </div>
    <?php else: ?>
        <a href="properties.php" class="btn btn-secondary">
            <span>Back to Catalog</span>
        </a>
    <?php endif; ?>
</div>

<!-- Alerts Panel -->
<?php if ($success_msg): ?>
    <div
        style="background: var(--success-bg); border: 1px solid rgba(16, 185, 129, 0.2); padding: 0.85rem 1.25rem; border-radius: var(--radius-sm); color: #10b981; margin-bottom: 1.5rem; font-size: 0.9rem;">
        <?php echo htmlspecialchars($success_msg); ?>
    </div>
<?php endif; ?>
<?php if ($error_msg): ?>
    <div
        style="background: var(--danger-bg); border: 1px solid rgba(239, 68, 68, 0.2); padding: 0.85rem 1.25rem; border-radius: var(--radius-sm); color: #ef4444; margin-bottom: 1.5rem; font-size: 0.9rem;">
        <?php echo htmlspecialchars($error_msg); ?>
    </div>
<?php endif; ?>

<!-- VIEW ACTION: ADD PROPERTY FORM -->
<?php if ($view_action === 'add'): ?>
    <div class="glass-panel" style="padding: 2rem; max-width: 600px;">
        <h2 style="margin-bottom: 1.5rem; font-size: 1.25rem; font-family: var(--font-heading);">Add New Property Unit</h2>
        <form action="properties.php" method="POST" style="display: flex; flex-direction: column; gap: 1.25rem;">
            <input type="hidden" name="action" value="create">

            <div class="form-group">
                <label for="project_id">Parent Project Scheme *</label>
                <select id="project_id" name="project_id" class="form-control" required>
                    <option value="" disabled selected>Select Project...</option>
                    <?php foreach ($projects as $pr): ?>
                        <option value="<?php echo $pr['id']; ?>"><?php echo htmlspecialchars($pr['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="property_number">Property Number *</label>
                <input type="text" id="property_number" name="property_number" class="form-control"
                    placeholder="e.g. Tower A-102" required>
            </div>

            <div class="form-group">
                <label for="property_type">Property Type *</label>
                <select id="property_type" name="property_type" class="form-control" required>
                    <option value="Flat">Flat</option>
                    <option value="Shop">Shop</option>
                    <option value="Office">Office</option>
                </select>
            </div>

            <div class="form-group">
                <label for="area">Super Area (Sq.Ft) *</label>
                <input type="number" step="0.01" min="0.01" id="area" name="area" class="form-control"
                    placeholder="e.g. 1250.00" required>
            </div>

            <div class="form-group">
                <label for="price">Pricing Cost (₹) *</label>
                <input type="number" step="0.01" min="0.01" id="price" name="price" class="form-control"
                    placeholder="e.g. 85000.00" required>
            </div>

            <div class="form-group">
                <label for="availability">Availability Status *</label>
                <select id="availability" name="availability" class="form-control" required>
                    <option value="Available">Available</option>
                    <option value="Booked">Booked (Hold)</option>
                </select>
            </div>

            <div style="display: flex; gap: 1rem; margin-top: 0.5rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.5rem;">List Property</button>
                <a href="properties.php" class="btn btn-secondary"
                    style="padding: 0.75rem 1.5rem; text-align: center;">Cancel</a>
            </div>
        </form>
    </div>

    <!-- VIEW ACTION: EDIT PROPERTY FORM -->
<?php elseif ($view_action === 'edit' && $edit_property): ?>
    <div class="glass-panel" style="padding: 2rem; max-width: 600px;">
        <h2 style="margin-bottom: 1.5rem; font-size: 1.25rem; font-family: var(--font-heading);">Edit Property Details</h2>
        <form action="properties.php" method="POST" style="display: flex; flex-direction: column; gap: 1.25rem;">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" value="<?php echo $edit_property['id']; ?>">

            <div class="form-group">
                <label for="project_id">Parent Project Scheme *</label>
                <select id="project_id" name="project_id" class="form-control" required>
                    <option value="" disabled>Select Project...</option>
                    <?php foreach ($projects as $pr): ?>
                        <option value="<?php echo $pr['id']; ?>" <?php echo $edit_property['project_id'] == $pr['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($pr['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="property_number">Property Number *</label>
                <input type="text" id="property_number" name="property_number" class="form-control"
                    value="<?php echo htmlspecialchars($edit_property['property_number']); ?>" required>
            </div>

            <div class="form-group">
                <label for="property_type">Property Type *</label>
                <select id="property_type" name="property_type" class="form-control" required>
                    <option value="Flat" <?php echo $edit_property['property_type'] === 'Flat' ? 'selected' : ''; ?>>Flat
                    </option>
                    <option value="Shop" <?php echo $edit_property['property_type'] === 'Shop' ? 'selected' : ''; ?>>Shop
                    </option>
                    <option value="Office" <?php echo $edit_property['property_type'] === 'Office' ? 'selected' : ''; ?>>
                        Office</option>
                </select>
            </div>

            <div class="form-group">
                <label for="area">Super Area (Sq.Ft) *</label>
                <input type="number" step="0.01" min="0.01" id="area" name="area" class="form-control"
                    value="<?php echo htmlspecialchars($edit_property['area']); ?>" required>
            </div>

            <div class="form-group">
                <label for="price">Pricing Cost (₹) *</label>
                <input type="number" step="0.01" min="0.01" id="price" name="price" class="form-control"
                    value="<?php echo htmlspecialchars($edit_property['price']); ?>" required>
            </div>

            <div class="form-group">
                <label for="availability">Availability Status *</label>
                <select id="availability" name="availability" class="form-control" required>
                    <option value="Available" <?php echo $edit_property['availability'] === 'Available' ? 'selected' : ''; ?>>
                        Available</option>
                    <option value="Booked" <?php echo $edit_property['availability'] === 'Booked' ? 'selected' : ''; ?>>Booked
                        (Hold)</option>
                </select>
            </div>

            <div style="display: flex; gap: 1rem; margin-top: 0.5rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.5rem;">Save Changes</button>
                <a href="properties.php" class="btn btn-secondary"
                    style="padding: 0.75rem 1.5rem; text-align: center;">Cancel</a>
            </div>
        </form>
    </div>

    <!-- VIEW ACTION: VIEW PROPERTY DETAILS -->
<?php elseif ($view_action === 'view' && $property_details): ?>
    <div class="responsive-grid-1-2">

        <!-- Property Profile Details Card -->
        <div class="glass-panel" style="padding: 2rem; display: flex; flex-direction: column; gap: 1.5rem;">
            <div style="text-align: center; padding-bottom: 1.5rem; border-bottom: 1px solid var(--border-glass);">
                <div
                    style="width: 80px; height: 80px; background: rgba(16, 185, 129, 0.1); color: var(--success); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1rem;">
                    <svg width="40" height="40" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                    </svg>
                </div>
                <h2 style="font-size: 1.5rem; margin-bottom: 0.25rem; font-family: var(--font-heading);">
                    <?php echo htmlspecialchars($property_details['property_number']); ?>
                </h2>
                <div style="font-size: 0.9rem; color: var(--text-secondary);">
                    <?php echo htmlspecialchars($property_details['project_name']); ?>
                </div>
            </div>

            <div style="display: flex; flex-direction: column; gap: 1rem; font-size: 0.95rem;">
                <div>
                    <div
                        style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                        Property Type</div>
                    <div><span class="badge badge-info"><?php echo $property_details['property_type']; ?></span></div>
                </div>
                <div>
                    <div
                        style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                        Super Area</div>
                    <div style="font-weight: 500; color: var(--text-primary);">
                        <?php echo number_format($property_details['area'], 2); ?> Sq.Ft
                    </div>
                </div>
                <div>
                    <div
                        style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                        Pricing Cost</div>
                    <div style="font-weight: 600; color: var(--text-primary); font-size: 1.1rem;">
                        ₹<?php echo number_format($property_details['price'], 2); ?></div>
                </div>
                <div>
                    <div
                        style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                        Availability Status</div>
                    <div style="margin-top: 0.25rem;">
                        <?php
                        $avail = $property_details['availability'];
                        $p_badge = 'badge-success';
                        if ($avail === 'Booked')
                            $p_badge = 'badge-danger';
                        ?>
                        <span class="badge <?php echo $p_badge; ?>"><?php echo $avail; ?></span>
                    </div>
                </div>
            </div>

            <div
                style="display: flex; gap: 1rem; margin-top: 1rem; padding-top: 1.5rem; border-top: 1px solid var(--border-glass);">
                <a href="properties.php?action=edit&id=<?php echo $property_details['id']; ?>" class="btn btn-primary"
                    style="flex: 1; justify-content: center;">Edit Unit</a>
                <form action="properties.php" method="POST"
                    onsubmit="return confirm('Permanently delete this property inventory listing? Any booking ledger assigned to it will be deleted.');"
                    style="flex: 1; display: flex;">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?php echo $property_details['id']; ?>">
                    <button type="submit" class="btn btn-danger"
                        style="width: 100%; justify-content: center;">Delete</button>
                </form>
            </div>
        </div>

        <!-- Related Context Details -->
        <div style="display: flex; flex-direction: column; gap: 2rem;">
            <!-- Project Context -->
            <div class="glass-panel" style="padding: 2rem;">
                <h3 style="font-size: 1.25rem; font-family: var(--font-heading); margin-bottom: 1.25rem;">Project &
                    Developer Details</h3>
                <div class="responsive-grid-1-1" style="gap: 1.5rem; font-size: 0.95rem;">
                    <div>
                        <div
                            style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                            Project Scheme</div>
                        <div style="font-weight: 500;">
                            <a href="projects.php?action=view&id=<?php echo $property_details['project_id']; ?>"
                                style="color: var(--accent); text-decoration: none;">
                                <?php echo htmlspecialchars($property_details['project_name']); ?>
                            </a>
                        </div>
                    </div>
                    <div>
                        <div
                            style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                            Developer Partner</div>
                        <div style="font-weight: 500;">
                            <?php echo htmlspecialchars($property_details['builder_name']); ?><br>
                            <span
                                style="font-size: 0.8rem; color: var(--text-secondary);"><?php echo htmlspecialchars($property_details['builder_company']); ?></span>
                        </div>
                    </div>
                    <div>
                        <div
                            style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                            Project Location</div>
                        <div style="font-weight: 500;">
                            <?php echo htmlspecialchars($property_details['project_location']); ?>
                        </div>
                    </div>
                    <div>
                        <div
                            style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                            Project Status</div>
                        <div style="margin-top: 0.25rem;">
                            <?php
                            $proj_stat = $property_details['project_status'];
                            $ps_badge = 'badge-info';
                            if ($proj_stat === 'Completed')
                                $ps_badge = 'badge-success';
                            if ($proj_stat === 'Ongoing')
                                $ps_badge = 'badge-warning';
                            ?>
                            <span class="badge <?php echo $ps_badge; ?>"><?php echo $proj_stat; ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Booking Context (Show only if Booked) -->
            <?php if ($property_details['availability'] === 'Booked' && $active_booking): ?>
                <div class="glass-panel" style="padding: 2rem;">
                    <h3
                        style="font-size: 1.25rem; font-family: var(--font-heading); margin-bottom: 1.25rem; color: var(--danger);">
                        Active Client Reservation</h3>
                    <div class="responsive-grid-1-1" style="gap: 1.5rem; font-size: 0.95rem;">
                        <div>
                            <div
                                style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                                Client Name</div>
                            <div style="font-weight: 600; color: var(--text-primary);">
                                <?php echo htmlspecialchars($active_booking['customer_name']); ?>
                            </div>
                        </div>
                        <div>
                            <div
                                style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                                Contact Number</div>
                            <div style="font-weight: 500; color: var(--text-primary);">
                                <?php echo htmlspecialchars($active_booking['customer_phone']); ?>
                            </div>
                        </div>
                        <div>
                            <div
                                style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                                Booking Date</div>
                            <div style="font-weight: 500;"><?php echo htmlspecialchars($active_booking['booking_date']); ?>
                            </div>
                        </div>
                        <div>
                            <div
                                style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                                Down Payment Deposit</div>
                            <div style="font-weight: 600; color: var(--success); font-size: 1.05rem;">
                                ₹<?php echo number_format($active_booking['booking_amount'], 2); ?></div>
                        </div>
                        <div>
                            <div
                                style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                                Deposit Status</div>
                            <div style="margin-top: 0.25rem;">
                                <?php
                                $pay_status = $active_booking['payment_status'];
                                $pay_badge = 'badge-warning';
                                if ($pay_status === 'Paid')
                                    $pay_badge = 'badge-success';
                                ?>
                                <span class="badge <?php echo $pay_badge; ?>"><?php echo $pay_status; ?></span>
                            </div>
                        </div>
                        <div>
                            <div
                                style="font-size: 0.75rem; color: var(--text-secondary); text-transform: uppercase; margin-bottom: 0.25rem;">
                                Redirection Link</div>
                            <div style="margin-top: 0.25rem;">
                                <a href="bookings.php?action=edit&id=<?php echo $active_booking['id']; ?>"
                                    style="color: var(--accent); font-size: 0.85rem; text-decoration: none;">View Booking
                                    Details →</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- VIEW ACTION: DEFAULT LIST GRID TABLE -->
<?php else: ?>
    <div class="glass-panel" style="padding: 2rem;">
        <!-- Search and Filters Bar -->
        <div
            style="margin-bottom: 1.5rem; display: flex; gap: 1rem; align-items: center; justify-content: space-between; flex-wrap: wrap;">
            <form action="properties.php" method="GET"
                style="display: flex; gap: 0.75rem; flex-wrap: wrap; width: 100%; max-width: 900px;">
                <div style="position: relative; flex-grow: 1; min-width: 250px;">
                    <input type="text" name="q" class="form-control" placeholder="Search property number, project name..."
                        value="<?php echo htmlspecialchars($search_query); ?>"
                        style="width: 100%; padding-right: 2.5rem; padding-top: 0.65rem; padding-bottom: 0.65rem;">
                    <?php if ($search_query !== '' || $availability_filter !== '' || $type_filter !== ''): ?>
                        <a href="properties.php"
                            style="position: absolute; right: 0.75rem; top: 50%; transform: translateY(-50%); color: var(--text-secondary); display: flex; align-items: center;"
                            title="Clear filters">
                            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </a>
                    <?php endif; ?>
                </div>

                <div style="min-width: 150px;">
                    <select name="type" class="form-control"
                        style="padding-top: 0.65rem; padding-bottom: 0.65rem; width: 100%;">
                        <option value="">All Types</option>
                        <option value="Flat" <?php echo $type_filter === 'Flat' ? 'selected' : ''; ?>>Flat</option>
                        <option value="Shop" <?php echo $type_filter === 'Shop' ? 'selected' : ''; ?>>Shop</option>
                        <option value="Office" <?php echo $type_filter === 'Office' ? 'selected' : ''; ?>>Office</option>
                    </select>
                </div>

                <div style="min-width: 160px;">
                    <select name="availability" class="form-control"
                        style="padding-top: 0.65rem; padding-bottom: 0.65rem; width: 100%;">
                        <option value="">All Availabilities</option>
                        <option value="Available" <?php echo $availability_filter === 'Available' ? 'selected' : ''; ?>>
                            Available</option>
                        <option value="Booked" <?php echo $availability_filter === 'Booked' ? 'selected' : ''; ?>>Booked
                            (Hold)</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary" style="padding: 0.65rem 1.25rem;">Apply Filters</button>
            </form>

            <?php if ($search_query !== '' || $availability_filter !== '' || $type_filter !== ''): ?>
                <div style="font-size: 0.85rem; color: var(--text-secondary);">
                    Found <?php echo count($properties); ?> results matching filters.
                </div>
            <?php endif; ?>
        </div>

        <div class="table-container">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Photo</th>
                        <th>Project & Property Number</th>
                        <th>Property Type</th>
                        <th>Super Area (Sq.Ft)</th>
                        <th>Pricing Cost</th>
                        <th>Status</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($properties)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 4rem 0;">No property
                                inventory items registered in catalog.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($properties as $prop): ?>
                            <?php
                            $prop_img = !empty($prop['image_url']) ? $prop['image_url'] : 'https://images.unsplash.com/photo-1600596542815-ffad4c1539a9?auto=format&fit=crop&w=800&q=80';
                            $floor_plan = !empty($prop['floor_plan_url']) ? $prop['floor_plan_url'] : 'https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=800&q=80';
                            $avail = $prop['availability'];
                            $badge = 'badge-success';
                            if ($avail === 'Booked')
                                $badge = 'badge-danger';
                            ?>
                            <tr>
                                <td>
                                    <img src="<?php echo htmlspecialchars($prop_img); ?>" alt="Thumb"
                                        style="width: 50px; height: 38px; object-fit: cover; border-radius: 4px; border: 1px solid var(--border-glass); cursor: pointer;"
                                        onclick="openAdminPropertyModal('<?php echo htmlspecialchars(addslashes($prop['property_number'])); ?>', '<?php echo htmlspecialchars(addslashes($prop['project_name'])); ?>', '<?php echo htmlspecialchars(addslashes($prop['property_type'])); ?>', '<?php echo number_format($prop['area'], 2); ?>', '₹<?php echo number_format($prop['price'], 2); ?>', '<?php echo htmlspecialchars($avail); ?>', '<?php echo htmlspecialchars($prop_img); ?>', '<?php echo htmlspecialchars($floor_plan); ?>')">
                                </td>
                                <td>
                                    <a href="properties.php?action=view&id=<?php echo $prop['id']; ?>"
                                        style="text-decoration: none;">
                                        <div style="font-weight: 600; color: var(--accent); transition: color 0.2s ease; cursor: pointer;"
                                            onmouseover="this.style.color='var(--accent-hover)'"
                                            onmouseout="this.style.color='var(--accent)'">
                                            <?php echo htmlspecialchars($prop['property_number']); ?>
                                        </div>
                                    </a>
                                    <div style="font-size: 0.8rem; color: var(--text-secondary); margin-top: 0.2rem;">
                                        <?php echo htmlspecialchars($prop['project_name']); ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-info"><?php echo $prop['property_type']; ?></span>
                                </td>
                                <td><?php echo number_format($prop['area'], 2); ?> Sq.Ft</td>
                                <td>
                                    <span
                                        style="font-weight: 600; color: #38bdf8;">₹<?php echo number_format($prop['price'], 2); ?></span>
                                </td>
                                <td>
                                    <span class="badge <?php echo $badge; ?>"><?php echo $avail; ?></span>
                                </td>
                                <td style="text-align: right;">
                                    <div style="display: inline-flex; gap: 0.5rem; justify-content: flex-end;">
                                        <button type="button" class="btn btn-secondary"
                                            style="padding: 0.4rem 0.6rem; font-size: 0.8rem;"
                                            onclick="openAdminPropertyModal('<?php echo htmlspecialchars(addslashes($prop['property_number'])); ?>', '<?php echo htmlspecialchars(addslashes($prop['project_name'])); ?>', '<?php echo htmlspecialchars(addslashes($prop['property_type'])); ?>', '<?php echo number_format($prop['area'], 2); ?>', '₹<?php echo number_format($prop['price'], 2); ?>', '<?php echo htmlspecialchars($avail); ?>', '<?php echo htmlspecialchars($prop_img); ?>', '<?php echo htmlspecialchars($floor_plan); ?>')">
                                            🖼️ View Media
                                        </button>
                                        <a href="properties.php?action=view&id=<?php echo $prop['id']; ?>" class="btn btn-primary"
                                            style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">View</a>
                                        <a href="properties.php?action=edit&id=<?php echo $prop['id']; ?>" class="btn btn-secondary"
                                            style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">Edit</a>

                                        <form action="properties.php" method="POST"
                                            onsubmit="return confirm('Permanently delete this property inventory listing? Any booking ledger assigned to it will be deleted.');"
                                            style="display: inline;">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $prop['id']; ?>">
                                            <button type="submit" class="btn btn-danger btn-icon" style="padding: 0.4rem;">
                                                <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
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

<!-- ESTATOR / ADMIN SALES DECK MODAL -->
<div id="adminShowcaseModal" class="modal-backdrop"
    style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background: rgba(0,0,0,0.85); backdrop-filter: blur(12px); z-index: 9999; align-items: center; justify-content: center; padding: 1.5rem;">
    <div class="glass-panel"
        style="width: 100%; max-width: 1050px; max-height: 92vh; overflow-y: auto; padding: 2rem; position: relative; border-radius: var(--radius-md); animation: modalFadeIn 0.3s ease;">
        <button type="button" onclick="closeAdminPropertyModal()"
            style="position: absolute; top: 1rem; right: 1rem; background: rgba(255,255,255,0.15); border: none; color: #fff; width: 38px; height: 38px; border-radius: 50%; cursor: pointer; font-size: 1.2rem; display: flex; align-items: center; justify-content: center; z-index: 10;">✕</button>

        <div
            style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1.25rem; padding-right: 2.5rem;">
            <div>
                <h2 id="admModalPropUnit"
                    style="font-size: 1.75rem; color: var(--text-primary); font-family: var(--font-heading); margin-bottom: 0.2rem;">
                    Property Preview</h2>
                <div id="admModalProjName" style="color: var(--accent); font-weight: 600; font-size: 1rem;">Project Name
                </div>
            </div>
            <div id="admModalPriceTag" style="font-size: 1.75rem; font-weight: 700; color: #38bdf8;">₹0.00</div>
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
                    onclick="openFullScreenViewer(document.getElementById('admModalMainImg').src, 'Elevation Photo')">
                    <img id="admModalMainImg" src="" alt="Property View"
                        style="width: 100%; height: 100%; object-fit: cover; transition: transform 0.4s ease;"
                        onmouseover="this.style.transform='scale(1.04)'" onmouseout="this.style.transform='scale(1)'">
                    <div
                        style="position: absolute; bottom: 8px; right: 8px; background: rgba(0,0,0,0.7); backdrop-filter: blur(4px); padding: 0.35rem 0.65rem; border-radius: 4px; font-size: 0.75rem; color: #fff;">
                        🔍 Fullscreen Preview</div>
                </div>
                <div style="padding: 0.65rem; background: rgba(0,0,0,0.3); display: flex; gap: 0.5rem;">
                    <button type="button" class="btn btn-secondary"
                        style="flex: 1; font-size: 0.8rem; padding: 0.45rem; justify-content: center;"
                        onclick="openFullScreenViewer(document.getElementById('admModalMainImg').src, 'Elevation Photo')">
                        🔍 View Image
                    </button>
                    <button type="button" class="btn btn-primary"
                        style="flex: 1; font-size: 0.8rem; padding: 0.45rem; justify-content: center;"
                        onclick="downloadImageFile(document.getElementById('admModalMainImg').src, 'Property_Elevation.jpg')">
                        ⬇️ Download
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
                    onclick="openFullScreenViewer(document.getElementById('admModalFloorPlanImg').src, 'Floor Plan Layout')">
                    <img id="admModalFloorPlanImg" src="" alt="Floor Plan"
                        style="width: 100%; height: 100%; object-fit: cover; transition: transform 0.4s ease;"
                        onmouseover="this.style.transform='scale(1.04)'" onmouseout="this.style.transform='scale(1)'">
                    <div
                        style="position: absolute; bottom: 8px; right: 8px; background: rgba(0,0,0,0.7); backdrop-filter: blur(4px); padding: 0.35rem 0.65rem; border-radius: 4px; font-size: 0.75rem; color: #fff;">
                        🔍 Fullscreen Blueprint</div>
                </div>
                <div style="padding: 0.65rem; background: rgba(0,0,0,0.3); display: flex; gap: 0.5rem;">
                    <button type="button" class="btn btn-secondary"
                        style="flex: 1; font-size: 0.8rem; padding: 0.45rem; justify-content: center;"
                        onclick="openFullScreenViewer(document.getElementById('admModalFloorPlanImg').src, 'Floor Plan Layout')">
                        🔍 View Image
                    </button>
                    <button type="button" class="btn btn-primary"
                        style="flex: 1; font-size: 0.8rem; padding: 0.45rem; justify-content: center;"
                        onclick="downloadImageFile(document.getElementById('admModalFloorPlanImg').src, 'Property_FloorPlan.jpg')">
                        ⬇️ Download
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
                <strong id="admModalPropType" style="color: var(--text-primary); font-size: 1.1rem;">Flat</strong>
            </div>
            <div>
                <span
                    style="font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase; display: block;">Total
                    Super Area</span>
                <strong id="admModalArea" style="color: var(--text-primary); font-size: 1.1rem;">0 Sq.Ft</strong>
            </div>
            <div>
                <span
                    style="font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase; display: block;">Status</span>
                <span id="admModalAvailBadge" class="badge badge-success"
                    style="font-size: 0.85rem; padding: 0.3rem 0.75rem;">Available</span>
            </div>
        </div>

        <div style="display: flex; gap: 1rem; justify-content: flex-end;">
            <button type="button" class="btn btn-secondary" onclick="closeAdminPropertyModal()">Close Preview</button>
        </div>
    </div>
</div>

<!-- FULLSCREEN LIGHTBOX IMAGE VIEWER MODAL -->
<div id="fullScreenViewerModal"
    style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background: rgba(0,0,0,0.95); z-index: 10000; align-items: center; justify-content: center; flex-direction: column; padding: 2rem; backdrop-filter: blur(16px);">
    <button type="button" onclick="closeFullScreenViewer()"
        style="position: absolute; top: 1.5rem; right: 1.5rem; background: rgba(255,255,255,0.2); border: none; color: #fff; width: 44px; height: 44px; border-radius: 50%; font-size: 1.5rem; cursor: pointer; display: flex; align-items: center; justify-content: center; z-index: 10001;">✕</button>
    <div style="text-align: center; margin-bottom: 0.75rem;">
        <h3 id="fullScreenTitle" style="color: #fff; font-family: var(--font-heading); font-size: 1.25rem;">
            High-Resolution Image View</h3>
    </div>
    <div
        style="max-width: 92vw; max-height: 80vh; overflow: hidden; display: flex; align-items: center; justify-content: center;">
        <img id="fullScreenImg" src="" alt="High Res Preview"
            style="max-width: 92vw; max-height: 80vh; object-fit: contain; border-radius: 8px; box-shadow: 0 10px 40px rgba(0,0,0,0.9); border: 1px solid var(--border-glass);">
    </div>
    <div style="margin-top: 1.25rem; display: flex; gap: 1rem;">
        <button type="button" id="fullScreenDlBtn" class="btn btn-primary" style="padding: 0.6rem 1.5rem;" onclick="">
            ⬇️ Download HD Image File
        </button>
        <button type="button" class="btn btn-secondary" style="padding: 0.6rem 1.5rem;"
            onclick="closeFullScreenViewer()">
            Close Fullscreen
        </button>
    </div>
</div>

<script>
    function openAdminPropertyModal(unit, project, type, area, price, avail, mainImg, floorImg) {
        document.getElementById('admModalPropUnit').textContent = 'Unit ' + unit;
        document.getElementById('admModalProjName').textContent = '🏢 ' + project;
        document.getElementById('admModalPropType').textContent = type;
        document.getElementById('admModalArea').textContent = area + ' Sq.Ft';
        document.getElementById('admModalPriceTag').textContent = price;

        const badgeEl = document.getElementById('admModalAvailBadge');
        badgeEl.textContent = avail;
        badgeEl.className = 'badge ' + (avail === 'Booked' ? 'badge-danger' : 'badge-success');

        document.getElementById('admModalMainImg').src = mainImg;
        document.getElementById('admModalFloorPlanImg').src = floorImg;

        const modal = document.getElementById('adminShowcaseModal');
        modal.style.display = 'flex';
    }

    function closeAdminPropertyModal() {
        document.getElementById('adminShowcaseModal').style.display = 'none';
    }

    function openFullScreenViewer(imgSrc, title) {
        if (!imgSrc) return;
        document.getElementById('fullScreenImg').src = imgSrc;
        document.getElementById('fullScreenTitle').textContent = title || 'High-Resolution Property Media';

        const dlBtn = document.getElementById('fullScreenDlBtn');
        dlBtn.onclick = function () {
            downloadImageFile(imgSrc, (title ? title.replace(/\s+/g, '_') : 'property_image') + '.jpg');
        };

        const modal = document.getElementById('fullScreenViewerModal');
        modal.style.display = 'flex';
    }

    function closeFullScreenViewer() {
        document.getElementById('fullScreenViewerModal').style.display = 'none';
    }

    function downloadImageFile(url, filename) {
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
</script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>