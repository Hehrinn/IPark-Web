<?php
/**
 * Reservation Model
 * Handles reservation and approval operations
 */

class Reservation {
    private $conn;
    
    public function __construct($database) {
        $this->conn = $database;
    }
    
    /**
     * Create reservation
     */
    public function createReservation($user_id, $parking_slot_id, $start_time, $end_time, $total_amount) {
        $reservation_status = 'pending_approval';
        $stmt = $this->conn->prepare("
            INSERT INTO ipark_reservations 
            (user_id, parking_slot_id, start_time, end_time, total_amount, reservation_status, payment_status) 
            VALUES (?, ?, ?, ?, ?, ?, 'pending')
        ");
        $stmt->bind_param("iisssd", $user_id, $parking_slot_id, $start_time, $end_time, $total_amount, $reservation_status);
        return $stmt->execute();
    }
    
    /**
     * Get user reservations
     */
    public function getUserReservations($user_id, $limit = 10) {
        $stmt = $this->conn->prepare("
            SELECT r.id, r.user_id, r.parking_slot_id, r.start_time, r.end_time, 
                   r.total_amount, r.reservation_status, r.payment_status, r.created_at,
                   s.slot_number, s.parking_lot
            FROM ipark_reservations r
            JOIN ipark_parking_slots s ON r.parking_slot_id = s.id
            WHERE r.user_id = ?
            ORDER BY r.created_at DESC
            LIMIT ?
        ");
        $stmt->bind_param("ii", $user_id, $limit);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    
    /**
     * Get reservation by ID
     */
    public function getReservationById($reservation_id) {
        $stmt = $this->conn->prepare("
            SELECT r.*, 
                   s.slot_number, s.parking_lot, s.hourly_rate,
                   u.full_name, u.email
            FROM ipark_reservations r
            JOIN ipark_parking_slots s ON r.parking_slot_id = s.id
            JOIN ipark_users u ON r.user_id = u.id
            WHERE r.id = ?
        ");
        $stmt->bind_param("i", $reservation_id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }
    
    /**
     * Get all reservations (for admin)
     */
    public function getAllReservations($status = null, $limit = 50, $offset = 0) {
        if ($status) {
            $stmt = $this->conn->prepare("
                SELECT r.*, 
                       s.slot_number, s.parking_lot,
                       u.full_name, u.email
                FROM ipark_reservations r
                JOIN ipark_parking_slots s ON r.parking_slot_id = s.id
                JOIN ipark_users u ON r.user_id = u.id
                WHERE r.reservation_status = ?
                ORDER BY r.created_at DESC
                LIMIT ? OFFSET ?
            ");
            $stmt->bind_param("sii", $status, $limit, $offset);
        } else {
            $stmt = $this->conn->prepare("
                SELECT r.*, 
                       s.slot_number, s.parking_lot,
                       u.full_name, u.email
                FROM ipark_reservations r
                JOIN ipark_parking_slots s ON r.parking_slot_id = s.id
                JOIN ipark_users u ON r.user_id = u.id
                ORDER BY r.created_at DESC
                LIMIT ? OFFSET ?
            ");
            $stmt->bind_param("ii", $limit, $offset);
        }
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    
    /**
     * Get pending reservations
     */
    public function getPendingReservations() {
        $status = 'pending_approval';
        $result = $this->conn->query("
            SELECT r.id, r.start_time, r.end_time, r.total_amount, r.created_at,
                   s.slot_number, s.parking_lot,
                   u.full_name, u.email
            FROM ipark_reservations r
            JOIN ipark_parking_slots s ON r.parking_slot_id = s.id
            JOIN ipark_users u ON r.user_id = u.id
            WHERE r.reservation_status = '$status'
            ORDER BY r.created_at DESC
        ");
        return $result->fetch_all(MYSQLI_ASSOC);
    }
    
    /**
     * Update reservation status
     */
    public function updateReservationStatus($reservation_id, $status, $admin_id = null) {
        $stmt = $this->conn->prepare("
            UPDATE ipark_reservations 
            SET reservation_status = ?, admin_approved_by = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->bind_param("sii", $status, $admin_id, $reservation_id);
        return $stmt->execute();
    }
    
    /**
     * Update payment status
     */
    public function updatePaymentStatus($reservation_id, $status) {
        $stmt = $this->conn->prepare("
            UPDATE ipark_reservations 
            SET payment_status = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->bind_param("si", $status, $reservation_id);
        return $stmt->execute();
    }
    
    /**
     * Cancel reservation
     */
    public function cancelReservation($reservation_id) {
        $status = 'cancelled';
        $stmt = $this->conn->prepare("
            UPDATE ipark_reservations 
            SET reservation_status = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->bind_param("si", $status, $reservation_id);
        return $stmt->execute();
    }
    
    /**
     * Get today's reservations count
     */
    public function getTodayReservationsCount() {
        $result = $this->conn->query("
            SELECT COUNT(*) as count 
            FROM ipark_reservations 
            WHERE DATE(created_at) = CURDATE()
        ");
        return $result->fetch_assoc()['count'];
    }
    
    /**
     * Get total reservations
     */
    public function getTotalReservationsCount() {
        $result = $this->conn->query("SELECT COUNT(*) as count FROM ipark_reservations");
        return $result->fetch_assoc()['count'];
    }
}
?>
