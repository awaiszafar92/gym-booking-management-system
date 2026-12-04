-- Migration to create interim_bill_items table

CREATE TABLE IF NOT EXISTS interim_bill_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    interim_bill_id VARCHAR(50) NOT NULL,
    booking_id INT NOT NULL,
    CONSTRAINT fk_interim_bill FOREIGN KEY (interim_bill_id) REFERENCES interim_bills(bill_id) ON DELETE CASCADE,
    CONSTRAINT fk_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE
);
