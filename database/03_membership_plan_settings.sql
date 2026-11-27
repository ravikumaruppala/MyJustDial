-- Membership plan manager options that do not have a native column in the legacy subscription_types table.
-- subscription_types remains the source for plan IDs, names, prices, and the member account foreign key.
CREATE TABLE IF NOT EXISTS `membership_plan_settings` (
  `subscription_id` int(5) NOT NULL,
  `plan_key` varchar(80) NOT NULL,
  `description` text NOT NULL,
  `features_json` longtext NOT NULL,
  `settings_json` longtext NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`subscription_id`),
  UNIQUE KEY `uq_membership_plan_key` (`plan_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
