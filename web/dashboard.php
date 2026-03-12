<?php
/**
 * iPark - Dashboard
 * Single entry point for all user dashboard functionality
 * Handles: Home, Profile, Reservations
 */

require_once(__DIR__ . '/config/db.php');
require_once(__DIR__ . '/includes/auth.php');
require_once(__DIR__ . '/Models/User.php');
require_once(__DIR__ . '/Models/Parking.php');
require_once(__DIR__ . '/Models/Reservation.php');

requireUser();

$user_id = getCurrentUserId();
$user_model = new User($conn);
$parking_model = new Parking($conn);
$reservation_model = new Reservation($conn);

$page = $_GET['page'] ?? 'home';
$user = $user_model->getUserById($user_id);

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRFToken($_POST['csrf_token'] ?? '');
    
    if ($page === 'profile' && isset($_POST['action']) && $_POST['action'] === 'update') {
        $full_name = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        
        if ($full_name && $phone) {
            if ($user_model->updateUser($user_id, $full_name, $phone)) {
                $_SESSION['flash_message'] = ['success' => 'Profile updated successfully'];
                $user = $user_model->getUserById($user_id);
            }
        }
    } elseif ($page === 'reservations' && isset($_POST['action']) && $_POST['action'] === 'create') {
        $slot_id = intval($_POST['parking_slot_id'] ?? 0);
        $start_time = $_POST['start_time'] ?? '';
        $end_time = $_POST['end_time'] ?? '';
        
        if ($slot_id && $start_time && $end_time) {
            $slot = $parking_model->getSlotById($slot_id);
            if ($slot) {
                $start = new DateTime($start_time);
                $end = new DateTime($end_time);
                $interval = $start->diff($end);
                $hours = ($interval->days * 24) + $interval->h;
                $minutes = $interval->i;
                $total_hours = $hours + ($minutes / 60);
                $total_amount = $total_hours * $slot['hourly_rate'];
                
                if ($reservation_model->createReservation($user_id, $slot_id, $start_time, $end_time, $total_amount)) {
                    logActivity('reservation_created', 'ipark_reservations', null, $user_id);
                    $_SESSION['flash_message'] = ['success' => 'Reservation created! Awaiting approval'];
                    header('Location: /dashboard.php?page=reservations');
                    exit();
                }
            }
        }
    } elseif ($page === 'reservations' && isset($_POST['action']) && $_POST['action'] === 'cancel') {
        $res_id = intval($_POST['reservation_id'] ?? 0);
        if ($res_id) {
            if ($reservation_model->cancelReservation($res_id)) {
                $_SESSION['flash_message'] = ['success' => 'Reservation cancelled'];
                header('Location: /dashboard.php?page=reservations');
                exit();
            }
        }
    }
}

// Get data based on page
$available_slots = $parking_model->getAvailableSlots();
$user_reservations = $reservation_model->getUserReservations($user_id, 100);
$occupancy = $parking_model->getOccupancyStats();

?>
<?php require_once(__DIR__ . '/includes/header.php'); ?>

