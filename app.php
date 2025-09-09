<?php
// api/api.php
header("Content-Type: application/json");

// --- Configuration ---
$db_file = './class_allocation.db'; // SQLite database file

// --- Database Connection ---
function getDbConnection() {
    global $db_file;
    try {
        $pdo = new PDO("sqlite:" . $db_file);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // Create tables if they don't exist
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id TEXT PRIMARY KEY,
                email TEXT UNIQUE NOT NULL,
                password TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT 'student',
                level INTEGER
            );
            CREATE TABLE IF NOT EXISTS courses (
                id TEXT PRIMARY KEY,
                name TEXT NOT NULL,
                capacity INTEGER NOT NULL,
                level INTEGER NOT NULL,
                lecturer_id TEXT
            );
            CREATE TABLE IF NOT EXISTS lecturers (
                id TEXT PRIMARY KEY,
                name TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS venues (
                id TEXT PRIMARY KEY,
                name TEXT NOT NULL,
                capacity INTEGER NOT NULL,
                type TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS allocations (
                course_id TEXT,
                lecturer_id TEXT,
                venue_id TEXT,
                day TEXT,
                time_slot TEXT,
                PRIMARY KEY (course_id, day, time_slot)
            );
        ");
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        die(json_encode(['success' => false, 'message' => 'Database connection failed: ' . $e->getMessage()]));
    }
}

$db = getDbConnection();

// --- Auth and Token Management (Simplified) ---
function generateToken($userId, $role) {
    // In a real application, use JWTs or a more secure token system
    return base64_encode(json_encode(['user_id' => $userId, 'role' => $role, 'exp' => time() + 3600]));
}

function validateToken($token, $role = null) {
    if (!$token) return false;
    try {
        $data = json_decode(base64_decode($token), true);
        if (!$data || !isset($data['user_id']) || !isset($data['exp']) || $data['exp'] < time()) {
            return false;
        }
        if ($role && $data['role'] !== $role) {
            return false;
        }
        return $data;
    } catch (Exception $e) {
        return false;
    }
}

// --- Request Handling ---
$input = json_decode(file_get_contents("php://input"), true);
if (!isset($input['action'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No action specified.']);
    exit;
}

$action = $input['action'];
$data = isset($input['data']) ? $input['data'] : [];
$token = isset($input['token']) ? $input['token'] : null;

// Public actions (no auth required)
if ($action === 'login') {
    if (!isset($data['email']) || !isset($data['password'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Email and password are required.']);
        exit;
    }
    
    $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$data['email']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($data['password'], $user['password'])) {
        $token = generateToken($user['id'], $user['role']);
        unset($user['password']); // Don't send password hash back
        echo json_encode(['success' => true, 'message' => 'Login successful.', 'data' => ['user' => $user, 'token' => $token]]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
    }
    exit;
}

if ($action === 'signup') {
    if (!isset($data['email']) || !isset($data['password']) || !isset($data['level'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'All fields are required.']);
        exit;
    }

    $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT);
    $userId = uniqid('user_', true);

    try {
        $stmt = $db->prepare("INSERT INTO users (id, email, password, level, role) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $data['email'], $hashedPassword, $data['level'], 'student']);
        echo json_encode(['success' => true, 'message' => 'Registration successful.']);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') { // SQLite constraint violation for unique email
            echo json_encode(['success' => false, 'message' => 'Email already registered.']);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Registration failed: ' . $e->getMessage()]);
        }
    }
    exit;
}

// Protected actions (auth required)
$authData = validateToken($token);
if (!$authData) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Invalid or expired token.']);
    exit;
}

// Admin-only actions
if ($authData['role'] === 'admin') {
    switch ($action) {
        case 'get_data':
            $courses = $db->query("SELECT courses.*, lecturers.name as lecturer_name FROM courses LEFT JOIN lecturers ON courses.lecturer_id = lecturers.id")->fetchAll(PDO::FETCH_ASSOC);
            $lecturers = $db->query("SELECT * FROM lecturers")->fetchAll(PDO::FETCH_ASSOC);
            $venues = $db->query("SELECT * FROM venues")->fetchAll(PDO::FETCH_ASSOC);
            $allocations = $db->query("
                SELECT 
                    allocations.*, 
                    courses.name as course_name, 
                    courses.level, 
                    lecturers.name as lecturer_name, 
                    venues.name as venue_name
                FROM allocations
                JOIN courses ON allocations.course_id = courses.id
                JOIN lecturers ON allocations.lecturer_id = lecturers.id
                JOIN venues ON allocations.venue_id = venues.id
                ORDER BY day, time_slot
            ")->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'data' => ['courses' => $courses, 'lecturers' => $lecturers, 'venues' => $venues, 'allocations' => $allocations]]);
            break;

        case 'add_course':
            $stmt = $db->prepare("INSERT INTO courses (id, name, capacity, level, lecturer_id) VALUES (?, ?, ?, ?, ?)");
            try {
                $stmt->execute([$data['id'], $data['name'], $data['capacity'], $data['level'], $data['lecturer_id']]);
                echo json_encode(['success' => true, 'message' => 'Course added successfully.']);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Failed to add course. ID might already exist.']);
            }
            break;

        case 'add_lecturer':
            $stmt = $db->prepare("INSERT INTO lecturers (id, name) VALUES (?, ?)");
            try {
                $stmt->execute([$data['id'], $data['name']]);
                echo json_encode(['success' => true, 'message' => 'Lecturer added successfully.']);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Failed to add lecturer. ID might already exist.']);
            }
            break;

        case 'add_venue':
            $stmt = $db->prepare("INSERT INTO venues (id, name, capacity, type) VALUES (?, ?, ?, ?)");
            try {
                $stmt->execute([$data['id'], $data['name'], $data['capacity'], $data['type']]);
                echo json_encode(['success' => true, 'message' => 'Venue added successfully.']);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Failed to add venue. ID might already exist.']);
            }
            break;

        case 'update_course':
            $stmt = $db->prepare("UPDATE courses SET name = ?, capacity = ?, level = ?, lecturer_id = ? WHERE id = ?");
            $stmt->execute([$data['name'], $data['capacity'], $data['level'], $data['lecturer_id'], $data['id']]);
            echo json_encode(['success' => true, 'message' => 'Course updated successfully.']);
            break;

        case 'update_lecturer':
            $stmt = $db->prepare("UPDATE lecturers SET name = ? WHERE id = ?");
            $stmt->execute([$data['name'], $data['id']]);
            echo json_encode(['success' => true, 'message' => 'Lecturer updated successfully.']);
            break;

        case 'update_venue':
            $stmt = $db->prepare("UPDATE venues SET name = ?, capacity = ?, type = ? WHERE id = ?");
            $stmt->execute([$data['name'], $data['capacity'], $data['type'], $data['id']]);
            echo json_encode(['success' => true, 'message' => 'Venue updated successfully.']);
            break;

        case 'run_allocation':
            // Placeholder for a real allocation algorithm
            // Clear existing allocations
            $db->exec("DELETE FROM allocations");
            
            $courses = $db->query("SELECT * FROM courses")->fetchAll(PDO::FETCH_ASSOC);
            $lecturers = $db->query("SELECT * FROM lecturers")->fetchAll(PDO::FETCH_ASSOC);
            $venues = $db->query("SELECT * FROM venues")->fetchAll(PDO::FETCH_ASSOC);
            
            $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
            $time_slots = ['08:00-10:00', '10:00-12:00', '12:00-14:00', '14:00-16:00', '16:00-18:00'];
            
            $venue_occupancy = [];
            $lecturer_schedule = [];
            
            $stmt = $db->prepare("INSERT INTO allocations (course_id, lecturer_id, venue_id, day, time_slot) VALUES (?, ?, ?, ?, ?)");
            
            foreach ($courses as $course) {
                $allocated = false;
                shuffle($days); // Randomize days to distribute classes
                foreach ($days as $day) {
                    shuffle($time_slots); // Randomize time slots
                    foreach ($time_slots as $time_slot) {
                        shuffle($venues); // Randomize venues
                        foreach ($venues as $venue) {
                            $lecturerId = $course['lecturer_id'];
                            
                            // Check for conflicts
                            $venue_key = "{$venue['id']}_{$day}_{$time_slot}";
                            $lecturer_key = "{$lecturerId}_{$day}_{$time_slot}";
                            
                            if (!isset($venue_occupancy[$venue_key]) && !isset($lecturer_schedule[$lecturer_key])) {
                                if ($venue['capacity'] >= $course['capacity']) {
                                    $stmt->execute([$course['id'], $lecturerId, $venue['id'], $day, $time_slot]);
                                    $venue_occupancy[$venue_key] = true;
                                    $lecturer_schedule[$lecturer_key] = true;
                                    $allocated = true;
                                    break 3; // Break out of all loops once allocated
                                }
                            }
                        }
                    }
                }
            }

            echo json_encode(['success' => true, 'message' => 'Timetable generated successfully.']);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid action specified.']);
            break;
    }
}
// Student-only actions
else if ($authData['role'] === 'student') {
    switch ($action) {
        case 'get_data':
            $level = isset($data['level']) ? $data['level'] : $authData['level'];
            if (!$level) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Student level not set.']);
                exit;
            }
            $stmt = $db->prepare("
                SELECT 
                    allocations.*, 
                    courses.name as course_name, 
                    courses.level, 
                    lecturers.name as lecturer_name, 
                    venues.name as venue_name
                FROM allocations
                JOIN courses ON allocations.course_id = courses.id
                JOIN lecturers ON allocations.lecturer_id = lecturers.id
                JOIN venues ON allocations.venue_id = venues.id
                WHERE courses.level = ?
            ");
            $stmt->execute([$level]);
            $allocations = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'data' => ['allocations' => $allocations]]);
            break;

        case 'logout':
            // Client-side handles this, no server action needed for stateless tokens
            echo json_encode(['success' => true, 'message' => 'Logged out successfully.']);
            break;
            
        default:
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Forbidden. Student role cannot perform this action.']);
            break;
    }
} else {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden. Invalid user role.']);
}
