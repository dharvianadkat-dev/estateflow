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
 * Real Estate Project Management System - Bookings Module
 */

require_once __DIR__ . '/../config/database.php';

$success_msg = '';
$error_msg = '';

// Handle POST actions (Mutations)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. CREATE BOOKING
    if ($action === 'create') {
        $customer_name = trim($_POST['customer_name'] ?? '');
        $customer_phone = trim($_POST['customer_phone'] ?? '');
        $property_id = intval($_POST['property_id'] ?? 0);
        $booking_date = trim($_POST['booking_date'] ?? '');
        $booking_amount = floatval($_POST['booking_amount'] ?? 0.0);
        $payment_status = trim($_POST['payment_status'] ?? 'Pending');

        if (empty($customer_name) || empty($customer_phone) || empty($property_id) || empty($booking_date)) {
            $error_msg = "Please fill in all required fields.";
        } elseif (!preg_match('/^\+?[0-9\s\-]{10,15}$/', $customer_phone)) {
            $error_msg = "Invalid phone number format. Please enter a valid 10-15 digit phone number.";
        } elseif ($booking_amount <= 0) {
            $error_msg = "Booking down payment amount must be a positive number greater than 0.";
        } elseif (strtotime($booking_date) === false) {
            $error_msg = "Invalid booking date. Please select a valid date.";
        } else {
            
            // Check if property is already booked
            $res = $conn->query("SELECT availability FROM properties WHERE id = $property_id");
            $prop = $res ? $res->fetch_assoc() : null;
            
            if ($prop && $prop['availability'] === 'Available') {
                // Begin manual transaction
                $conn->begin_transaction();
                
                $user_id = intval($_SESSION['user_id'] ?? 1);
                $stmt = $conn->prepare("INSERT INTO bookings (customer_name, customer_phone, property_id, booking_date, booking_amount, payment_status, user_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssisdsi", $customer_name, $customer_phone, $property_id, $booking_date, $booking_amount, $payment_status, $user_id);
                
                $stmt2 = $conn->prepare("UPDATE properties SET availability = 'Booked' WHERE id = ?");
                $stmt2->bind_param("i", $property_id);
                
                if ($stmt->execute() && $stmt2->execute()) {
                    $conn->commit();
                    header("Location: bookings.php?success=added");
                    exit;
                } else {
                    $conn->rollback();
                    $error_msg = "Error creating booking transaction: " . $conn->error;
                }
                $stmt->close();
                $stmt2->close();
            } else {
                $error_msg = "Error: The selected property unit is no longer available for booking.";
            }
        }
    }

    // 2. UPDATE BOOKING
    if ($action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $customer_name = trim($_POST['customer_name'] ?? '');
        $customer_phone = trim($_POST['customer_phone'] ?? '');
        $property_id = intval($_POST['property_id'] ?? 0);
        $booking_date = trim($_POST['booking_date'] ?? '');
        $booking_amount = floatval($_POST['booking_amount'] ?? 0.0);
        $payment_status = trim($_POST['payment_status'] ?? '');

        if (empty($id) || empty($customer_name) || empty($customer_phone) || empty($property_id) || empty($booking_date) || empty($payment_status)) {
            $error_msg = "Please fill in all required fields.";
        } elseif (!preg_match('/^\+?[0-9\s\-]{10,15}$/', $customer_phone)) {
            $error_msg = "Invalid phone number format. Please enter a valid 10-15 digit phone number.";
        } elseif ($booking_amount <= 0) {
            $error_msg = "Booking down payment amount must be a positive number greater than 0.";
        } elseif (strtotime($booking_date) === false) {
            $error_msg = "Invalid booking date. Please select a valid date.";
        } else {
            
            // Get existing booking details to see if property unit changed
            $res = $conn->query("SELECT property_id FROM bookings WHERE id = $id");
            $old_bk = $res ? $res->fetch_assoc() : null;
            
            if ($old_bk) {
                $old_property_id = intval($old_bk['property_id']);
                
                // If property unit changed, verify new is Available
                $allowed = true;
                if ($old_property_id !== $property_id) {
                    $res2 = $conn->query("SELECT availability FROM properties WHERE id = $property_id");
                    $prop2 = $res2 ? $res2->fetch_assoc() : null;
                    if (!$prop2 || $prop2['availability'] !== 'Available') {
                        $allowed = false;
                        $error_msg = "Error: The newly selected property unit is already booked.";
                    }
                }
                
                if ($allowed) {
                    $conn->begin_transaction();
                    
                    // Update booking details
                    $stmt = $conn->prepare("UPDATE bookings SET customer_name = ?, customer_phone = ?, property_id = ?, booking_date = ?, booking_amount = ?, payment_status = ? WHERE id = ?");
                    $stmt->bind_param("ssisdsi", $customer_name, $customer_phone, $property_id, $booking_date, $booking_amount, $payment_status, $id);
                    
                    $ok = $stmt->execute();
                    
                    // If property changed, set old to Available, and new to Booked
                    if ($ok && $old_property_id !== $property_id) {
                        $conn->query("UPDATE properties SET availability = 'Available' WHERE id = $old_property_id");
                        $conn->query("UPDATE properties SET availability = 'Booked' WHERE id = $property_id");
                    }
                    
                    if ($ok) {
                        $conn->commit();
                        header("Location: bookings.php?success=updated");
                        exit;
                    } else {
                        $conn->rollback();
                        $error_msg = "Error updating booking: " . $conn->error;
                    }
                    $stmt->close();
                }
            } else {
                $error_msg = "Booking record not found.";
            }
        }
    }

    // 3. CANCEL / DELETE BOOKING
    if ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        if ($id) {
            // Find property linked to this booking
            $res = $conn->query("SELECT property_id FROM bookings WHERE id = $id");
            $bk = $res ? $res->fetch_assoc() : null;
            
            if ($bk) {
                $property_id = intval($bk['property_id']);
                
                $conn->begin_transaction();
                
                $stmt = $conn->prepare("DELETE FROM bookings WHERE id = ?");
                $stmt->bind_param("i", $id);
                
                $stmt2 = $conn->prepare("UPDATE properties SET availability = 'Available' WHERE id = ?");
                $stmt2->bind_param("i", $property_id);
                
                if ($stmt->execute() && $stmt2->execute()) {
                    $conn->commit();
                    header("Location: bookings.php?success=deleted");
                    exit;
                } else {
                    $conn->rollback();
                    $error_msg = "Error canceling booking: " . $conn->error;
                }
                $stmt->close();
                $stmt2->close();
            }
        }
    }
}

