-- Migration script to create interim_bills table to store interim bill records

CREATE TABLE IF NOT EXISTS interim_bills (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bill_id VARCHAR(50) NOT NULL UNIQUE,
    user_id INT NOT NULL,
    slip_filename VARCHAR(255) NOT NULL,
    total_amount DECIMAL(10, 2) NOT NULL,
    generated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_interim_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- Add slip_filename column to monthly_bills table
ALTER TABLE monthly_bills
ADD COLUMN IF NOT EXISTS slip_filename VARCHAR(255);
