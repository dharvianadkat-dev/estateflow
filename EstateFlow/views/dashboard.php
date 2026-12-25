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

// Check if AJAX metrics request is made
if (isset($_GET['action']) && $_GET['action'] === 'get_metrics') {
    header('Content-Type: application/json');
    require_once __DIR__ . '/../config/database.php';
    
    $builders_count = 0;
    $projects_count = 0;
    $properties_count = 0;
    $bookings_count = 0;
    
    if ($res = $conn->query("SELECT COUNT(*) as count FROM builders")) {
        $row = $res->fetch_assoc();
        $builders_count = (int)$row['count'];
        $res->free();
    }
    
    if ($res = $conn->query("SELECT COUNT(*) as count FROM projects")) {
        $row = $res->fetch_assoc();
        $projects_count = (int)$row['count'];
        $res->free();
    }
    
    if ($res = $conn->query("SELECT COUNT(*) as count FROM properties")) {
        $row = $res->fetch_assoc();
        $properties_count = (int)$row['count'];
        $res->free();
    }
    
    if ($res = $conn->query("SELECT COUNT(*) as count FROM bookings")) {
        $row = $res->fetch_assoc();
        $bookings_count = (int)$row['count'];
        $res->free();
    }
    
    echo json_encode([
        'success' => true,
        'data' => [
            'builders' => $builders_count,
            'projects' => $projects_count,
            'properties' => $properties_count,
            'bookings' => $bookings_count
        ]
    ]);
    exit;
}
/**
 * Real Estate Project Management System - Main Dashboard
 */

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../config/database.php';

// Fetch metrics counts using mysqli
$builders_count = 0;
$projects_count = 0;
$properties_count = 0;
$bookings_count = 0;

$recent_projects = [];
$recent_bookings = [];

// 1. Fetch counts
if ($res = $conn->query("SELECT COUNT(*) as count FROM builders")) {
    $row = $res->fetch_assoc();
    $builders_count = $row['count'];
    $res->free();
}

if ($res = $conn->query("SELECT COUNT(*) as count FROM projects")) {
    $row = $res->fetch_assoc();
    $projects_count = $row['count'];
    $res->free();
}

if ($res = $conn->query("SELECT COUNT(*) as count FROM properties")) {
    $row = $res->fetch_assoc();
    $properties_count = $row['count'];
    $res->free();
}

if ($res = $conn->query("SELECT COUNT(*) as count FROM bookings")) {
    $row = $res->fetch_assoc();
    $bookings_count = $row['count'];
    $res->free();
}

// 2. Fetch Recent Projects (Limit 5)
$proj_sql = "
    SELECT p.*, b.name as builder_name 
    FROM projects p
    JOIN builders b ON p.builder_id = b.id
    ORDER BY p.created_at DESC 
    LIMIT 5
";
if ($res = $conn->query($proj_sql)) {
    while ($row = $res->fetch_assoc()) {
        $recent_projects[] = $row;
    }
    $res->free();
}

// 3. Fetch Recent Bookings (Limit 5)
$bk_sql = "
    SELECT b.*, p.property_number, p.property_type, pr.name as project_name
    FROM bookings b
    JOIN properties p ON b.property_id = p.id
    JOIN projects pr ON p.project_id = pr.id
    ORDER BY b.created_at DESC 
    LIMIT 5
";
if ($res = $conn->query($bk_sql)) {
    while ($row = $res->fetch_assoc()) {
        $recent_bookings[] = $row;
    }
    $res->free();
}

