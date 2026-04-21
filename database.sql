
-- SQL schema for NexusFigure
-- Run this in your MySQL server (e.g., via phpMyAdmin or mysql CLI)

CREATE DATABASE IF NOT EXISTS `marketplace` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `marketplace`;

CREATE TABLE IF NOT EXISTS `users` (
	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
	`username` VARCHAR(100) NOT NULL,
	`phone` VARCHAR(32) NOT NULL,
	`email` VARCHAR(255) NOT NULL,
	`password_hash` VARCHAR(255) NOT NULL,
	`address` TEXT NOT NULL,
	`created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
	UNIQUE KEY `u_email` (`email`),
	UNIQUE KEY `u_username` (`username`),
	UNIQUE KEY `u_phone` (`phone`)
);
