<?php
// Include the database connection file
include_once 'db.php';

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST"); // Only allow POST requests, as that's all the JS sends
header("Access-Control-Max-Age: 3600");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// --- Helper Functions ---
function respond($success, $message, $data = null) {
    echo json_encode(['success' => $success, 'message' => $message, 'data' => $data]);
    exit();
}

// --- Main API Logic ---

// Get JSON data from the request body
$data = json_decode(file_get_contents("php://input"));
$action = isset($data->action) ? $data->action : '';

// Instantiate the database and get the connection
$database = new Database();
$db = $database->getConnection();

// Validate action parameter
if (empty($action)) {
    http_response_code(400); // Bad Request
    respond(false, "No action specified.");
}

try {
    switch ($action) {
        case 'login':
            if (empty($data->email) || empty($data->password)) {
                http_response_code(400);
                respond(false, "Please provide email and password.");
            }
            
            $query = "SELECT id, email, password, role FROM users WHERE email = :email";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":email", $data->email);
            $stmt->execute();
            
            if ($stmt->rowCount() > 0) {
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                $hashed_password = $row['password'];
                
                if (password_verify($data->password, $hashed_password)) {
                    respond(true, "Login successful.", [
                        "id" => $row['id'],
                        "email" => $row['email'],
                        "role" => $row['role']
                    ]);
                } else {
                    respond(false, "Invalid credentials.");
                }
            } else {
                respond(false, "Invalid credentials.");
            }
            break;

        case 'get_data':
            // Logic to fetch all data for the admin dashboard
            $courses_query = "SELECT courses.*, lecturers.name AS lecturer_name FROM courses LEFT JOIN lecturers ON courses.lecturer_id = lecturers.id";
            $courses = $db->query($courses_query)->fetchAll(PDO::FETCH_ASSOC);
            
            $lecturers_query = "SELECT * FROM lecturers";
            $lecturers = $db->query($lecturers_query)->fetchAll(PDO::FETCH_ASSOC);
            
            $venues_query = "SELECT * FROM venues";
            $venues = $db->query($venues_query)->fetchAll(PDO::FETCH_ASSOC);

            // Fetch allocations with linked names
            $allocations_query = "
                SELECT 
                    a.id, a.course_id, a.venue_id, a.lecturer_id, a.day, a.time_slot, 
                    c.name AS course_name, c.level, 
                    v.name AS venue_name,
                    l.name AS lecturer_name
                FROM allocations a
                JOIN courses c ON a.course_id = c.id
                JOIN venues v ON a.venue_id = v.id
                JOIN lecturers l ON a.lecturer_id = l.id
            ";
            $allocations = $db->query($allocations_query)->fetchAll(PDO::FETCH_ASSOC);

            respond(true, 'Data fetched successfully.', [
                'courses' => $courses,
                'lecturers' => $lecturers,
                'venues' => $venues,
                'allocations' => $allocations
            ]);
            break;
            
        case 'add_course':
            $query = "INSERT INTO courses (id, name, level, capacity, lecturer_id) VALUES (:id, :name, :level, :capacity, :lecturer_id)";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":id", $data->id);
            $stmt->bindParam(":name", $data->name);
            $stmt->bindParam(":level", $data->level);
            $stmt->bindParam(":capacity", $data->capacity);
            $stmt->bindParam(":lecturer_id", $data->lecturer_id);
            $stmt->execute();
            respond(true, "Course added successfully.");
            break;

        case 'add_lecturer':
            $query = "INSERT INTO lecturers (id, name) VALUES (:id, :name)";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":id", $data->id);
            $stmt->bindParam(":name", $data->name);
            $stmt->execute();
            respond(true, "Lecturer added successfully.");
            break;

        case 'add_venue':
            $query = "INSERT INTO venues (id, name, capacity, type) VALUES (:id, :name, :capacity, :type)";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":id", $data->id);
            $stmt->bindParam(":name", $data->name);
            $stmt->bindParam(":capacity", $data->capacity);
            $stmt->bindParam(":type", $data->type);
            $stmt->execute();
            respond(true, "Venue added successfully.");
            break;
            
        case 'add_allocation':
            $query = "INSERT INTO allocations (course_id, venue_id, lecturer_id, day, time_slot) VALUES (:course_id, :venue_id, :lecturer_id, :day, :time_slot)";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":course_id", $data->course_id);
            $stmt->bindParam(":venue_id", $data->venue_id);
            $stmt->bindParam(":lecturer_id", $data->lecturer_id);
            $stmt->bindParam(":day", $data->day);
            $stmt->bindParam(":time_slot", $data->time_slot);
            $stmt->execute();
            respond(true, "Allocation added successfully.");
            break;

        // --- NEW UPDATE ACTIONS ---
        case 'update_course':
            $query = "UPDATE courses SET name = :name, level = :level, capacity = :capacity, lecturer_id = :lecturer_id WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":name", $data->name);
            $stmt->bindParam(":level", $data->level);
            $stmt->bindParam(":capacity", $data->capacity);
            $stmt->bindParam(":lecturer_id", $data->lecturer_id);
            $stmt->bindParam(":id", $data->id);
            $stmt->execute();
            respond(true, "Course updated successfully.");
            break;

        case 'update_lecturer':
            $query = "UPDATE lecturers SET name = :name WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":name", $data->name);
            $stmt->bindParam(":id", $data->id);
            $stmt->execute();
            respond(true, "Lecturer updated successfully.");
            break;

        case 'update_venue':
            $query = "UPDATE venues SET name = :name, capacity = :capacity, type = :type WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":name", $data->name);
            $stmt->bindParam(":capacity", $data->capacity);
            $stmt->bindParam(":type", $data->type);
            $stmt->bindParam(":id", $data->id);
            $stmt->execute();
            respond(true, "Venue updated successfully.");
            break;
        
        // --- NEW DELETE ACTIONS ---
        case 'delete_course':
            $query = "DELETE FROM courses WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":id", $data->id);
            $stmt->execute();
            respond(true, "Course deleted successfully.");
            break;

        case 'delete_lecturer':
            $query = "DELETE FROM lecturers WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":id", $data->id);
            $stmt->execute();
            respond(true, "Lecturer deleted successfully.");
            break;

        case 'delete_venue':
            $query = "DELETE FROM venues WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(":id", $data->id);
            $stmt->execute();
            respond(true, "Venue deleted successfully.");
            break;

        default:
            http_response_code(400);
            respond(false, "Invalid action specified.");
            break;
    }
} catch (PDOException $e) {
    http_response_code(500);
    respond(false, "Database error: " . $e->getMessage());
}
?>