// Success message translation
$success_code = $_GET['success'] ?? '';
if ($success_code === 'added') $success_msg = "Booking reservation completed successfully!";
if ($success_code === 'updated') $success_msg = "Booking ledger details updated successfully!";
if ($success_code === 'deleted') $success_msg = "Booking canceled and property listing released back to available!";

// Retrieve parameters for view modes
$view_action = $_GET['action'] ?? 'list';
$edit_booking = null;
$booking_details = null;
$search_query = trim($_GET['q'] ?? '');

if ($view_action === 'edit') {
    $edit_id = intval($_GET['id'] ?? 0);
    if ($edit_id) {
        $res = $conn->query("SELECT * FROM bookings WHERE id = $edit_id");
        $edit_booking = $res->fetch_assoc();
        if (!$edit_booking) {
            header("Location: bookings.php");
            exit;
        }
    }
}

if ($view_action === 'receipt') {
    $receipt_id = intval($_GET['id'] ?? 0);
    if ($receipt_id) {
        // Fetch booking with property, project, builder
        $res = $conn->query("
            SELECT b.*, p.property_number, p.property_type, p.area, p.price, pr.name as project_name, pr.location as project_location, bld.name as builder_name, bld.company_name as builder_company 
            FROM bookings b
            JOIN properties p ON b.property_id = p.id
            JOIN projects pr ON p.project_id = pr.id
            JOIN builders bld ON pr.builder_id = bld.id
            WHERE b.id = $receipt_id
        ");
        $booking_details = $res->fetch_assoc();
        if (!$booking_details) {
            header("Location: bookings.php");
            exit;
        }
    }
}

// Fetch properties for selector dropdown
// When adding: show only Available properties
// When editing: show Available properties AND the property currently held by this booking!
$properties_dropdown = [];
if ($view_action === 'add') {
    $prop_sql = "
        SELECT p.id, p.property_number, p.property_type, p.price, pr.name as project_name 
        FROM properties p
        JOIN projects pr ON p.project_id = pr.id
        WHERE p.availability = 'Available'
        ORDER BY pr.name ASC, p.property_number ASC
    ";
    if ($res = $conn->query($prop_sql)) {
        while ($row = $res->fetch_assoc()) {
            $properties_dropdown[] = $row;
        }
        $res->free();
    }
} elseif ($view_action === 'edit' && $edit_booking) {
    $current_prop_id = $edit_booking['property_id'];
    $prop_sql = "
        SELECT p.id, p.property_number, p.property_type, p.price, pr.name as project_name 
        FROM properties p
        JOIN projects pr ON p.project_id = pr.id
        WHERE (p.availability = 'Available' OR p.id = $current_prop_id)
        ORDER BY pr.name ASC, p.property_number ASC
    ";
    if ($res = $conn->query($prop_sql)) {
        while ($row = $res->fetch_assoc()) {
            $properties_dropdown[] = $row;
        }
        $res->free();
    }
}

// Fetch all bookings for list view (with search filter)
$bookings = [];
$bk_list_sql = "
    SELECT b.*, p.property_number, p.property_type, pr.name as project_name
    FROM bookings b
    JOIN properties p ON b.property_id = p.id
    JOIN projects pr ON p.project_id = pr.id
    WHERE 1=1
";

if ($search_query !== '') {
    $bk_list_sql .= " AND (b.customer_name LIKE ? OR b.customer_phone LIKE ? OR p.property_number LIKE ?)";
}
$bk_list_sql .= " ORDER BY b.created_at DESC";

if ($search_query !== '') {
    $stmt = $conn->prepare($bk_list_sql);
    $like_term = '%' . $search_query . '%';
    $stmt->bind_param("sss", $like_term, $like_term, $like_term);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $bookings[] = $row;
    }
    $stmt->close();
} else {
    if ($res = $conn->query($bk_list_sql)) {
        while ($row = $res->fetch_assoc()) {
            $bookings[] = $row;
        }
        $res->free();
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-title-area">
    <div>
        <h1 style="font-size: 2rem; margin-bottom: 0.25rem;">Bookings Registry</h1>
        <p>Record property sale allocations, manage reservation dates, and verify booking deposits.</p>
    </div>
    
    <?php if ($view_action === 'list'): ?>
        <div style="display: flex; gap: 0.75rem;">
            <button onclick="window.print();" class="btn btn-secondary no-print">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.25rem;">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                <span>Print List</span>
            </button>
            <a href="bookings.php?action=add" class="btn btn-primary">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Add Booking</span>
            </a>
        </div>
    <?php else: ?>
        <a href="bookings.php" class="btn btn-secondary">
            <span>Back to Registry</span>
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

<!-- VIEW ACTION: ADD BOOKING FORM -->
<?php if ($view_action === 'add'): ?>
    <div class="glass-panel" style="padding: 2rem; max-width: 600px;">
        <h2 style="margin-bottom: 1.5rem; font-size: 1.25rem; font-family: var(--font-heading);">Allocate New Property Booking</h2>
        
        <?php if (empty($properties_dropdown)): ?>
            <div style="text-align: center; padding: 2rem 0; color: var(--text-muted);">
                <h3>No Properties Available for Booking</h3>
                <p style="margin-top: 0.5rem; font-size: 0.9rem;">All registered properties are currently marked as Booked or no properties exist.</p>
                <a href="properties.php?action=add" class="btn btn-primary" style="margin-top: 1.25rem; display: inline-block;">Register a Property</a>
            </div>
        <?php else: ?>
            <form action="bookings.php" method="POST" style="display: flex; flex-direction: column; gap: 1.25rem;">
                <input type="hidden" name="action" value="create">
                
                <div class="form-group">
                    <label for="customer_name">Customer Name *</label>
                    <input type="text" id="customer_name" name="customer_name" class="form-control" placeholder="e.g. Rohan Sharma" required>
                </div>
                
                <div class="form-group">
                    <label for="customer_phone">Customer Phone *</label>
                    <input type="text" id="customer_phone" name="customer_phone" class="form-control" placeholder="e.g. +91 99999 88888" pattern="^\+?[0-9\s\-]{10,15}$" title="Please enter a valid 10-15 digit phone number" required>
                </div>
                
                <div class="form-group">
                    <label for="property_id">Target Property Unit *</label>
                    <select id="property_id" name="property_id" class="form-control" required>
                        <option value="" disabled selected>Select Property...</option>
                        <?php foreach ($properties_dropdown as $p): ?>
                            <option value="<?php echo $p['id']; ?>">
                                <?php echo htmlspecialchars($p['project_name'] . ' - ' . $p['property_number'] . ' (' . $p['property_type'] . ') - ₹' . number_format($p['price'], 2)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="booking_date">Booking Date *</label>
                    <input type="date" id="booking_date" name="booking_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="booking_amount">Booking Down Payment Amount (₹) *</label>
                    <input type="number" step="0.01" min="0.01" id="booking_amount" name="booking_amount" class="form-control" placeholder="e.g. 5000.00" required>
                </div>
                
                <div class="form-group">
                    <label for="payment_status">Payment Deposit Status *</label>
                    <select id="payment_status" name="payment_status" class="form-control" required>
                        <option value="Pending">Pending</option>
                        <option value="Paid">Paid (Verified)</option>
                    </select>
                </div>
                
                <div style="display: flex; gap: 1rem; margin-top: 0.5rem;">
                    <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.5rem;">Register Allocation</button>
                    <a href="bookings.php" class="btn btn-secondary" style="padding: 0.75rem 1.5rem; text-align: center;">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </div>

<!-- VIEW ACTION: EDIT BOOKING FORM -->
<?php elseif ($view_action === 'edit' && $edit_booking): ?>
    <div class="glass-panel" style="padding: 2rem; max-width: 600px;">
        <h2 style="margin-bottom: 1.5rem; font-size: 1.25rem; font-family: var(--font-heading);">Edit Booking Allocation</h2>
        <form action="bookings.php" method="POST" style="display: flex; flex-direction: column; gap: 1.25rem;">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" value="<?php echo $edit_booking['id']; ?>">
            
            <div class="form-group">
                <label for="customer_name">Customer Name *</label>
                <input type="text" id="customer_name" name="customer_name" class="form-control" value="<?php echo htmlspecialchars($edit_booking['customer_name']); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="customer_phone">Customer Phone *</label>
                <input type="text" id="customer_phone" name="customer_phone" class="form-control" value="<?php echo htmlspecialchars($edit_booking['customer_phone']); ?>" pattern="^\+?[0-9\s\-]{10,15}$" title="Please enter a valid 10-15 digit phone number" required>
            </div>
            
            <div class="form-group">
                <label for="property_id">Target Property Unit *</label>
                <select id="property_id" name="property_id" class="form-control" required>
                    <?php foreach ($properties_dropdown as $p): ?>
                        <option value="<?php echo $p['id']; ?>" <?php echo $edit_booking['property_id'] == $p['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($p['project_name'] . ' - ' . $p['property_number'] . ' (' . $p['property_type'] . ') - ₹' . number_format($p['price'], 2)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="booking_date">Booking Date *</label>
                <input type="date" id="booking_date" name="booking_date" class="form-control" value="<?php echo $edit_booking['booking_date']; ?>" required>
            </div>
            
            <div class="form-group">
                <label for="booking_amount">Booking Down Payment Amount (₹) *</label>
                <input type="number" step="0.01" min="0.01" id="booking_amount" name="booking_amount" class="form-control" value="<?php echo htmlspecialchars($edit_booking['booking_amount']); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="payment_status">Payment Deposit Status *</label>
                <select id="payment_status" name="payment_status" class="form-control" required>
                    <option value="Pending" <?php echo $edit_booking['payment_status'] === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="Paid" <?php echo $edit_booking['payment_status'] === 'Paid' ? 'selected' : ''; ?>>Paid (Verified)</option>
                </select>
            </div>
            
            <div style="display: flex; gap: 1rem; margin-top: 0.5rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.5rem;">Save Changes</button>
                <a href="bookings.php" class="btn btn-secondary" style="padding: 0.75rem 1.5rem; text-align: center;">Cancel</a>
            </div>
        </form>
    </div>

<!-- VIEW ACTION: BOOKING RECEIPT -->
<?php elseif ($view_action === 'receipt' && $booking_details): ?>
    <div style="max-width: 800px; margin: 0 auto;">
        
        <!-- Print styling rules -->
        <style>
        @media print {
            .sidebar, .top-header, .page-title-area, .no-print, .btn, footer {
                display: none !important;
            }
            .main-content {
                margin-left: 0 !important;
                padding: 0 !important;
                background: white !important;
            }
            .app-container {
                display: block !important;
            }
            body {
                background: white !important;
                color: black !important;
            }
            .glass-panel {
                background: white !important;
                border: none !important;
                box-shadow: none !important;
                color: #000 !important;
                padding: 0 !important;
                backdrop-filter: none !important;
                -webkit-backdrop-filter: none !important;
            }
            .print-receipt-card {
                border: 1px solid #e2e8f0 !important;
                padding: 2.5rem !important;
                background: white !important;
                color: black !important;
                box-shadow: none !important;
                border-radius: 0 !important;
            }
            .custom-table th, .custom-table td {
                border-color: #cbd5e1 !important;
                color: black !important;
            }
            .custom-table th:last-child, .custom-table td:last-child {
                display: table-cell !important;
            }
        }
        </style>
        
        <div class="glass-panel print-receipt-card" style="padding: 3rem; display: flex; flex-direction: column; gap: 2rem;">
            <!-- Receipt Header -->
            <div style="display: flex; justify-content: space-between; align-items: start; border-bottom: 2px solid var(--border-glass); padding-bottom: 2rem; flex-wrap: wrap; gap: 1rem;">
                <div>
                    <h2 style="font-size: 1.75rem; margin-bottom: 0.5rem; color: var(--accent); font-family: var(--font-heading);">ESTATEFLOW</h2>
                    <div style="font-size: 0.9rem; color: var(--text-secondary); line-height: 1.4;">
                        <?php echo htmlspecialchars($booking_details['builder_company']); ?><br>
                        Corporate Developer Office Location<br>
                        Phone: <?php echo htmlspecialchars($booking_details['customer_phone']); ?> (Developer Partner)
                    </div>
                </div>
                <div style="text-align: right;">
                    <h3 style="font-size: 1.5rem; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 0.5rem;">Booking Receipt</h3>
                    <div style="font-size: 0.95rem; color: var(--text-primary); font-weight: 500;">
                        Receipt No: <span style="color: var(--accent);">#RCP-<?php echo str_pad($booking_details['id'], 5, '0', STR_PAD_LEFT); ?></span>
                    </div>
                    <div style="font-size: 0.9rem; color: var(--text-secondary); margin-top: 0.25rem;">
                        Date: <?php echo htmlspecialchars($booking_details['booking_date']); ?>
                    </div>
                </div>
            </div>
            
            <!-- Customer & Transaction Info -->
            <div class="responsive-grid-1-1">
                <div>
                    <h4 style="font-size: 0.85rem; text-transform: uppercase; color: var(--text-secondary); margin-bottom: 0.75rem; letter-spacing: 0.05em;">Client Details</h4>
                    <div style="font-size: 1.05rem; font-weight: 600; color: var(--text-primary); margin-bottom: 0.25rem;"><?php echo htmlspecialchars($booking_details['customer_name']); ?></div>
                    <div style="font-size: 0.9rem; color: var(--text-secondary);">Phone: <?php echo htmlspecialchars($booking_details['customer_phone']); ?></div>
                </div>
                <div>
                    <h4 style="font-size: 0.85rem; text-transform: uppercase; color: var(--text-secondary); margin-bottom: 0.75rem; letter-spacing: 0.05em;">Payment Details</h4>
                    <div style="font-size: 1.05rem; font-weight: 600; margin-bottom: 0.25rem;">
                        Status: 
                        <?php if ($booking_details['payment_status'] === 'Paid'): ?>
                            <span style="color: #10b981;">Paid & Verified</span>
                        <?php else: ?>
                            <span style="color: #f59e0b;">Pending Verification</span>
                        <?php endif; ?>
                    </div>
                    <div style="font-size: 0.9rem; color: var(--text-secondary);">Transacted: <?php echo htmlspecialchars($booking_details['created_at']); ?></div>
                </div>
            </div>
            
            <!-- Table of Items -->
            <div class="table-container" style="margin-top: 1rem;">
                <table class="custom-table" style="border: 1px solid var(--border-glass);">
                    <thead>
                        <tr style="background: rgba(255, 255, 255, 0.02);">
                            <th>Allocation Description / Property Unit</th>
                            <th>Property Type</th>
                            <th style="text-align: right;">Super Area</th>
                            <th style="text-align: right;">Unit Catalog Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                <div style="font-weight: 600; color: var(--text-primary);"><?php echo htmlspecialchars($booking_details['property_number']); ?></div>
                                <div style="font-size: 0.8rem; color: var(--accent); margin-top: 0.2rem;"><?php echo htmlspecialchars($booking_details['project_name']); ?></div>
                                <div style="font-size: 0.75rem; color: var(--text-secondary); margin-top: 0.1rem;"><?php echo htmlspecialchars($booking_details['project_location']); ?></div>
                            </td>
                            <td><span class="badge badge-info"><?php echo htmlspecialchars($booking_details['property_type']); ?></span></td>
                            <td style="text-align: right;"><?php echo number_format($booking_details['area'], 2); ?> Sq.Ft</td>
                            <td style="text-align: right; font-weight: 500;">₹<?php echo number_format($booking_details['price'], 2); ?></td>
                        </tr>
                        <tr style="background: rgba(255, 255, 255, 0.01);">
                            <td colspan="3" style="text-align: right; font-weight: 600; color: var(--text-primary);">Down Payment Deposit Paid</td>
                            <td style="text-align: right; font-weight: 700; color: #10b981; font-size: 1.15rem;">₹<?php echo number_format($booking_details['booking_amount'], 2); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <!-- Terms & Signatures -->
            <div style="margin-top: 2rem; border-top: 1px dashed var(--border-glass); padding-top: 2rem;">
                <div style="font-size: 0.8rem; color: var(--text-secondary); line-height: 1.5; margin-bottom: 3rem;">
                    * This is a computer-generated booking receipt confirming the allocation hold. Subject to clear realization of client down payments and corporate verification. If any dispute arises, contact developer helpdesk.
                </div>
                
                <div style="display: flex; justify-content: space-between; font-size: 0.95rem; margin-top: 2rem;">
                    <div style="border-top: 1px solid var(--text-secondary); width: 200px; text-align: center; padding-top: 0.5rem; color: var(--text-secondary);">
                        Client Signature
                    </div>
                    <div style="border-top: 1px solid var(--text-secondary); width: 200px; text-align: center; padding-top: 0.5rem; color: var(--text-secondary);">
                        Authorized Officer
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Print Controls -->
        <div class="no-print" style="margin-top: 1.5rem; display: flex; gap: 1rem; justify-content: flex-end;">
            <button onclick="window.print();" class="btn btn-primary" style="padding: 0.75rem 1.5rem;">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem;">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                Print Receipt
            </button>
            <a href="bookings.php" class="btn btn-secondary" style="padding: 0.75rem 1.5rem;">Back to Registry</a>
        </div>
    </div>

<!-- VIEW ACTION: DEFAULT LIST TABLE -->
<?php else: ?>
    <div class="glass-panel" style="padding: 2rem;">
        <!-- Search Bar -->
        <div style="margin-bottom: 1.5rem; display: flex; gap: 1rem; align-items: center; justify-content: space-between; flex-wrap: wrap;">
            <form action="bookings.php" method="GET" style="display: flex; gap: 0.5rem; width: 100%; max-width: 450px;">
                <div style="position: relative; flex-grow: 1;">
                    <input type="text" name="q" class="form-control" placeholder="Search client name, phone, unit number..." value="<?php echo htmlspecialchars($search_query); ?>" style="width: 100%; padding-right: 2.5rem; padding-top: 0.65rem; padding-bottom: 0.65rem;">
                    <?php if ($search_query !== ''): ?>
                        <a href="bookings.php" style="position: absolute; right: 0.75rem; top: 50%; transform: translateY(-50%); color: var(--text-secondary); display: flex; align-items: center;" title="Clear search">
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
                    Found <?php echo count($bookings); ?> allocations matching "<strong><?php echo htmlspecialchars($search_query); ?></strong>"
                </div>
            <?php endif; ?>
        </div>

        <div class="table-container">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>Customer</th>
                        <th>Property Details</th>
                        <th>Booking Date</th>
                        <th>Allocation Price</th>
                        <th>Payment Status</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($bookings)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 4rem 0;">No booking records registered.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($bookings as $booking): ?>
                            <tr>
                                <td style="font-weight: 600; font-family: var(--font-heading);">
                                    <a href="bookings.php?action=receipt&id=<?php echo $booking['id']; ?>" style="text-decoration: none; color: var(--accent);">
                                        #BKG-<?php echo str_pad($booking['id'], 5, '0', STR_PAD_LEFT); ?>
                                    </a>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: var(--text-primary);"><?php echo htmlspecialchars($booking['customer_name']); ?></div>
                                    <div style="font-size: 0.8rem; color: var(--text-secondary); margin-top: 0.2rem;"><?php echo htmlspecialchars($booking['customer_phone']); ?></div>
                                </td>
                                <td>
                                    <div style="font-weight: 500;"><?php echo htmlspecialchars($booking['property_number']); ?></div>
                                    <div style="font-size: 0.8rem; color: var(--accent); margin-top: 0.25rem;"><?php echo htmlspecialchars($booking['project_name']); ?></div>
                                </td>
                                <td><?php echo $booking['booking_date']; ?></td>
                                <td>
                                    <span style="font-weight: 600;">₹<?php echo number_format($booking['booking_amount'], 2); ?></span>
                                </td>
                                <td>
                                    <?php
                                    $status = $booking['payment_status'];
                                    $badge = 'badge-warning';
                                    if ($status === 'Paid') $badge = 'badge-success';
                                    ?>
                                    <span class="badge <?php echo $badge; ?>"><?php echo $status; ?></span>
                                </td>
                                <td style="text-align: right;">
                                    <div style="display: inline-flex; gap: 0.5rem; justify-content: flex-end;">
                                        <a href="bookings.php?action=receipt&id=<?php echo $booking['id']; ?>" class="btn btn-primary" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">Receipt</a>
                                        <a href="bookings.php?action=edit&id=<?php echo $booking['id']; ?>" class="btn btn-secondary" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">Edit</a>
                                        
                                        <form action="bookings.php" method="POST" onsubmit="return confirm('Cancel this booking and release the property listing unit back to available inventory?');" style="display: inline;">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $booking['id']; ?>">
                                            <button type="submit" class="btn btn-danger btn-icon" style="padding: 0.4rem;" title="Cancel Booking">
                                                <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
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