<div class="layout-container">
    <!-- Sidebar Navigation -->
    <aside class="sidebar">
        <div class="user-profile">
            <div class="avatar"><?php echo strtoupper(substr($user['full_name'], 0, 1)); ?></div>
            <h3><?php echo htmlspecialchars($user['full_name']); ?></h3>
            <p><?php echo htmlspecialchars($user['email']); ?></p>
        </div>
        <nav class="nav-menu">
            <a href="/dashboard.php?page=home" class="nav-item <?php echo $page === 'home' ? 'active' : ''; ?>">
                <i class="material-symbols-outlined">home</i> Dashboard
            </a>
            <a href="/dashboard.php?page=profile" class="nav-item <?php echo $page === 'profile' ? 'active' : ''; ?>">
                <i class="material-symbols-outlined">person</i> Profile
            </a>
            <a href="/dashboard.php?page=reservations" class="nav-item <?php echo $page === 'reservations' ? 'active' : ''; ?>">
                <i class="material-symbols-outlined">event</i> Reservations
            </a>
            <a href="/logout.php" class="nav-item logout">
                <i class="material-symbols-outlined">logout</i> Logout
            </a>
        </nav>
    </aside>

    <main class="main-content">
        <!-- Home Page -->
        <?php if ($page === 'home'): ?>
        <div class="page-header">
            <h1>Welcome, <?php echo htmlspecialchars($user['full_name']); ?>!</h1>
            <p>Manage your parking reservations</p>
        </div>

        <!-- Quick Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon green">
                    <i class="material-symbols-outlined">local_parking</i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $occupancy['available_slots']; ?></h3>
                    <p>Available Slots</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon blue">
                    <i class="material-symbols-outlined">percent</i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $occupancy['occupancy_percentage']; ?>%</h3>
                    <p>Occupancy Rate</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon orange">
                    <i class="material-symbols-outlined">event_note</i>
                </div>
                <div class="stat-info">
                    <h3><?php echo count($user_reservations); ?></h3>
                    <p>Active Reservations</p>
                </div>
            </div>
        </div>

        <!-- Available Parking Slots -->
        <section class="available-slots">
            <h2>Available Parking Slots</h2>
            <div class="slots-grid">
                <?php foreach ($available_slots as $slot): ?>
                <div class="slot-card">
                    <div class="slot-header">
                        <h3><?php echo htmlspecialchars($slot['slot_number']); ?></h3>
                        <span class="badge green">Available</span>
                    </div>
                    <div class="slot-details">
                        <p><strong>Location:</strong> <?php echo htmlspecialchars($slot['parking_lot']); ?></p>
                        <p><strong>Floor:</strong> <?php echo htmlspecialchars($slot['floor_level']); ?></p>
                        <p><strong>Type:</strong> <?php echo ucfirst($slot['vehicle_type']); ?></p>
                        <p><strong>Rate:</strong> $<?php echo number_format($slot['hourly_rate'], 2); ?>/hr</p>
                    </div>
                    <button class="btn btn-primary" onclick="location.href='/dashboard.php?page=reservations&slot_id=<?php echo $slot['id']; ?>'">
                        Reserve Now
                    </button>
                </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Recent Reservations -->
        <section class="recent-reservations">
            <h2>Recent Reservations</h2>
            <?php if (count($user_reservations) > 0): ?>
            <table class="reservations-table">
                <thead>
                    <tr>
                        <th>Slot</th>
                        <th>Location</th>
                        <th>Start Time</th>
                        <th>End Time</th>
                        <th>Amount</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (array_slice($user_reservations, 0, 5) as $res): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($res['slot_number']); ?></td>
                        <td><?php echo htmlspecialchars($res['parking_lot']); ?></td>
                        <td><?php echo date('M d, y H:i', strtotime($res['start_time'])); ?></td>
                        <td><?php echo date('M d, y H:i', strtotime($res['end_time'])); ?></td>
                        <td>$<?php echo number_format($res['total_amount'], 2); ?></td>
                        <td><span class="status-badge <?php echo strtolower($res['reservation_status']); ?>"><?php echo ucfirst(str_replace('_', ' ', $res['reservation_status'])); ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p class="empty-state">No reservations yet</p>
            <?php endif; ?>
        </section>

        <!-- Profile Page -->
        <?php elseif ($page === 'profile'): ?>
        <div class="page-header">
            <h1>Account Settings</h1>
        </div>

        <div class="profile-container">
            <form method="POST" class="profile-form">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
                <input type="hidden" name="action" value="update">

                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                </div>

                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" value="<?php echo htmlspecialchars($user['email']); ?>" disabled>
                    <small>Email cannot be changed</small>
                </div>

                <div class="form-group">
                    <label>Phone Number</label>
                    <input type="tel" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>" required>
                </div>

                <button type="submit" class="btn btn-primary">Save Changes</button>
            </form>
        </div>

        <!-- Reservations Page -->
        <?php elseif ($page === 'reservations'): ?>
        <div class="page-header">
            <h1>My Reservations</h1>
        </div>

        <div class="reservations-container">
            <!-- New Reservation Form -->
            <div class="new-reservation-form">
                <h3>Make a Reservation</h3>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
                    <input type="hidden" name="action" value="create">

                    <div class="form-group">
                        <label>Parking Slot</label>
                        <select name="parking_slot_id" required>
                            <option value="">Select a slot...</option>
                            <?php foreach ($available_slots as $slot): ?>
                            <option value="<?php echo $slot['id']; ?>">
                                <?php echo $slot['slot_number']; ?> - <?php echo $slot['parking_lot']; ?> ($<?php echo $slot['hourly_rate']; ?>/hr)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Start Time</label>
                        <input type="datetime-local" name="start_time" required>
                    </div>

                    <div class="form-group">
                        <label>End Time</label>
                        <input type="datetime-local" name="end_time" required>
                    </div>

                    <button type="submit" class="btn btn-primary">Create Reservation</button>
                </form>
            </div>

            <!-- Reservation List -->
            <div class="reservation-list">
                <h3>Your Reservations</h3>
                <?php if (count($user_reservations) > 0): ?>
                <div class="reservations-cards">
                    <?php foreach ($user_reservations as $res): ?>
                    <div class="reservation-card">
                        <div class="card-header">
                            <h4>Slot <?php echo htmlspecialchars($res['slot_number']); ?></h4>
                            <span class="status-badge <?php echo strtolower($res['reservation_status']); ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $res['reservation_status'])); ?>
                            </span>
                        </div>
                        <div class="card-body">
                            <p><strong>Location:</strong> <?php echo htmlspecialchars($res['parking_lot']); ?></p>
                            <p><strong>Start:</strong> <?php echo date('M d, H:i', strtotime($res['start_time'])); ?></p>
                            <p><strong>End:</strong> <?php echo date('M d, H:i', strtotime($res['end_time'])); ?></p>
                            <p><strong>Amount:</strong> $<?php echo number_format($res['total_amount'], 2); ?></p>
                        </div>
                        <?php if ($res['reservation_status'] === 'pending_approval'): ?>
                        <form method="POST" class="card-footer" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="reservation_id" value="<?php echo $res['id']; ?>">
                            <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Cancel this reservation?')">Cancel</button>
                        </form>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <p class="empty-state">No reservations yet</p>
                <?php endif; ?>
            </div>
        </div>

        <?php endif; ?>
    </main>
</div>

<?php require_once(__DIR__ . '/includes/footer.php'); ?>
