<?php
// Start output buffering to prevent stray output from breaking JSON
ob_start();
session_start();
header('Content-Type: application/json');
error_log("API request: " . $_SERVER['REQUEST_METHOD'] . " " . $_SERVER['REQUEST_URI']);

// Database connection
$conn = new mysqli('localhost', 'root', '', 'ohss');
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    ob_clean();
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

// Login endpoint
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    if (empty($email) || empty($password)) {
        error_log("Login attempt failed: Missing email or password");
        ob_clean();
        echo json_encode(['error' => 'Email and password are required']);
        exit;
    }
    error_log("Login attempt for email: $email");
    $stmt = $conn->prepare("SELECT id, email, password, role, name FROM users WHERE email = ?");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        ob_clean();
        echo json_encode(['error' => 'Database query error']);
        exit;
    }
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($user = $result->fetch_assoc()) {
        error_log("User found: " . json_encode($user));
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['email'] = $user['email'];
            error_log("Login successful for $email");
            ob_clean();
            echo json_encode(['success' => true, 'role' => $user['role']]);
        } else {
            error_log("Password verification failed for $email");
            ob_clean();
            echo json_encode(['error' => 'Invalid credentials']);
        }
    } else {
        error_log("No user found for email: $email");
        ob_clean();
        echo json_encode(['error' => 'User not found']);
    }
    $stmt->close();
    exit;
}

// Check session
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'check_session') {
    ob_clean();
    if (isset($_SESSION['user_id'])) {
        echo json_encode(['logged_in' => true, 'role' => $_SESSION['role'], 'name' => $_SESSION['name'], 'email' => $_SESSION['email'] ?? '']);
    } else {
        echo json_encode(['logged_in' => false]);
    }
    exit;
}

// Logout endpoint
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'logout') {
    session_destroy();
    ob_clean();
    echo json_encode(['success' => true]);
    exit;
}

// Middleware to check authentication and role
function checkAuth($required_role = null) {
    global $conn;
    if (!isset($_SESSION['user_id'])) {
        error_log("Unauthorized access attempt");
        ob_clean();
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
    if ($required_role && $_SESSION['role'] !== $required_role) {
        error_log("Access denied for role: " . $_SESSION['role']);
        ob_clean();
        echo json_encode(['error' => 'Access denied']);
        exit;
    }
}

// Dashboard stats (HSA only)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'dashboard_stats') {
    checkAuth('HSA');
    $stats = [
        'totalCases' => 0,
        'activeCases' => 0,
        'activeAlerts' => 0,
        'labResults' => 0,
        'pendingLabResults' => 0
    ];

    $result = $conn->query("SELECT COUNT(*) as count FROM cases");
    $stats['totalCases'] = $result->fetch_assoc()['count'];

    $result = $conn->query("SELECT COUNT(*) as count FROM cases WHERE case_classification IN ('Suspected', 'Probable')");
    $stats['activeCases'] = $result->fetch_assoc()['count'];

    $result = $conn->query("SELECT COUNT(*) as count FROM alerts WHERE DATE(created_at) = CURDATE()");
    $stats['activeAlerts'] = $result->fetch_assoc()['count'];

    $result = $conn->query("SELECT COUNT(*) as count FROM lab_results");
    $stats['labResults'] = $result->fetch_assoc()['count'];

    $result = $conn->query("SELECT COUNT(*) as count FROM lab_results WHERE status = 'Pending'");
    $stats['pendingLabResults'] = $result->fetch_assoc()['count'];

    ob_clean();
    echo json_encode($stats);
    exit;
}

// Disease distribution
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'disease_distribution') {
    checkAuth('HSA');
    $result = $conn->query("SELECT suspected_disease, COUNT(*) as count FROM cases GROUP BY suspected_disease");
    $labels = [];
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $labels[] = $row['suspected_disease'] ?: 'Unknown';
        $data[] = $row['count'];
    }
    ob_clean();
    echo json_encode([
        'labels' => $labels,
        'data' => $data
    ]);
    exit;
}

