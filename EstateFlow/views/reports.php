<?php
session_start();

// Prevent browser caching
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

require_once __DIR__ . '/../config/database.php';

$user_id = (int)$_SESSION['user_id'];

// Filter Parameters
$selected_year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$selected_month = isset($_GET['month']) ? intval($_GET['month']) : 0; // 0 = All Months (Yearly Overview)
$selected_builder = isset($_GET['builder_id']) ? intval($_GET['builder_id']) : 0;

// Fetch Builders for Filter
$builders = [];
$b_res = $conn->query("SELECT id, name, company_name FROM builders ORDER BY name ASC");
if ($b_res) {
    while ($row = $b_res->fetch_assoc()) {
        $builders[] = $row;
    }
    $b_res->free();
}

// Build SQL query for Commission Report
$conditions = ["YEAR(b.booking_date) = $selected_year"];
if ($selected_month > 0) {
    $conditions[] = "MONTH(b.booking_date) = $selected_month";
}
if ($selected_builder > 0) {
    $conditions[] = "pr.builder_id = $selected_builder";
}
$where_clause = implode(" AND ", $conditions);

$sql = "
    SELECT 
        b.id as booking_id,
        b.customer_name,
        b.customer_phone,
        b.booking_date,
        b.booking_amount,
        b.payment_status,
        COALESCE(b.commission_rate, 2.50) as commission_rate,
        p.property_number,
        p.property_type,
        p.price as property_price,
        pr.name as project_name,
        bld.name as builder_name,
        bld.company_name as builder_company
    FROM bookings b
    JOIN properties p ON b.property_id = p.id
    JOIN projects pr ON p.project_id = pr.id
    JOIN builders bld ON pr.builder_id = bld.id
    WHERE $where_clause
    ORDER BY b.booking_date DESC
";

$sales_records = [];
$total_sales_value = 0.0;
$total_admin_commission = 0.0;
$paid_admin_commission = 0.0;
$pending_admin_commission = 0.0;

// Monthly breakdown array (12 months for full year stats)
$monthly_breakdown = array_fill(1, 12, ['sales_count' => 0, 'sales_volume' => 0.0, 'commission' => 0.0]);

$res = $conn->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $price = floatval($row['property_price']);
        $rate = floatval($row['commission_rate']);
        $comm = ($price * $rate) / 100.0;
        
        $row['calculated_commission'] = $comm;
        $sales_records[] = $row;

        $total_sales_value += $price;
        $total_admin_commission += $comm;

        if ($row['payment_status'] === 'Paid') {
            $paid_admin_commission += $comm;
        } else {
            $pending_admin_commission += $comm;
        }

        // Monthly bucket
        $month = intval(date('n', strtotime($row['booking_date'])));
        $monthly_breakdown[$month]['sales_count']++;
        $monthly_breakdown[$month]['sales_volume'] += $price;
        $monthly_breakdown[$month]['commission'] += $comm;
    }
    $res->free();
}

$sales_count = count($sales_records);
$avg_commission_per_sale = $sales_count > 0 ? ($total_admin_commission / $sales_count) : 0.0;

