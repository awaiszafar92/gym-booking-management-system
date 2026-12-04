-- Migration to add interim_due_adjustment column to users table for interim slip dues adjustments

ALTER TABLE users
ADD COLUMN IF NOT EXISTS interim_due_adjustment DECIMAL(10, 2) NOT NULL DEFAULT 0.00;