// Cases trend
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'cases_trend') {
    checkAuth('HSA');
    $period = $_GET['period'] ?? 'Last 7 days';
    $days = $period === 'Last 7 days' ? 7 : ($period === 'Last 30 days' ? 30 : 90);
    $result = $conn->query("SELECT DATE_FORMAT(created_at, '%Y-%m-%d') as date, COUNT(*) as count FROM cases WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL $days DAY) GROUP BY DATE(created_at)");
    $labels = [];
    $cases = [];
    while ($row = $result->fetch_assoc()) {
        $labels[] = $row['date'];
        $cases[] = $row['count'];
    }
    $resolved = $conn->query("SELECT DATE_FORMAT(created_at, '%Y-%m-%d') as date, COUNT(*) as count FROM lab_results WHERE status = 'Completed' AND created_at >= DATE_SUB(CURDATE(), INTERVAL $days DAY) GROUP BY DATE(created_at)");
    $resolved_data = [];
    while ($row = $resolved->fetch_assoc()) {
        $resolved_data[$row['date']] = $row['count'];
    }
    $resolved_counts = array_map(function($date) use ($resolved_data) {
        return $resolved_data[$date] ?? 0;
    }, $labels);
    ob_clean();
    echo json_encode([
        'labels' => $labels,
        'cases' => $cases,
        'resolved' => $resolved_counts
    ]);
    exit;
}

// Geographic distribution
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'geographic_distribution') {
    checkAuth('HSA');
    $result = $conn->query("SELECT location, COUNT(*) as cases, 100000 as population FROM cases GROUP BY location");
    $locations = [];
    while ($row = $result->fetch_assoc()) {
        $locations[] = [
            'location' => $row['location'] ?: 'Unknown',
            'cases' => $row['cases'],
            'population' => $row['population'],
            'rate' => round(($row['cases'] / $row['population']) * 1000, 1)
        ];
    }
    ob_clean();
    echo json_encode($locations);
    exit;
}

// Recent cases
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'recent_cases') {
    checkAuth('HSA');
    $result = $conn->query("SELECT id, patient_name, suspected_disease, location, case_classification, date_diagnosed FROM cases ORDER BY created_at DESC LIMIT 5");
    $cases = [];
    while ($row = $result->fetch_assoc()) {
        $cases[] = $row;
    }
    ob_clean();
    echo json_encode($cases);
    exit;
}

// Recent alerts
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'recent_alerts') {
    checkAuth('HSA');
    $result = $conn->query("SELECT title, priority, location, message, created_at FROM alerts ORDER BY created_at DESC LIMIT 5");
    $alerts = [];
    while ($row = $result->fetch_assoc()) {
        $alerts[] = $row;
    }
    ob_clean();
    echo json_encode($alerts);
    exit;
}

// Register case
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'register_case') {
    checkAuth('HSA');
    $patient_name = $_POST['patient_name'] ?? '';
    $suspected_disease = $_POST['suspected_disease'] ?? '';
    $location = $_POST['location'] ?? '';
    $date_diagnosed = $_POST['date_diagnosed'] ?? '';
    $case_classification = $_POST['case_classification'] ?? 'Suspected';
    $created_by = $_SESSION['user_id'];

    // Validate inputs
    if (empty($patient_name) || empty($suspected_disease) || empty($location) || empty($date_diagnosed)) {
        error_log("Case registration failed: Missing required fields");
        ob_clean();
        echo json_encode(['error' => 'All fields (patient_name, suspected_disease, location, date_diagnosed) are required']);
        exit;
    }

    // Validate date format
    if (!DateTime::createFromFormat('Y-m-d', $date_diagnosed)) {
        error_log("Case registration failed: Invalid date format for date_diagnosed");
        ob_clean();
        echo json_encode(['error' => 'Invalid date format. Use YYYY-MM-DD']);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO cases (patient_name, suspected_disease, location, date_diagnosed, case_classification, created_by) VALUES (?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        ob_clean();
        echo json_encode(['error' => 'Database query error']);
        exit;
    }
    $stmt->bind_param("sssssi", $patient_name, $suspected_disease, $location, $date_diagnosed, $case_classification, $created_by);
    if ($stmt->execute()) {
        error_log("Case registered successfully for patient: $patient_name");
        ob_clean();
        echo json_encode(['success' => true]);
    } else {
        error_log("Case registration failed: " . $stmt->error);
        ob_clean();
        echo json_encode(['error' => 'Failed to register case: ' . $stmt->error]);
    }
    $stmt->close();
    exit;
}

// Get cases
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_cases') {
    checkAuth();
    $stmt = $conn->prepare("SELECT id, patient_name, suspected_disease, location, date_diagnosed, case_classification FROM cases ORDER BY created_at DESC");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        ob_clean();
        echo json_encode(['error' => 'Database query error']);
        exit;
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $cases = [];
    while ($row = $result->fetch_assoc()) {
        $cases[] = $row;
    }
    ob_clean();
    echo json_encode($cases);
    $stmt->close();
    exit;
}