// 4. Calculate Total Admin Commission Revenue
$total_commission_earned = 0.0;
$comm_res = $conn->query("
    SELECT SUM((p.price * COALESCE(b.commission_rate, 2.50)) / 100.0) as total_comm 
    FROM bookings b 
    JOIN properties p ON b.property_id = p.id
");
if ($comm_res && $comm_row = $comm_res->fetch_assoc()) {
    $total_commission_earned = floatval($comm_row['total_comm'] ?? 0.0);
}
?>

<div class="page-title-area">
    <div>
        <h1 style="font-size: 2rem; margin-bottom: 0.25rem;">Dashboard Overview</h1>
        <p>Real-time overview of builders, ongoing projects, properties catalog, active client bookings, and brokerage revenue.</p>
    </div>
    <a href="reports.php" class="btn btn-primary">
        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.35rem;">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
        </svg>
        <span>View Financial Revenue Reports</span>
    </a>
</div>

<!-- Metrics Cards Grid -->
<div class="metrics-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));">
    <!-- Admin Commission Earned KPI -->
    <a href="reports.php" style="text-decoration: none; color: inherit;">
        <div class="metric-card glass-panel primary" style="cursor: pointer;">
            <div class="metric-header">
                <span class="metric-title">Admin Commission</span>
                <div class="metric-icon" style="color: var(--accent);">
                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>
            <div class="metric-value" style="color: #38bdf8;">₹<?php echo number_format($total_commission_earned, 2); ?></div>
            <div class="metric-footer">Estator Brokerage Earned</div>
        </div>
    </a>

    <!-- Builders -->
    <div class="metric-card glass-panel info" id="card-builders">
        <div class="metric-header">
            <span class="metric-title">Total Builders</span>
            <div class="metric-icon">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                </svg>
            </div>
        </div>
        <div class="metric-value" id="value-builders"><?php echo number_format($builders_count); ?></div>
        <div class="metric-footer">Partner Developers</div>
    </div>
    
    <!-- Projects -->
    <div class="metric-card glass-panel" id="card-projects">
        <div class="metric-header">
            <span class="metric-title">Total Projects</span>
            <div class="metric-icon">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                </svg>
            </div>
        </div>
        <div class="metric-value" id="value-projects"><?php echo number_format($projects_count); ?></div>
        <div class="metric-footer">Housing & Commercial Schemes</div>
    </div>
    
    <!-- Properties -->
    <div class="metric-card glass-panel success" id="card-properties">
        <div class="metric-header">
            <span class="metric-title">Total Properties</span>
            <div class="metric-icon">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                </svg>
            </div>
        </div>
        <div class="metric-value" id="value-properties"><?php echo number_format($properties_count); ?></div>
        <div class="metric-footer">Active catalog entries</div>
    </div>
    
    <!-- Bookings -->
    <div class="metric-card glass-panel warning" id="card-bookings">
        <div class="metric-header">
            <span class="metric-title">Total Bookings</span>
            <div class="metric-icon">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
        </div>
        <div class="metric-value" id="value-bookings"><?php echo number_format($bookings_count); ?></div>
        <div class="metric-footer">Confirmed reservations</div>
    </div>
</div>

<div class="responsive-grid-1-1" style="margin-top: 1rem;">
    <!-- Recent Projects -->
    <div class="glass-panel" style="padding: 2rem; display: flex; flex-direction: column; gap: 1.5rem;">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <h2 style="font-size: 1.25rem;">Recent Projects</h2>
            <a href="projects.php" class="btn btn-secondary" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">View All</a>
        </div>
        
        <div class="table-container">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Project</th>
                        <th>Builder</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_projects)): ?>
                        <tr>
                            <td colspan="3" style="text-align: center; color: var(--text-muted); padding: 2rem 0;">No projects registered.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recent_projects as $project): ?>
                            <tr>
                                <td>
                                    <div style="font-weight: 500; color: var(--text-primary);"><?php echo htmlspecialchars($project['name']); ?></div>
                                    <div style="font-size: 0.75rem; color: var(--text-secondary);"><?php echo htmlspecialchars($project['location']); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars($project['builder_name']); ?></td>
                                <td>
                                    <?php
                                    $status = $project['status'];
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

    <!-- Recent Bookings -->
    <div class="glass-panel" style="padding: 2rem; display: flex; flex-direction: column; gap: 1.5rem;">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <h2 style="font-size: 1.25rem;">Recent Bookings</h2>
            <a href="bookings.php" class="btn btn-secondary" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">View All</a>
        </div>
        
        <div class="table-container">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Property</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_bookings)): ?>
                        <tr>
                            <td colspan="3" style="text-align: center; color: var(--text-muted); padding: 2rem 0;">No bookings registered.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recent_bookings as $booking): ?>
                            <tr>
                                <td>
                                    <div style="font-weight: 500; color: var(--text-primary);"><?php echo htmlspecialchars($booking['customer_name']); ?></div>
                                    <div style="font-size: 0.75rem; color: var(--text-secondary);"><?php echo htmlspecialchars($booking['customer_phone']); ?></div>
                                </td>
                                <td>
                                    <div style="font-weight: 500;"><?php echo htmlspecialchars($booking['property_number']); ?></div>
                                    <div style="font-size: 0.75rem; color: var(--accent);"><?php echo htmlspecialchars($booking['project_name']); ?></div>
                                </td>
                                <td>
                                    <div style="font-weight: 600;">₹<?php echo number_format($booking['booking_amount'], 2); ?></div>
                                    <div style="font-size: 0.75rem; color: var(--text-secondary);"><?php echo htmlspecialchars($booking['booking_date']); ?></div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // Make cards clickable to open related pages
    const cardPages = {
        'builders': 'builders.php',
        'projects': 'projects.php',
        'properties': 'properties.php',
        'bookings': 'bookings.php'
    };

    Object.keys(cardPages).forEach(key => {
        const card = document.getElementById(`card-${key}`);
        if (card) {
            card.style.cursor = 'pointer';
            card.addEventListener('click', () => {
                window.location.href = cardPages[key];
            });
            card.addEventListener('mouseenter', () => {
                card.style.transform = 'translateY(-2px)';
                card.style.transition = 'transform 0.2s ease, box-shadow 0.2s ease';
                card.style.boxShadow = '0 12px 40px 0 rgba(0, 0, 0, 0.45)';
            });
            card.addEventListener('mouseleave', () => {
                card.style.transform = 'none';
                card.style.boxShadow = '';
            });
        }
    });

    // Poll every 3 seconds to check for updates
    setInterval(updateDashboardMetrics, 3000);

    function updateDashboardMetrics() {
        const apiPath = 'dashboard.php?action=get_metrics';

        fetch(apiPath)
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(result => {
                if (result.success && result.data) {
                    const data = result.data;
                    updateMetric('builders', data.builders, 'info');
                    updateMetric('projects', data.projects, 'accent');
                    updateMetric('properties', data.properties, 'success');
                    updateMetric('bookings', data.bookings, 'warning');
                }
            })
            .catch(error => {
                console.error('Error fetching dashboard metrics:', error);
            });
    }

    function updateMetric(key, newValue, pulseType) {
        const valEl = document.getElementById(`value-${key}`);
        const cardEl = document.getElementById(`card-${key}`);
        
        if (!valEl) return;

        // Parse existing value, stripping any formatted commas
        const currentValue = parseInt(valEl.innerText.replace(/,/g, ''), 10) || 0;

        if (currentValue !== newValue) {
            // Update number content with localized comma formatting
            valEl.innerText = newValue.toLocaleString();

            // Clear previous animation classes
            valEl.classList.remove('pulse-update');
            if (cardEl) {
                cardEl.classList.remove(`pulse-${pulseType}`);
            }

            // Force browser reflow to reset keyframe animation state
            void valEl.offsetWidth;
            if (cardEl) {
                void cardEl.offsetWidth;
            }

            // Apply animation classes
            valEl.classList.add('pulse-update');
            if (cardEl) {
                cardEl.classList.add(`pulse-${pulseType}`);
            }
        }
    }
});
</script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
