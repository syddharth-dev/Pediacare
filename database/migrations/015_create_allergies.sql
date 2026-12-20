CREATE TABLE allergies (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    child_id INT UNSIGNED NOT NULL,
    allergen VARCHAR(255) NOT NULL,
    allergy_type ENUM('FOOD', 'DRUG', 'OTHER') NOT NULL,
    reaction TEXT NULL,
    severity ENUM('MILD', 'MODERATE', 'SEVERE') NOT NULL,
    noted_on DATE NULL,
    recorded_by INT UNSIGNED NOT NULL,
    archived_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT allergies_child_fk FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE RESTRICT,
    CONSTRAINT allergies_actor_fk FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX allergies_child (child_id, archived_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