// Get patients for lab results form
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_patients') {
    checkAuth('HSA');
    $stmt = $conn->prepare("SELECT id, patient_name FROM cases ORDER BY patient_name");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        ob_clean();
        echo json_encode(['error' => 'Database query error']);
        exit;
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $patients = [];
    while ($row = $result->fetch_assoc()) {
        $patients[] = $row;
    }
    ob_clean();
    echo json_encode($patients);
    $stmt->close();
    exit;
}

// Add lab result
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_lab_result') {
    checkAuth('HSA');
    $patient_id = $_POST['patient_id'] ?? '';
    $test_type = $_POST['test_type'] ?? '';
    $date_collected = $_POST['date_collected'] ?? '';
    $status = $_POST['status'] ?? '';
    $result = $_POST['result'] ?? null;
    $created_by = $_SESSION['user_id'];

    if (empty($patient_id) || empty($test_type) || empty($date_collected) || empty($status)) {
        error_log("Add lab result failed: Missing required fields");
        ob_clean();
        echo json_encode(['error' => 'All fields (patient_id, test_type, date_collected, status) are required']);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO lab_results (patient_id, test_type, date_collected, status, result, created_by) VALUES (?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        ob_clean();
        echo json_encode(['error' => 'Database query error']);
        exit;
    }
    $stmt->bind_param("issssi", $patient_id, $test_type, $date_collected, $status, $result, $created_by);
    if ($stmt->execute()) {
        ob_clean();
        echo json_encode(['success' => true]);
    } else {
        error_log("Add lab result failed: " . $stmt->error);
        ob_clean();
        echo json_encode(['error' => 'Failed to add lab result: ' . $stmt->error]);
    }
    $stmt->close();
    exit;
}

// Get lab results
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_lab_results') {
    checkAuth();
    $stmt = $conn->prepare("SELECT lr.*, c.patient_name FROM lab_results lr JOIN cases c ON lr.patient_id = c.id");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        ob_clean();
        echo json_encode(['error' => 'Database query error']);
        exit;
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $lab_results = [];
    while ($row = $result->fetch_assoc()) {
        $lab_results[] = $row;
    }
    ob_clean();
    echo json_encode($lab_results);
    $stmt->close();
    exit;
}

// Create alert
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_alert') {
    checkAuth('HSA');
    $title = $_POST['title'] ?? '';
    $alert_type = $_POST['alert_type'] ?? '';
    $priority = $_POST['priority'] ?? '';
    $location = $_POST['location'] ?? '';
    $message = $_POST['message'] ?? '';
    $notification_channels = json_encode($_POST['notification_channels'] ?? []);
    $recipient_roles = json_encode($_POST['recipient_roles'] ?? []);
    $created_by = $_SESSION['user_id'];

    if (empty($title) || empty($alert_type) || empty($priority) || empty($location) || empty($message)) {
        error_log("Create alert failed: Missing required fields");
        ob_clean();
        echo json_encode(['error' => 'All fields (title, alert_type, priority, location, message) are required']);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO alerts (title, alert_type, priority, location, message, notification_channels, recipient_roles, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        ob_clean();
        echo json_encode(['error' => 'Database query error']);
        exit;
    }
    $stmt->bind_param("sssssssi", $title, $alert_type, $priority, $location, $message, $notification_channels, $recipient_roles, $created_by);
    if ($stmt->execute()) {
        ob_clean();
        echo json_encode(['success' => true]);
    } else {
        error_log("Create alert failed: " . $stmt->error);
        ob_clean();
        echo json_encode(['error' => 'Failed to create alert: ' . $stmt->error]);
    }
    $stmt->close();
    exit;
}