$months_names = [
    0 => 'All Months (Full Year View)',
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-title-area">
    <div>
        <h1 style="font-size: 2rem; margin-bottom: 0.25rem;">Financial & Admin Commission Reports</h1>
        <p>Comprehensive yearly & monthly breakdown of property sales volume, admin brokerage commissions, and builder deal performance.</p>
    </div>
    
    <div style="display: flex; gap: 0.75rem;">
        <button onclick="window.print();" class="btn btn-secondary no-print">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.25rem;">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
            </svg>
            <span>Print Financial Report</span>
        </button>
    </div>
</div>

<!-- FILTER BAR: YEARLY FIRST, THEN MONTHLY & BUILDER -->
<div class="glass-panel no-print" style="padding: 1.25rem; margin-bottom: 1.5rem;">
    <form action="reports.php" method="GET" style="display: flex; gap: 1rem; align-items: center; flex-wrap: wrap;">
        <!-- 1. Select Year -->
        <div style="display: flex; align-items: center; gap: 0.5rem;">
            <label for="year" style="font-size: 0.9rem; font-weight: 600; color: var(--text-primary);">📅 Select Year:</label>
            <select id="year" name="year" class="form-control" style="padding: 0.45rem 0.85rem; min-width: 110px;">
                <?php
                $curr_y = intval(date('Y'));
                for ($y = $curr_y; $y >= $curr_y - 4; $y--) {
                    $selected = ($y === $selected_year) ? 'selected' : '';
                    echo "<option value='$y' $selected>$y</option>";
                }
                ?>
            </select>
        </div>

        <!-- 2. Select Month -->
        <div style="display: flex; align-items: center; gap: 0.5rem;">
            <label for="month" style="font-size: 0.9rem; font-weight: 600; color: var(--text-primary);">🗓️ Select Month:</label>
            <select id="month" name="month" class="form-control" style="padding: 0.45rem 0.85rem; min-width: 180px;">
                <?php foreach ($months_names as $m_num => $m_label): ?>
                    <option value="<?php echo $m_num; ?>" <?php echo $selected_month === $m_num ? 'selected' : ''; ?>>
                        <?php echo $m_label; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- 3. Select Builder Partner -->
        <div style="display: flex; align-items: center; gap: 0.5rem;">
            <label for="builder_id" style="font-size: 0.9rem; font-weight: 600; color: var(--text-primary);">🏢 Developer Partner:</label>
            <select id="builder_id" name="builder_id" class="form-control" style="padding: 0.45rem 0.85rem; min-width: 220px;">
                <option value="0">All Builder Partners</option>
                <?php foreach ($builders as $b): ?>
                    <option value="<?php echo $b['id']; ?>" <?php echo $selected_builder === $b['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($b['name']); ?> (<?php echo htmlspecialchars($b['company_name'] ?: 'N/A'); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="btn btn-primary" style="padding: 0.45rem 1.25rem; font-weight: 600;">Apply Filters</button>

        <?php if ($selected_month > 0 || $selected_builder > 0): ?>
            <a href="reports.php?year=<?php echo $selected_year; ?>" class="btn btn-secondary" style="font-size: 0.85rem; padding: 0.45rem 0.85rem;">Reset Filters</a>
        <?php endif; ?>
    </form>
</div>

<!-- FINANCIAL KPI SUMMARY CARDS -->
<div class="metrics-grid" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
    <!-- TOTAL ADMIN COMMISSION EARNED -->
    <div class="metric-card glass-panel primary">
        <div class="metric-header">
            <span class="metric-title">Total Admin Commission</span>
            <div class="metric-icon" style="color: var(--accent);">
                <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
        </div>
        <div class="metric-value" style="color: #38bdf8;">₹<?php echo number_format($total_admin_commission, 2); ?></div>
        <div class="metric-footer">
            <?php echo $selected_month > 0 ? $months_names[$selected_month] . ' ' . $selected_year : 'Full Year ' . $selected_year; ?> Profit
        </div>
    </div>

    <!-- TOTAL PROPERTY SALES VOLUME -->
    <div class="metric-card glass-panel success">
        <div class="metric-header">
            <span class="metric-title">Total Sales Volume</span>
            <div class="metric-icon" style="color: var(--success);">
                <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                </svg>
            </div>
        </div>
        <div class="metric-value">₹<?php echo number_format($total_sales_value, 2); ?></div>
        <div class="metric-footer">Total Value of <?php echo $sales_count; ?> Units Sold</div>
    </div>

    <!-- AVG COMMISSION PER SALE -->
    <div class="metric-card glass-panel info">
        <div class="metric-header">
            <span class="metric-title">Avg Commission / Sale</span>
            <div class="metric-icon">
                <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                </svg>
            </div>
        </div>
        <div class="metric-value">₹<?php echo number_format($avg_commission_per_sale, 2); ?></div>
        <div class="metric-footer">Average Profit per Deal</div>
    </div>

    <!-- RECEIVED VS PENDING COMMISSION -->
    <div class="metric-card glass-panel warning">
        <div class="metric-header">
            <span class="metric-title">Collected Payouts</span>
            <div class="metric-icon" style="color: var(--warning);">
                <svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
        </div>
        <div class="metric-value" style="color: var(--success);">₹<?php echo number_format($paid_admin_commission, 2); ?></div>
        <div class="metric-footer">Pending Payouts: ₹<?php echo number_format($pending_admin_commission, 2); ?></div>
    </div>
</div>

<!-- MONTHLY COMMISSION BREAKDOWN LEDGER -->
<div class="glass-panel" style="padding: 2rem; margin-bottom: 2rem;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
        <div>
            <h2 style="font-size: 1.35rem; font-family: var(--font-heading); margin-bottom: 0.25rem;">Monthly Revenue & Commission Ledger (<?php echo $selected_year; ?>)</h2>
            <p style="font-size: 0.85rem; color: var(--text-secondary);">Month-by-month financial breakdown of property deals closed and admin brokerage profits.</p>
        </div>
        <?php if ($selected_month > 0): ?>
            <span class="badge badge-info" style="font-size: 0.85rem; padding: 0.4rem 0.85rem;">Filtered by Month: <?php echo $months_names[$selected_month]; ?></span>
        <?php endif; ?>
    </div>

    <div class="table-container">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Month</th>
                    <th>Deals Closed</th>
                    <th>Total Sales Volume (₹)</th>
                    <th>Average Admin Commission %</th>
                    <th>Admin Commission Profit (₹)</th>
                </tr>
            </thead>
            <tbody>
                <?php
                for ($m = 1; $m <= 12; $m++):
                    if ($selected_month > 0 && $m !== $selected_month) continue;
                    $m_data = $monthly_breakdown[$m];
                    $is_selected = ($m === $selected_month);
                ?>
                    <tr style="<?php echo $is_selected ? 'background: rgba(59, 130, 246, 0.12); font-weight: 600;' : ''; ?>">
                        <td style="font-weight: 600; color: var(--text-primary);">
                            <?php echo $months_names[$m]; ?> <?php echo $selected_year; ?>
                            <?php if ($is_selected): ?>
                                <span class="badge badge-success" style="margin-left: 0.5rem; font-size: 0.7rem;">Active Filter</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-info"><?php echo $m_data['sales_count']; ?> Deals</span></td>
                        <td style="font-weight: 500;">₹<?php echo number_format($m_data['sales_volume'], 2); ?></td>
                        <td>2.50%</td>
                        <td style="font-weight: 700; color: #38bdf8;">₹<?php echo number_format($m_data['commission'], 2); ?></td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- DETAILED PER-PROPERTY SALE COMMISSION LEDGER -->
<div class="glass-panel" style="padding: 2rem;">
    <h2 style="font-size: 1.35rem; font-family: var(--font-heading); margin-bottom: 0.5rem;">Per-Property Deal Commission Breakdown</h2>
    <p style="font-size: 0.85rem; color: var(--text-secondary); margin-bottom: 1.5rem;">Itemized audit statement of every property sale and the corresponding admin commission earned.</p>

    <div class="table-container">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Booking Date</th>
                    <th>Customer Name</th>
                    <th>Property & Project</th>
                    <th>Developer Partner</th>
                    <th>Sale Price (₹)</th>
                    <th>Commission Rate (%)</th>
                    <th>Admin Commission Earned (₹)</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales_records)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 3rem 0;">No sales records found for the selected filter criteria. Try selecting "All Months" or another Builder Partner.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sales_records as $rec): ?>
                        <?php
                        $pay_status = $rec['payment_status'];
                        $badge = 'badge-warning';
                        if ($pay_status === 'Paid') $badge = 'badge-success';
                        ?>
                        <tr>
                            <td style="font-size: 0.85rem; color: var(--text-secondary);"><?php echo htmlspecialchars($rec['booking_date']); ?></td>
                            <td style="font-weight: 600; color: var(--text-primary);"><?php echo htmlspecialchars($rec['customer_name']); ?></td>
                            <td>
                                <div style="font-weight: 600; color: var(--accent);"><?php echo htmlspecialchars($rec['property_number']); ?> (<?php echo htmlspecialchars($rec['property_type']); ?>)</div>
                                <div style="font-size: 0.75rem; color: var(--text-secondary);"><?php echo htmlspecialchars($rec['project_name']); ?></div>
                            </td>
                            <td>
                                <div style="font-weight: 500; color: var(--text-primary);"><?php echo htmlspecialchars($rec['builder_name']); ?></div>
                                <div style="font-size: 0.75rem; color: var(--text-muted);"><?php echo htmlspecialchars($rec['builder_company'] ?: 'N/A'); ?></div>
                            </td>
                            <td style="font-weight: 600;">₹<?php echo number_format($rec['property_price'], 2); ?></td>
                            <td>
                                <span class="badge badge-info"><?php echo number_format($rec['commission_rate'], 2); ?>%</span>
                            </td>
                            <td style="font-weight: 700; color: #38bdf8; font-size: 1rem;">
                                ₹<?php echo number_format($rec['calculated_commission'], 2); ?>
                            </td>
                            <td>
                                <span class="badge <?php echo $badge; ?>"><?php echo htmlspecialchars($pay_status); ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