// Get alerts
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_alerts') {
    checkAuth();
    $stmt = $conn->prepare("SELECT * FROM alerts");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        ob_clean();
        echo json_encode(['error' => 'Database query error']);
        exit;
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $alerts = [];
    while ($row = $result->fetch_assoc()) {
        $alerts[] = $row;
    }
    ob_clean();
    echo json_encode($alerts);
    $stmt->close();
    exit;
}

// Generate report
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'generate_report') {
    checkAuth();
    $report_name = $_POST['report_name'] ?? '';
    $report_type = $_POST['report_type'] ?? '';
    $time_period = $_POST['time_period'] ?? '';
    $location = $_POST['location'] ?? '';
    $disease = $_POST['disease'] ?? null;
    $include_suspected = isset($_POST['include_suspected']) ? 1 : 0;
    $include_lab_results = isset($_POST['include_lab_results']) ? 1 : 0;
    $include_patient_details = isset($_POST['include_patient_details']) ? 1 : 0;
    $generated_by = $_SESSION['user_id'];
    $file_path = 'reports/' . uniqid() . '.pdf';

    if (empty($report_name) || empty($report_type) || empty($time_period) || empty($location)) {
        error_log("Generate report failed: Missing required fields");
        ob_clean();
        echo json_encode(['error' => 'All fields (report_name, report_type, time_period, location) are required']);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO reports (report_name, report_type, generated_by, time_period, location, disease, include_suspected, include_lab_results, include_patient_details, file_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        ob_clean();
        echo json_encode(['error' => 'Database query error']);
        exit;
    }
    $stmt->bind_param("ssisssiiss", $report_name, $report_type, $generated_by, $time_period, $location, $disease, $include_suspected, $include_lab_results, $include_patient_details, $file_path);
    if ($stmt->execute()) {
        ob_clean();
        echo json_encode(['success' => true, 'file_path' => $file_path]);
    } else {
        error_log("Generate report failed: " . $stmt->error);
        ob_clean();
        echo json_encode(['error' => 'Failed to generate report: ' . $stmt->error]);
    }
    $stmt->close();
    exit;
}

// Get reports
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_reports') {
    checkAuth();
    $stmt = $conn->prepare("SELECT * FROM reports");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        ob_clean();
        echo json_encode(['error' => 'Database query error']);
        exit;
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $reports = [];
    while ($row = $result->fetch_assoc()) {
        $reports[] = $row;
    }
    ob_clean();
    echo json_encode($reports);
    $stmt->close();
    exit;
}

// Add user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_user') {
    checkAuth('Admin');
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? '';
    $name = $_POST['name'] ?? '';

    if (empty($email) || empty($password) || empty($role) || empty($name)) {
        error_log("Add user failed: Missing required fields");
        ob_clean();
        echo json_encode(['error' => 'All fields (email, password, role, name) are required']);
        exit;
    }

    $password = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (email, password, role, name) VALUES (?, ?, ?, ?)");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        ob_clean();
        echo json_encode(['error' => 'Database query error']);
        exit;
    }
    $stmt->bind_param("ssss", $email, $password, $role, $name);
    if ($stmt->execute()) {
        ob_clean();
        echo json_encode(['success' => true]);
    } else {
        error_log("Add user failed: " . $stmt->error);
        ob_clean();
        echo json_encode(['error' => 'Failed to add user: ' . $stmt->error]);
    }
    $stmt->close();
    exit;
}

// Get users
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_users') {
    checkAuth('Admin');
    $stmt = $conn->prepare("SELECT id, email, role, name FROM users");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        ob_clean();
        echo json_encode(['error' => 'Database query error']);
        exit;
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $users = [];
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    ob_clean();
    echo json_encode($users);
    $stmt->close();
    exit;
}

$conn->close();
ob_end_clean();
?>